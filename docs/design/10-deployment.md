# 10. Deployment Plan for Local Installation

## 10.1 What runs where

| Location | Runs |
|---|---|
| Server PC at each outlet | Nginx, the Laravel app, queue worker, print worker, scheduler, sync worker, PostgreSQL 16, WireGuard, backup jobs |
| Each terminal | Chrome with the installed POS app (PWA); nothing else to install except, on Windows, the receipt printer driver for the offline fallback |
| Back-office laptop | Any browser |
| Owner's phone (optional) | WireGuard client plus browser, for checking the dashboard from home |

## 10.2 Hardware per outlet

| Item | Recommended | Notes |
|---|---|---|
| Server | Mini PC or small business desktop: Intel Core i5 (12th gen or newer) or Ryzen 5, 16 GB RAM, 512 GB NVMe SSD, second SSD or HDD (1 TB) for local backups, gigabit Ethernet, TPM 2.0 | TPM unlocks disk encryption at boot. Not a laptop, and not a terminal. |
| UPS | Online or line-interactive UPS, 1–2 kVA, with a USB data port | Powers server, router, switch and receipt printers. Clean shutdown via NUT on long outages. |
| Router | Business router with static DNS entries and VLAN support; WireGuard support is a plus | |
| Switch and Wi-Fi | Gigabit switch; access point with a separate SSID/VLAN for POS devices | |
| POS tablet | 10–11 inch Android 12 or newer, 4 GB RAM or more, with a stand | Landscape use |
| POS desktop or laptop | Windows 10/11, 8 GB RAM, Chrome | |
| Barcode scanner | 1D/2D scanner in USB HID or Bluetooth HID mode, with Enter suffix | 2D also reads the bill QR for returns |
| Receipt printer | 80 mm thermal, ESC/POS, **Ethernet** interface, RJ11 drawer port | Ethernet lets every terminal, including tablets, print through the server |
| Cash drawer | RJ11, opened by the printer | |
| Label printer | Thermal transfer or direct thermal, TSPL or ZPL, Ethernet or USB to the server, 38 × 25 mm labels | Usually one per business is enough; put it where goods are received |
| Backup drives | Two external USB drives, 1–2 TB, labelled `BACKUP-1` and `BACKUP-2` | Rotated weekly; one always away from the shop |
| Spare | One spare PC that can become a server within an hour | Shared between outlets |

Buy one of each terminal-side device early in P0 and test it before buying the rest.

## 10.3 Network

```mermaid
flowchart LR
    subgraph OA["Outlet A · 192.168.10.0/24"]
        RA["Router A<br/>DNS: erp-a.store.internal → .10<br/>UDP 51820 forwarded to .10"]
        SA["Server A · 192.168.10.10<br/>WireGuard 10.99.0.1"]
        PA["Printers · .21–.29"]
        TA["POS VLAN · DHCP .100–.199"]
        GA["Guest Wi-Fi · isolated"]
        RA --- SA & PA & TA
        RA -.- GA
    end
    subgraph OB["Outlet B · 192.168.20.0/24"]
        RB["Router B<br/>DNS: erp-b.store.internal → .10"]
        SB["Server B · 192.168.20.10<br/>WireGuard 10.99.0.2"]
        PB["Printers · .21–.29"]
        TB["POS VLAN · DHCP .100–.199"]
        RB --- SB & PB & TB
    end
    SB ==>|"WireGuard tunnel, started by B<br/>keepalive 25 s"| RA
    OWN["Owner's phone or laptop<br/>WireGuard 10.99.0.10"] -.->|"from home"| RA
```

| Item | Outlet A | Outlet B |
|---|---|---|
| LAN | 192.168.10.0/24 | 192.168.20.0/24 |
| Server | 192.168.10.10, `erp-a.store.internal` | 192.168.20.10, `erp-b.store.internal` |
| Printers | .21 receipt counter 1, .22 receipt counter 2, .25 labels | same pattern |
| Terminals | DHCP .100–.199 on the POS VLAN | same |
| WireGuard | 10.99.0.1, listens on UDP 51820 | 10.99.0.2, connects out to A |

