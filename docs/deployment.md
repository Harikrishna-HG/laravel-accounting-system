# Deployment

How to run the accounting system in production: first installation, HTTPS,
updates, backups and restores. The recommended setup is Docker Compose on a
Linux server; [running without Docker](#running-without-docker) is covered at
the end.

The long-term plan for outlet servers, WireGuard and offline terminals is in
[design/10-deployment.md](design/10-deployment.md). This guide covers what the
application needs today.

## What runs

`docker-compose.yml` starts six containers:

| Service     | Image                      | Does |
| ----------- | -------------------------- | ---- |
| `web`       | nginx (built from `Dockerfile`, target `web`) | Serves `public/` and uploaded receipts, passes everything else to `app`. Listens on 80, and on 443 when a certificate is present. |
| `app`       | PHP 8.3-FPM (target `app`) | The Laravel application |
| `queue`     | same as `app`              | `php artisan queue:work` |
| `scheduler` | same as `app`              | `php artisan schedule:work` (clears expired password-reset tokens, prunes old failed jobs) |
| `db`        | `postgres:16`              | The database. Not reachable from outside the stack. |
| `backup`    | `postgres:16`              | Nightly `pg_dump` into `./backups` |

Data lives in three Docker volumes: `pgdata` (the database), `storage-app`
(uploaded receipts) and `storage-logs` (application logs, 30 days). Everything
else is rebuilt from the image.

## Requirements

- A Linux server (Ubuntu 24.04 LTS recommended) with Docker Engine and the
  Compose plugin. 2 GB RAM and 20 GB disk are enough for a small business.
- A DNS name for the server, or a fixed IP on the office network.
- An SMTP account for password-reset emails.

## First installation

1. **Get the code** onto the server, for example into `/opt/accounting`:

   ```bash
   git clone https://github.com/Harikrishna-HG/Accounting-System.git /opt/accounting
   cd /opt/accounting
   ```

2. **Create `.env`** from the production template and fill in every value marked
   `REQUIRED`:

   ```bash
   cp .env.production.example .env
   nano .env
   ```

   - `APP_URL`: the address people will type, e.g. `https://accounts.example.com`.
   - `DB_PASSWORD`: a long random password, e.g. from `openssl rand -hex 24`.
   - `MAIL_*`: your SMTP account.
   - `BUSINESS_*`: name, address and PAN printed on invoices.

3. **Generate the application key** and paste the printed value into `APP_KEY`:

   ```bash
   docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
   ```

   Keep a copy of the key offline with the database backups. Without it,
   encrypted data and sessions cannot be read after a restore.

4. **Build the images and create the database.** `db:seed` creates the roles and
   permissions only; the demo accounts in the README are never created in
   production.

   ```bash
   docker compose build
   docker compose run --rm app php artisan migrate --force
   docker compose run --rm app php artisan db:seed --force
   ```

5. **Start the stack**:

   ```bash
   docker compose up -d
   docker compose ps          # web should show "healthy" within a minute
   ```

6. **Create the first administrator.** The command asks for a name, email and
   password:

   ```bash
   docker compose exec app php artisan accounting:create-admin
   ```

   Sign in at `APP_URL` with that account and create everyone else's accounts
   under **Users**. Give each person their own account.

7. **Check it**: `curl -fsS http://localhost/up` succeeds, the sign-in page loads,
   and an invoice PDF prints with Nepali text.

## HTTPS

Run the site over HTTPS whenever it can be reached from anywhere other than one
trusted office network. Pick one of the following.

**Certificate on this server.** Put `server.crt` (with any intermediate
certificates appended) and `server.key` in `deploy/certs/`, then run
`docker compose restart web`. The web container then serves HTTPS on 443 and
redirects port 80 to it. Where the certificate comes from:

- Public domain: Let's Encrypt, e.g. `certbot certonly --standalone` (stop `web`
  while it runs), then copy `fullchain.pem` to `server.crt` and `privkey.pem` to
  `server.key`. Renew every 60–90 days and restart `web` after each renewal.
