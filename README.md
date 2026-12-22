# Accounting System

Invoicing, payment tracking, expenses, purchasing, and profit-loss reporting for small
businesses. Built with Laravel 12, PHP 8.2, and Blade.

The interface and seed data are in Nepali (`ne`), with English available via the
language switcher.

## Features

| Module          | What it covers                                                   |
| --------------- | ---------------------------------------------------------------- |
| Dashboard       | Revenue, receivables, expenses, monthly totals, recent activity  |
| Products        | Item catalogue with SKU, price, and stock                        |
| Clients         | Customer records including PAN and contact details               |
| Suppliers       | Vendor records for payables                                      |
| Invoices        | Line items, discount, VAT, status tracking, printable view; immutable once issued |
| Credit notes    | Returns and corrections against issued invoices, with VAT reversal |
| Payments        | Full and partial payments against invoices, paid/due balances    |
| Expenses        | Categorised expense tracking by date                             |
| Purchase Orders | Orders raised to suppliers with line items                       |
| Ledger          | Double-entry general ledger: balanced journals for every document |
| Reports         | Report index and profit & loss statement                         |
| Administration  | Users, roles, and permission assignment                          |

The design for the full multi-outlet ERP, POS and Nepal tax-invoice system this
project is growing into is in [docs/design](docs/design/README.md).

### Invoicing rules

- Invoices are numbered `INV-000001`, `INV-000002`, … within each Nepali fiscal year
  (Shrawan 1 to the end of Ashadh), restarting on Shrawan 1. An invoice is identified
  by its number together with its fiscal year (for example `INV-000412`, FY 2083/84).
  Numbers are allocated under a database row lock, so they never collide or skip.
- Tax is `none` or `vat` (13 %), applied after the discount. Amounts are calculated
  in exact decimals (`App\Domain\Tax\VatCalculator`), and VAT is rounded to the paisa.
- **Issued invoices cannot be edited or deleted**, by the application or directly in
  the database (triggers refuse it). To take goods back or correct an invoice, issue
  a credit note from the invoice page; it reverses the sales and VAT for the returned
  lines.
- An invoice is `unpaid`, `partial`, `paid`, or `returned`, derived from its total,
  the payments received and the credit notes issued.
- Invoices past their `due_date` while still unpaid are treated as overdue.

### Ledger

- Every invoice, credit note, payment and expense posts a balanced double-entry
  journal (`App\Domain\Accounting\PostingService`) against the seeded chart of
  accounts. The database refuses to post an unbalanced entry and refuses any change
  to a posted one.
- Editing a payment or expense posts a reversal of its old entry and a new entry;
  deleting one posts a reversal. Nothing in the ledger is ever overwritten.
- **After upgrading an existing installation**, run `php artisan accounting:post-history`
  once to post documents saved before the ledger existed (add `--dry-run` to see the
  counts first). The ledger page warns while any remain unposted. The old
  `transactions` table is kept for reference but is no longer written.

## Requirements

- PHP 8.2 or newer
- Composer 2
- Node.js 20 or newer
- SQLite (default for local development), MySQL 8 / MariaDB 10.4+, or PostgreSQL 16+
  (the planned production database; needs the `pdo_pgsql` PHP extension)

## Installation

```bash
composer run setup
```

That installs dependencies, creates `.env` from `.env.example`, generates the app key,
runs migrations, and builds the front end. This is the local development setup; for
a server, see [Deployment](#deployment). For SQLite, create the database file first:

```bash
touch database/database.sqlite
```

To seed roles, permissions, and starter accounts:

```bash
php artisan db:seed
```

## Seeded accounts

| Role                       | Email                  | Password         |
| -------------------------- | ---------------------- | ---------------- |
| सुपर प्रशासक (super admin) | `admin@gmail.com`      | `Admin@123`      |
| प्रशासक (admin)            | `manager@gmail.com`    | `Manager@123`    |
| लेखापाल (accountant)       | `accountant@gmail.com` | `Accountant@123` |
| लेखापरीक्षक (auditor)      | `auditor@gmail.com`    | `Auditor@123`    |

> These exist for local development only. With `APP_ENV=production`, `db:seed` creates
> the roles but not these accounts; create the first real account with
> `php artisan accounting:create-admin`.

## Deployment

The production setup is Docker Compose: nginx, PHP-FPM, a queue worker, the
scheduler, PostgreSQL 16 and nightly database backups.

```bash
cp .env.production.example .env     # fill in the REQUIRED values
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan db:seed --force
docker compose up -d
docker compose exec app php artisan accounting:create-admin
```

[docs/deployment.md](docs/deployment.md) covers HTTPS, updates, backups and
restores, and running without Docker.

## Development

```bash
composer run dev
```

This starts the PHP server, the queue worker, and the Vite dev server together.

Other useful commands:

```bash
composer run test      # run the Pest test suite
vendor/bin/pint        # format PHP code
```

## Access control

Authentication is handled by Laravel's session guard. On top of that there are two
middleware layers:

- `permission:dashboard.view` gates entry to the `/accounting` area; each module
  inside it is gated by its own permission (`products.manage`, `invoices.manage`, …).
- `permission:users.manage` and `permission:roles.manage` gate user and role
  administration, and `permission:audit.view` gates the audit log.

Signed-in users can reset their own password through the "Forgot Password?" link.
Accounts are still only created by an administrator.

Permissions available for assignment:

`products.manage`, `clients.manage`, `suppliers.manage`, `invoices.manage`,
`payments.manage`, `expenses.manage`, `purchase-orders.manage`, `reports.view`,
`users.manage`, `roles.manage`.

## Project layout

```
app/Http/Controllers/Accounting/   Accounting module controllers
app/Http/Middleware/               Role, permission, and locale middleware
app/Models/                        Eloquent models
resources/views/accounting/        Blade views for the accounting module
resources/views/dashboard/pages/   User and role administration views
routes/web.php                     Route definitions
tests/Feature/                     Pest feature tests
```

## Notes

- This project was converted from an earlier news portal. The folder and GitHub
  repository are still named `accounting-system`, which is a leftover and no longer reflects
  what the software does. There is no AI functionality in the codebase.
- `2026_06_14_000010_remove_news_features.php` drops the tables from that earlier
  version. It has no `down()` implementation, so rolling it back is not supported.

## License

MIT
