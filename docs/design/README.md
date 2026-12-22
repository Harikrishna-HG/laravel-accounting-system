# Clothing Retail ERP: System Design

This is the design for growing this Laravel accounting app into an offline-first
accounting, inventory and point-of-sale system for a clothing business with two
outlets in Nepal.

| | |
|---|---|
| Status | Draft 1, for review |
| Date | 2026-12-05 (२०८३ मंसिर २०) |
| Baseline | commit `ed6b8bd` of this repository |
| Fiscal year used in examples | 2083/84 (2026-07-17 to 2027-07-16) |

## Documents

| # | Deliverable | Where |
|---|---|---|
| 1 | Complete system architecture | [01-architecture.md](01-architecture.md) |
| 2 | Database design | [02-database.md](02-database.md) |
| 3 | ER diagrams | [02-database.md, section 2.3](02-database.md#23-er-diagrams) |
| 4 | Module breakdown | [03-modules.md](03-modules.md) |
| 5 | API structure | [04-api.md](04-api.md) |
| 6 | User flow diagrams | [05-user-flows.md](05-user-flows.md) |
| 7 | Screen designs | [06-screens.md](06-screens.md) |
| 8 | Security design | [07-security.md](07-security.md) |
| 9 | Nepal tax invoice format | [08-tax-invoice.md](08-tax-invoice.md) |
| 10 | Development roadmap | [09-roadmap.md](09-roadmap.md) |
| 11 | Deployment plan for local installation | [10-deployment.md](10-deployment.md) |
| 12 | Scalability plan | [11-scalability.md](11-scalability.md) |

Diagrams are written in Mermaid. They render on GitHub and in VS Code with a Mermaid
preview extension.

## The design on one page

- **One server per outlet.** Each outlet runs its own server PC with the full
  application and a full copy of the database. The two servers sync with each other
  over an encrypted WireGuard tunnel whenever the internet is up. Neither outlet ever
  needs the internet or the other outlet in order to sell. Data is stored only at
  the two premises and never in a third-party cloud.
- **Terminals keep billing when the server is down.** The POS is a Progressive Web
  App (PWA) that caches the catalogue and queues invoices in the browser's
  IndexedDB storage. Each billing counter has its own invoice number series, so an
  offline terminal can keep issuing correctly numbered tax invoices.
- **Each row has exactly one writer.** Sales, stock movements and receipts belong
  to the outlet where they happened. Master data (products, prices, accounts)
  belongs to head office (HQ). Because no two nodes ever edit the same money or
  stock row, sync needs no conflict resolution for anything financial.
- **Ledger first.** Every business document posts a balanced double-entry journal
  and, where goods move, an entry in the stock ledger. Balances, reports and the
  dashboard are all derived from those two ledgers.
- **Tax documents are immutable.** An issued tax invoice is never edited or deleted.
  Mistakes are corrected with a credit note, and every print is logged, with
  reprints marked "Copy of Original".
- **Build on what exists.** Laravel 12, Blade, the role and permission middleware,
  the append-only audit log, the Bikram Sambat (BS) date support and the Devanagari
  PDF fonts all stay. The changes are PostgreSQL, a domain layer, real double-entry
  accounting, a variant-aware inventory and the POS app.

## Key decisions

| # | Decision | Choice | Main reason |
|---|---|---|---|
| D1 | Topology | One server per outlet, full database at each, async sync over WireGuard | Each outlet keeps working when the internet or the other outlet is down, and data stays on premises |
| D2 | Terminal offline mode | POS as a PWA with an IndexedDB queue and a per-terminal invoice series | Billing continues even if the outlet server fails, with no number collisions |
| D3 | Sync conflicts | Single-writer ownership per row; money and stock are append-only | No merge logic for financial data |
| D4 | Back-office framework | Keep Laravel 12 + Blade, add Alpine.js | Auth, roles, audit, PDFs and Nepali UI already work |
| D5 | POS front end | Vue 3 + Pinia + Dexie (IndexedDB), built by the existing Vite | An offline cart and queue needs a real client app; Blade pages cannot run offline |
| D6 | Database | PostgreSQL 16 | Deferred constraint triggers (balanced journals), transactional DDL, strict types, solid backup tooling. MySQL 8 is a workable fallback |
| D7 | Primary keys | UUIDv7 on all business tables | Unique across servers and offline terminals, still time-ordered for indexes. Laravel 12's `HasUuids` generates v7 |
| D8 | Accounting model | Accounts + journal entries + journal lines, replacing `transactions` | Trial balance, balance sheet and cash flow need real double-entry |
| D9 | Inventory model | Append-only stock ledger + per-outlet balance table, weighted average cost | Auditable, handles transfers and valuation; WAC is the simplest acceptable method for apparel |
| D10 | Money arithmetic | `brick/math` (`BigDecimal`) in PHP, `NUMERIC` in the database | No floating-point rounding errors on VAT |
| D11 | Printing | Network ESC/POS printers driven by the server, browser print as fallback | Same behaviour from tablets and PCs, and no USB drivers on Android |
| D12 | Go-live date | 2084 Shrawan 1 (2027-07-17), the start of FY 2084/85 | Clean opening balances and fresh invoice series |

## Current codebase compared with this design

| Area | Today | This design |
|---|---|---|
| Outlets | None; one implicit location | `outlets`, `terminals`, outlet scope on every document |
| Products | Flat `products` row with an integer `stock_quantity` edited by hand | Product (style) → variants (size × colour) → barcodes, batches, stock ledger per outlet |
| Stock movement | Sales and purchase orders do not change stock at all | Every sale, return, receipt, transfer and adjustment writes a stock movement |
| Accounting | Single-entry `transactions` table (one row per invoice/payment/expense) | Chart of accounts, balanced journals, trial balance, balance sheet, cash flow |
| Invoices | Editable and soft-deletable after issue; numbered `INV-YYYYMMDD-NNNN` per day | Immutable tax invoices numbered per fiscal year and series; credit notes for corrections |
| VAT | `tax_type` none / vat 13% / service 5%, computed with floats | VAT engine with VAT-inclusive pricing, per-line taxable amounts, round-off, registers, monthly summary |
| Customers | `clients` with stored `balance` adjusted by increment/decrement | Customers with balances derived from the receivables ledger, plus loyalty and credit limits |
| Purchasing | Purchase orders only | PO → goods receipt (GRN) → supplier bill → payment, purchase returns |
| POS | None | Touch POS PWA with barcode, holds, split tenders, returns and exchanges |
| Database | SQLite in dev, MySQL documented | PostgreSQL 16 everywhere except unit tests |
| API | None | REST `/api/v1` with Sanctum for the POS, devices and node sync |
| Backup | None | Automatic encrypted daily backups to local disk, external drive and the other outlet |

### Must change before using this for VAT billing

These come from reading the current code. Each one would be a problem in an IRD
audit or would make the books wrong.

1. **Invoices can be edited and deleted after issue.** `InvoiceController::update()`
   rewrites items and totals, and `destroy()` soft-deletes the invoice and its ledger
   row ([InvoiceController.php](../../app/Http/Controllers/Accounting/InvoiceController.php)).
   Issued tax invoices must be immutable and corrected only by credit note.
2. **Invoice numbers restart every day and can collide.** `Invoice::generateInvoiceNumber()`
   reads the last number and adds one with no lock, so two cashiers saving at the
   same moment get the same number and one save fails on the unique index
   ([Invoice.php](../../app/Models/Invoice.php)). Numbers must be sequential per
   fiscal year and allocated under a row lock.
3. **Sales never reduce stock and purchases never add it.** Nothing outside the
   product form touches `stock_quantity`, so stock figures and COGS cannot be right.
4. **The ledger is single-entry.** `transactions` stores one row per document with a
   running "balance" that is just the document total. There is no chart of accounts,
   so a trial balance or balance sheet cannot be produced from it.
5. **VAT is computed with floats and never rounded.** `$taxable * 0.13` is stored
   straight into a `decimal(14,2)`, leaving rounding to the database driver.
6. **The 5% "service" tax type does not apply** to a clothing retailer and should be
   removed.
7. **Customer balances are maintained by hand.** `increment('balance')` and
   `decrement('balance')` calls in the invoice and payment controllers drift as soon
   as one path is missed. Balances should be computed from ledger entries.
8. **The audit log's append-only trigger has no PostgreSQL branch.**
   `2026_09_28_000004_add_append_only_trigger_to_audit_logs.php` handles only MySQL
   and SQLite; on PostgreSQL the log would silently be mutable.
9. **Sessions are not encrypted** (`SESSION_ENCRYPT=false`) and quantities are
   integers, which blocks fabric sold by the metre.

### What carries over unchanged or nearly so

- Session authentication, password reset, `CheckPermission` and `CheckRole` middleware.
- The `Auditable` trait, `AuditRecorder` and the append-only `audit_logs` table (gains
  a hash chain and a PostgreSQL trigger).
- `NepaliDate` and the bundled Mukta font for Devanagari PDFs.
- English and Nepali language files and the language switcher.
- dompdf-based A4 invoice PDF (re-templated to the format in
  [08-tax-invoice.md](08-tax-invoice.md)).
- The Pest test suite and its conventions.
- Suppliers, purchase orders and expenses, which are extended rather than rewritten.

## Verify with a tax advisor or IRD before go-live

The design follows the VAT Act 2052, VAT Rules 2053 and IRD's electronic billing
procedure as they are commonly implemented by Nepali billing software. The items
below are either rules that change from time to time or points where practice
varies. Confirm each one before the system issues real invoices.

- **Billing software approval.** IRD requires software that issues VAT invoices to be
  registered or approved. Confirm the current process, including for software built
  for your own use.
- **Invoice series per outlet and per counter.** Separate sequential series per
  billing point is common practice; confirm it is acceptable for your registration.
- **Abbreviated tax invoice.** Confirm the current amount limit and rules for walk-in
  customers who do not give a PAN.
- **CBMS real-time reporting.** IRD's Central Billing Monitoring System applies above
  a turnover threshold. Confirm whether your turnover crosses it; the design has an
  adapter for it, switched off by default.
- **Register formats.** Confirm the current column layout of the sales register,
  purchase register and the "materialized view" IRD inspects.
- **Loyalty points and wallet fees.** Confirm how points redemptions and eSewa,
  Khalti and card charges should be treated for VAT.
- **Exempt goods.** Confirm whether anything you sell is VAT-exempt.

## Glossary

| Term | Meaning |
|---|---|
| AD / BS | Gregorian date / Bikram Sambat (Nepali) date |
| FY | Nepali fiscal year, Shrawan 1 to Ashadh end (mid-July to mid-July) |
| PAN | Permanent Account Number, the taxpayer ID printed on invoices |
| IRD | Inland Revenue Department of Nepal |
| CBMS | IRD's Central Billing Monitoring System |
| COA | Chart of accounts |
| GRN | Goods receipt note: stock physically received from a supplier |
| WAC | Weighted average cost |
| COGS | Cost of goods sold |
| HQ node | The server at Outlet A, which owns master data |
| Node | One outlet server (application + database) |
| Terminal | A paired POS device (tablet, desktop or laptop) at one billing counter |
| PWA | Progressive Web App: a web app that installs on the device and works offline |
| Outbox / inbox | Tables holding change events waiting to be sent to, or received from, the other node |