- Use the `.internal` domain, which is reserved for private networks. Avoid `.local`,
  which clashes with mDNS on phones and tablets.
- Only Outlet A needs an inbound port (UDP 51820). Outlet B dials out to it.
- **Public IP.** Many Nepali ISPs place home and small-business connections behind
  carrier-grade NAT, where inbound ports do not work. Ask the ISP at Outlet A for a
  static public IP (usually available on business plans). If that is impossible, a
  small relay server can forward the encrypted WireGuard packets; it never stores or
  decrypts any data.

WireGuard configuration (keys generated with `wg genkey`):

```ini
# Server A: /etc/wireguard/wg0.conf
[Interface]
Address    = 10.99.0.1/24
ListenPort = 51820
PrivateKey = <A private key>

[Peer]   # Outlet B
PublicKey  = <B public key>
AllowedIPs = 10.99.0.2/32

[Peer]   # Owner's phone
PublicKey  = <owner public key>
AllowedIPs = 10.99.0.10/32
```

```ini
# Server B: /etc/wireguard/wg0.conf
[Interface]
Address    = 10.99.0.2/24
PrivateKey = <B private key>

[Peer]   # Outlet A (HQ)
PublicKey           = <A public key>
Endpoint            = <A public IP or DDNS name>:51820
AllowedIPs          = 10.99.0.0/24
PersistentKeepalive = 25
```

## 10.4 Server installation (Ubuntu Server 24.04 LTS, recommended)

1. Install Ubuntu Server 24.04 LTS with **LUKS full-disk encryption**; afterwards bind
   unlocking to the TPM (`systemd-cryptenroll --tpm2-device=auto`) so the server boots
   unattended after a power cut. Print the recovery key and put it in the safe.
2. Set a static IP, hostname `erp-a`, time zone `Asia/Kathmandu`, and NTP (with the
   router or a local source when offline).
3. Harden: create an admin user with SSH keys only; `ufw` allowing 443 from the LAN
   and 10.99.0.0/24, and 22 from the admin laptop only; `unattended-upgrades`.
4. Install Docker Engine with the Compose plugin, WireGuard, `age`, `rsync` and NUT.
5. Copy the release bundle (section 10.10) to `/opt/erp`, create `.env` from the
   template, and put the TLS certificate in `/opt/erp/deploy/certs`.
6. `docker compose up -d`, then `docker compose exec app php artisan erp:install`,
   which runs migrations, seeds the chart of accounts, roles, size groups and BS
   calendar, and starts the setup wizard.
7. Configure NUT to shut the server down cleanly after 5 minutes on battery.

Compose file (sketch):

```yaml
services:
  web:
    image: store-erp-web:${ERP_VERSION}        # nginx + built assets
    ports: ["443:443"]
    volumes:
      - ./deploy/certs:/etc/nginx/certs:ro
    depends_on: [app]
    restart: unless-stopped

  app:
    image: store-erp:${ERP_VERSION}            # php-fpm 8.3 + Laravel
    env_file: .env
    volumes: [storage:/var/www/storage]
    depends_on: [db]
    restart: unless-stopped

  queue:
    image: store-erp:${ERP_VERSION}
    command: php artisan queue:work --queue=default,exports --sleep=1 --tries=3 --max-time=3600
    env_file: .env
    volumes: [storage:/var/www/storage]
    restart: unless-stopped

  print:
    image: store-erp:${ERP_VERSION}
    command: php artisan queue:work --queue=print --sleep=0.2 --tries=2
    env_file: .env
    restart: unless-stopped

  scheduler:
    image: store-erp:${ERP_VERSION}
    command: php artisan schedule:work
    env_file: .env
    volumes: [storage:/var/www/storage, /srv/backups:/backups]
    restart: unless-stopped

  sync:
    image: store-erp:${ERP_VERSION}
    command: php artisan erp:sync --daemon
    env_file: .env
    network_mode: host                         # reaches the peer over wg0
    restart: unless-stopped

  db:
    image: postgres:16
    environment:
      POSTGRES_DB: erp
      POSTGRES_USER: erp_owner
      POSTGRES_PASSWORD_FILE: /run/secrets/db_password
    secrets: [db_password]
    volumes: [pgdata:/var/lib/postgresql/data]
    restart: unless-stopped                    # no published port: reachable only by the app

secrets:
  db_password:
    file: ./deploy/secrets/db_password

volumes:
  pgdata: {}
  storage: {}
```