- Office network only: a local certificate authority such as
  [mkcert](https://github.com/FiloSottile/mkcert)
  (`mkcert accounts.office.internal 192.168.10.10`). Install its root certificate
  on every computer that uses the system.

**A reverse proxy or tunnel in front** (Caddy, Traefik, a load balancer,
Cloudflare Tunnel) that terminates HTTPS and forwards to port 80. Set
`TRUSTED_PROXIES` in `.env` to the proxy's address, or `*` if the server can
only be reached through the proxy, then run `docker compose up -d`. Without it,
the app cannot see the visitor's real IP address, which the login throttle and
the audit log use.

With an `https://` `APP_URL`, session cookies are marked secure and every
generated link uses https.

## Updating

Run updates after business hours. Every update takes a backup first.

```bash
cd /opt/accounting
git pull
docker compose build                                          # site stays up meanwhile
docker compose exec backup sh /usr/local/bin/backup.sh now    # safety copy
docker compose stop web                                       # stop taking requests
docker compose run --rm app php artisan migrate --force
docker compose up -d
```

`docker compose up -d` recreates the containers from the new image, and each one
rebuilds its config, route and view caches when it starts.

To make rolling back easy, set `APP_IMAGE_TAG` in `.env` to the release (for
example `2026-12-18`) before building. To roll back, set it to the previous tag,
restore the backup taken before the update (see below), and run
`docker compose up -d`.

**Upgrading an installation from before the double-entry ledger** (December
2026): after migrating, post the older documents into the ledger once:

```bash
docker compose exec app php artisan accounting:post-history --dry-run   # counts only
docker compose exec app php artisan accounting:post-history
```

## Backups

The `backup` container writes a compressed dump of the database to
`./backups/accounting-<UTC time>.dump` every night at `BACKUP_TIME_UTC`
(default 18:15 UTC, which is midnight in Nepal) and deletes dumps older than
`BACKUP_KEEP_DAYS` (default 30).

- Take one by hand at any time: `docker compose exec backup sh /usr/local/bin/backup.sh now`
- Check it is running: `docker compose logs backup`
- **Copy the dumps off the server** (external drive, another machine, cloud
  storage). A backup on the same disk does not survive a failed disk or a theft.
  Store `.env` (it holds `APP_KEY`) with them, securely.
- Uploaded receipts are in the `storage-app` volume. Copy them too:
  `docker compose cp app:/var/www/html/storage/app ./backups/storage-app-$(date +%F)`

### Restoring

```bash
docker compose stop web app queue scheduler
docker compose exec -T db sh -c 'pg_restore --clean --if-exists --no-owner -U "$POSTGRES_USER" -d "$POSTGRES_DB"' \
    < backups/accounting-20261218T181500Z.dump
docker compose up -d
```

Practise a restore on a spare machine before you need one, and again every few
months: a backup that has never been restored is not yet known to work.

## Day-to-day operations

| Task | Command |
| ---- | ------- |
| Status of every container | `docker compose ps` |
| Application errors | `docker compose logs app queue scheduler` |
| Web requests | `docker compose logs web` |
| Artisan command | `docker compose exec app php artisan <command>` |
| Maintenance page on / off | `docker compose exec app php artisan down` / `up` |
| Restart everything | `docker compose restart` |
| Health check for monitoring | `GET /up` returns 200 when the app can reach its database, 500 when it cannot |

## Running without Docker

On a server with PHP, a web server and a database installed directly:

- PHP 8.2+ with the extensions `bcmath`, `gd`, `intl`, `mbstring`, `pcntl`,
  `pdo_pgsql` (or `pdo_mysql`), `xml`, `zip`, plus OPcache
- PostgreSQL 16+, or MySQL 8 / MariaDB 10.4+
- Composer 2, and Node.js 20+ to build the front end

```bash
cp .env.production.example .env      # set DB_HOST to your database server
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan accounting:create-admin
php artisan storage:link
php artisan optimize
```

Then:

- Point the web server's document root at `public/` and send every request that
  is not a file to `public/index.php`. `public/.htaccess` does this for Apache;
  for nginx, `deploy/nginx/snippets/laravel.conf` is a starting point (replace
  the `fastcgi_pass` target with your PHP-FPM socket).
- The web server user must be able to write to `storage/` and `bootstrap/cache/`.
- Add the scheduler to cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
- Keep a queue worker running under systemd or Supervisor:
  `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`
- Back up the database nightly (`pg_dump --format=custom`, or `mysqldump
  --single-transaction --routines --triggers` for MySQL/MariaDB) and
  `storage/app`.
- After every update: `composer install --no-dev --optimize-autoloader`,
  `npm ci && npm run build`, `php artisan migrate --force`, `php artisan optimize`,
  and restart the queue worker (`php artisan queue:restart`).

## Before going live

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` correct, `APP_KEY` set and stored offline
- [ ] HTTPS working, or the server reachable only from a trusted network
- [ ] No demo accounts (`admin@gmail.com` and the others); every person has their own account
- [ ] "Forgot password" sends an email that arrives
- [ ] Business name, address and PAN correct on a printed invoice
- [ ] A backup taken, copied off the server, and restored once on another machine
- [ ] `/up` added to an uptime monitor

## Known limitations

- The pages load fonts from Google Fonts and icons from cdnjs. Without internet
  access the system still works, but with fallback fonts and no icons.
- Uploaded expense receipts are served from `/storage/...` to anyone who has the
  exact link. The file names are random and unguessable, but there is no sign-in
  check on them.
- The application connects as the database owner. The design calls for a
  separate role that cannot alter the audit log
  ([design/10-deployment.md](design/10-deployment.md)); it is not set up yet.