The app connects as `erp_app`, a role without `UPDATE`, `DELETE` or `TRUNCATE` on the
audit log and without superuser rights. `erp_owner` is used only for migrations.

Node-specific `.env` values:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://erp-a.store.internal
APP_TIMEZONE=UTC
APP_DISPLAY_TIMEZONE=Asia/Kathmandu
DB_CONNECTION=pgsql
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_LIFETIME=30

ERP_NODE_ID=0193a000-0000-7000-8000-00000000000a
ERP_NODE_ROLE=hq                 # hq | outlet
ERP_OUTLET_CODE=A
ERP_PEER_URL=https://10.99.0.2
ERP_PEER_TOKEN=<node token issued by the peer>
BACKUP_PATH=/backups
BACKUP_AGE_RECIPIENT=age1<owner public key>
```

## 10.5 Windows server alternative

If a Windows machine must be the server, use Windows 11 Pro (for BitLocker) and run
everything natively rather than in Docker Desktop, which needs a signed-in user.

| Component | On Windows |
|---|---|
| PostgreSQL 16 | Official installer, runs as a Windows service, bound to 127.0.0.1 |
| PHP 8.3 + web server | Caddy or nginx for Windows in front of `php-cgi`, all registered as services with NSSM |
| Workers | `php artisan queue:work`, `schedule:work` and `erp:sync --daemon` as NSSM services set to restart on failure |
| Disk encryption | BitLocker with TPM; recovery key printed and stored in the safe |
| WireGuard | WireGuard for Windows, tunnel installed as a service |
| Backups | Same `php artisan erp:backup` command, with `age.exe` |
| Updates | Set Windows Update active hours to shop hours so restarts happen at night |

Ubuntu remains the recommendation: fewer moving parts, no forced restarts, and the
Docker images make updates and restores identical at both outlets.

## 10.6 Certificates and local DNS

- Create a local certificate authority once, on the admin laptop, with `mkcert` or
  `step-ca`. Keep its root key on an offline USB drive.
- Issue one certificate per server covering its name and IP:
  `mkcert erp-a.store.internal 192.168.10.10 10.99.0.1`.
- Install the root certificate (not the key) on every terminal and laptop
  (section 10.7). Without it, browsers refuse to install the POS app, because service
  workers require HTTPS.
- Add DNS entries on each router (`erp-a.store.internal → 192.168.10.10`). If the
  router cannot, run `dnsmasq` on the server and hand it out by DHCP. The hosts file is
  a last resort for Windows terminals.

## 10.7 Enrolling terminals

**Windows desktop or laptop**

1. Create a standard (non-administrator) Windows user named `pos`.
2. As administrator, install the root certificate:
   `certutil -addstore -f ROOT rootCA.crt`.
3. Install Chrome and the receipt printer's Windows driver (used only if the server is
   unreachable); make it the default printer.
4. Open `https://erp-a.store.internal/pos`, install the app, and enter the pairing
   code from **Administration → Outlets and terminals**.
5. Create a start-up shortcut:
   `chrome.exe --kiosk --kiosk-printing --app=https://erp-a.store.internal/pos`.
6. Plug in the scanner and check that a scan ends with Enter.

**Android tablet**

1. Settings → Security → Encryption and credentials → Install a certificate → CA
   certificate → choose `rootCA.crt`.
2. In Chrome, open `https://erp-a.store.internal/pos` and choose "Install app".
3. Pair with the code; the app checks that persistent storage was granted.
4. Lock the tablet to the POS (screen pinning or a kiosk app), landscape only, screen
   lock with a PIN.
5. Pair the Bluetooth scanner in HID mode.
6. Optional offline printing fallback: install a print-service app such as RawBT and
   point it at the counter's receipt printer.

## 10.8 Printers and scanners

1. Reserve a fixed IP for each printer on the router.
2. Print the printer's self-test page to confirm the IP and that ESC/POS mode is on.
3. In **Administration → Printers**, add each printer: name, IP, port 9100, paper
   width (80 or 58 mm), drawer pin, and which terminals use it.
4. Click "Test print" and "Open drawer".
5. For the label printer, choose TSPL or ZPL, label size 38 × 25 mm, gap 2 mm, and
   print a test label; scan it to confirm the barcode reads.

## 10.9 Backups

| Job | When | What it does |
|---|---|---|
| Hourly dump | Every hour, 10:00–20:00 | `pg_dump` of the database, encrypted; last 24 kept. Recovery point during the day: 1 hour or less. |
| Daily backup | 23:30 | Database dump plus uploaded files (attachments, logos), encrypted, with a SHA-256 checksum and a manifest including the audit-chain head |
| External drive copy | Right after the daily backup, if `BACKUP-1` or `BACKUP-2` is plugged in | Copies new backups; notifies when it is safe to unplug |
| Peer pull | 00:15 | Each node pulls the other's new backups over WireGuard with a read-only account and makes them immutable |
| Restore test | Sundays 02:00 | Restores the latest backup into a scratch database and checks it (journals balanced, stock balances recompute, audit chain verifies) |
| Retention | Nightly | 7 daily, 4 weekly, 12 monthly; the backup taken at each fiscal year end is kept permanently |

What the backup command does (simplified):

```bash
STAMP=$(date +%Y-%m-%dT%H%M)
pg_dump --format=custom --compress=9 --dbname="$DATABASE_URL" \
  | age --recipient "$BACKUP_AGE_RECIPIENT" \
  > "/backups/daily/erp-A-$STAMP.dump.age"
sha256sum "/backups/daily/erp-A-$STAMP.dump.age" > "/backups/daily/erp-A-$STAMP.sha256"
```

Restore (also available as an owner-only screen, which wraps the same steps):

```bash
php artisan down
php artisan erp:backup --reason="before restore"          # safety copy of the current state
age --decrypt --identity /media/owner-key/backup.key erp-A-2026-12-05T2330.dump.age \
  | pg_restore --clean --if-exists --no-owner --dbname=erp
php artisan erp:verify                                     # balances, stock, audit chain
php artisan up
```

- **Manual backup:** "Back up now" in **Administration → Backup** runs the daily job
  immediately.
- **Export database:** downloads the encrypted dump; master data can also be exported
  to Excel.
- **Recovery targets:** data loss of at most 1 hour (less for anything already synced
  to the other node); back in business within 2 hours using the spare PC.
- **Keys:** a backup can only be restored with the owner's `age` private key, kept
  offline (see [07-security.md](07-security.md#77-encryption-and-keys)). Test the
  printed key during the first restore drill.

## 10.10 Updates

1. Each release is a versioned bundle: the two Docker images saved as a `.tar`, the
   compose file, and release notes. It reaches the outlets over the VPN or on a USB
   stick.
2. Update after closing time, HQ first and Outlet B the same evening:

   ```bash
   docker compose exec app php artisan down
   docker compose exec app php artisan erp:backup --reason="before update 1.5.0"
   docker load < store-erp-1.5.0.tar
   ERP_VERSION=1.5.0 docker compose up -d
   docker compose exec app php artisan migrate --force
   docker compose exec app php artisan optimize
   docker compose exec app php artisan up
   ```

3. Smoke test: sign in, open a POS terminal, issue a sale in training mode, print,
   check the sync status page.
4. Sync pauses automatically while the two nodes are on different schema versions and
   resumes once both are updated.
5. POS apps update themselves on their next load. The server accepts the previous app
   version for 7 days, so a terminal that was off during the update still syncs its
   queue.
6. Rollback: `docker compose` back to the previous version and restore the "before
   update" backup.

A separate **training instance** (`erp-training.store.internal`, its own database,
watermarked "TRAINING – NOT A TAX INVOICE") lets new staff practise without touching
real records.

## 10.11 First-time setup and data migration

| Step | When | Who |
|---|---|---|
| Install servers, network, certificates, WireGuard | Pilot start | Developer |
| Setup wizard: company profile, PAN, outlets, fiscal years, chart of accounts review, payment methods and their accounts, discount limits, loyalty rules | Pilot start | Owner + accountant |
| Users, roles, PINs; terminals paired; printers configured | Pilot start | Owner + developer |
| Import products and variants from the Excel template; print labels where barcodes are missing | 2–3 weeks before go-live | Storekeepers |
| Import customers and suppliers | 2 weeks before | Accountant |
| Run the legacy importer if the current system holds live data ([02-database.md](02-database.md#27-migrating-from-the-current-schema)) | 1 week before | Developer |
| Full stock count at both outlets | Evening of 2084 Ashadh 32 (2027-07-16) | All staff |
| Import counted quantities as opening stock per outlet | Same night | Storekeepers |
| Opening balances from FY 2083/84 closing figures: cash, bank, wallets, receivables and payables by party, VAT credit, fixed assets, loans, capital | Before opening on Shrawan 1; adjusted when final figures are ready | Accountant |
| Accountant signs the opening trial balance | Before opening | Accountant + owner |

## 10.12 Go-live checklist

- [ ] Every item in the README's "Verify with a tax advisor or IRD" list confirmed
- [ ] Billing software registration with IRD done, if required
- [ ] Seeded development accounts absent; owner password and 2FA set
- [ ] Every user has their own account and PIN; no shared logins
- [ ] Disk encryption on both servers; recovery keys in the safe
- [ ] TLS working on every device; POS app installed and paired on every terminal
- [ ] Every printer prints, every drawer opens, every scanner scans
- [ ] Backups running; both external drives tested; first restore drill passed using the printed key
- [ ] Sync status green both ways; terminal offline test passed at each counter
- [ ] UPS clean-shutdown test passed
- [ ] Opening stock and opening balances signed off
- [ ] Fiscal year 2084/85 open with fresh series; test invoices issued in the training instance only
- [ ] Staff trained; cheat sheets at every counter
- [ ] Developer contact and these runbooks printed and kept at each outlet

## 10.13 Runbooks

| Situation | Do this |
|---|---|
| Outlet server will not start | Terminals keep billing offline. Check power and the UPS; if the disk has failed, set up the spare PC (section 10.4), restore the latest backup from the backup disk or the other outlet, re-pair terminals. Queued bills upload when the server is back. |
| Internet down | Nothing to do. Sync resumes on its own. Record eSewa/Khalti/QR references as usual. |
| Sync status red for over an hour | Check the WireGuard tunnel (`wg show`), then the sync log on the status page. A schema mismatch means one node missed an update. |
| Disk nearly full | The health page warns at 80 %. Retention clears old backups; if the database itself has grown, plan a bigger SSD. |
| Printer not printing | Check the printer's IP with its self-test; reprints from the POS are logged as copies. Use the browser fallback in the meantime. |
| Power cut | The UPS keeps the server, router and printers up; after 5 minutes on battery the server shuts down cleanly and restarts when power returns. Terminals on battery keep billing offline. |
| Forgotten password | Owner resets it in Users. If the owner is locked out: `php artisan erp:owner-reset` on the server console (section 7.4 of [07-security.md](07-security.md)). |
| Tablet lost | See [07-security.md](07-security.md#713-incident-runbooks). |

## 10.14 Monitoring

- **Status page** (`/admin/status`, `system.view`): database, queue lag, disk space,
  last backup, last restore test, sync lag per peer, unsynced terminal bills, invoice
  gaps, printer reachability, UPS state.
- **Notifications:** backup failed, restore test failed, sync lag over 1 hour, disk over
  80 %, UPS on battery, invoice gap, hash chain broken.
- **Optional daily email** to the owner (needs internet and an SMTP account): yesterday's
  sales per outlet, VAT to date, and the status page summary.
