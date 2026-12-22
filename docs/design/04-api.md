# 4. API Structure

The back office stays server-rendered Blade and calls the application actions
directly. The REST API exists for the POS app, device pairing, node-to-node sync and
future integrations such as an owner's mobile app. Both paths run the same actions,
so business rules live in one place.

## 4.1 Conventions

| Topic | Rule |
|---|---|
| Base URL | `https://erp-a.store.internal/api/v1` (each outlet's own host) |
| Format | JSON, `snake_case` keys, UTF-8 |
| Money | Strings with two decimals: `"5424.00"`. Never JSON numbers, which lose precision. |
| Quantities | Strings: `"1"`, `"2.500"` |
| Dates | `"2026-12-05"` (AD) with a companion `"*_bs": "2083-08-20"` on every business date |
| Timestamps | ISO 8601 with offset: `"2026-12-05T15:42:10+05:45"` |
| IDs | UUIDv7 strings. Clients that create documents generate the ID. |
| Outlet context | Implied by the paired device for POS calls. Owner and accountant calls pass `?outlet_id=` or `?outlet_id=all`. |
| Lists | Cursor pagination `?cursor=…&limit=50` (max 200); filters `?filter[status]=issued`; sort `?sort=-invoice_date` |
| Idempotency | Every `POST` that creates a document must send `Idempotency-Key` (the document's UUID). A repeat with the same key returns the stored response with status `200`. |
| Optimistic locking | Master-data `PUT` must send `If-Match: "<version>"`; a stale version returns `412 Precondition Failed`. |
| Errors | RFC 9457 problem details (`application/problem+json`) with a stable `code` |
| Versioning | URL major version (`/v1`). Additive changes do not bump it. A node accepts the current and previous minor POS app versions. |
| Rate limits | Login and PIN: 5 attempts per minute per user and IP, then a 15-minute lockout. Other endpoints: 300 per minute per token. |
| Language | `Accept-Language: ne` or `en` selects error message language |

### Error format

```json
HTTP/1.1 422 Unprocessable Content
Content-Type: application/problem+json

{
  "type": "https://erp.internal/problems/discount-limit",
  "title": "Discount above your limit",
  "status": 422,
  "code": "APPROVAL_REQUIRED",
  "detail": "A 15% discount needs manager approval (your limit is 5%).",
  "errors": { "lines.0.discount.value": ["Above limit"] },
  "approval": { "action": "pos.discount", "requested": "15" }
}
```

Stable codes: `VALIDATION_FAILED`, `APPROVAL_REQUIRED`, `PERIOD_LOCKED`,
`INSUFFICIENT_STOCK`, `CREDIT_LIMIT_EXCEEDED`, `TOTALS_MISMATCH`, `SEQUENCE_GAP`,
`DUPLICATE_DOCUMENT`, `SESSION_CLOSED`, `DEVICE_REVOKED`, `SCHEMA_MISMATCH`,
`OWNERSHIP_VIOLATION`, `FORBIDDEN`, `NOT_FOUND`.

## 4.2 Authentication

| Client | Mechanism |
|---|---|
| Back office (browser) | Laravel session cookie, as today. Same-origin requests to `/api/v1` work through Sanctum's stateful domains. |
| POS terminal | 1. An admin creates a terminal and gets a one-time pairing code. 2. The device calls `POST /devices/pair` and receives a **device token** (Sanctum, abilities `pos:*`, bound to outlet and terminal). 3. A cashier signs in with user code and PIN via `POST /pos/login` and gets a **user token** valid only on that device, expiring at shift end or after 12 hours. Requests send both tokens. |
| Peer node | **Node token** with ability `sync:*`, accepted only from the peer's WireGuard address |
| Integrations (later) | Personal access tokens with narrow abilities, created by the owner |

## 4.3 Endpoint catalogue

Permissions are the slugs from [07-security.md](07-security.md#73-roles-and-permissions).

### Auth, devices and session

| Method | Path | Purpose | Permission |
|---|---|---|---|
| POST | `/devices/pair` | Exchange a pairing code for a device token | Pairing code |
| POST | `/pos/login` | PIN sign-in on a paired device | Device token |
| POST | `/pos/lock` | Lock the POS screen and drop the user token | Any |
| POST | `/auth/logout` | End the session or token | Any |
| GET | `/me` | Current user, role, permissions, outlets, discount limit | Any |

### Platform

| Method | Path | Purpose | Permission |
|---|---|---|---|
| GET | `/outlets` | Outlets the user can see | Any |
| GET, POST, DELETE | `/terminals`, `/terminals/{id}` | List, create (returns pairing code), revoke | `settings.manage` |
| GET | `/fiscal-years`, `/periods` | Fiscal years and BS periods | Any |
| POST | `/periods/{id}/lock`, `/periods/{id}/unlock` | Period lock | `periods.lock`, `periods.unlock` |
| POST | `/fiscal-years/{id}/close` | Run year-end closing | `fiscal-year.close` |
| GET, PUT | `/settings/{group}` | Settings by group | `settings.manage` |
| GET | `/notifications` · POST `/notifications/{id}/read` | Bell menu | Any |
| GET | `/system/health` | Database, queue, disk, backup, sync | `system.view` |

### Catalogue

| Method | Path | Purpose | Permission |
|---|---|---|---|
| CRUD | `/categories`, `/brands`, `/size-groups`, `/colors` | Masters | `catalog.manage` |
| GET, POST | `/products` | Search and create styles | `catalog.view`, `catalog.manage` |
| GET, PUT | `/products/{id}` | Style detail with variants | `catalog.view`, `catalog.manage` |
| POST | `/products/{id}/variants/generate` | Create the size × colour matrix | `catalog.manage` |
| GET | `/variants?barcode=…` · `/variants?q=…` | Scan and search lookup | `catalog.view` |
| PUT | `/variants/{id}` | Price, barcode, active flag (keeps price history) | `catalog.manage`, `prices.manage` |
| POST | `/labels/print` | Print labels: variant IDs, quantities, template, printer | `labels.print` |
| CRUD | `/promotions` | Promotions | `prices.manage` |
| GET | `/pos/catalog?since=…` | Delta of variants, prices and promotions for the POS cache | Device token |

### Inventory

| Method | Path | Purpose | Permission |
|---|---|---|---|
| GET | `/stock?outlet_id=&variant_id=&below_reorder=1` | Balances | `stock.view` |
| GET | `/stock/movements` | Stock ledger | `stock.view` |
| POST | `/stock-adjustments` · `/{id}/approve` | Adjust, approve | `stock.adjust`, `stock.approve` |
| POST | `/stock-transfers` | Create a draft transfer | `transfers.manage` |
| POST | `/stock-transfers/{id}/dispatch` · `/receive` · `/cancel` | Transitions | `transfers.manage` |
| POST | `/stock-counts` · PUT `/{id}/lines` · POST `/{id}/post` | Stock count | `stock.count`, `stock.approve` |
| GET | `/batches` | Batches and age | `stock.view` |

### POS and sales

| Method | Path | Purpose | Permission |
|---|---|---|---|
| POST | `/pos/sessions` | Open a shift with the counted float | `pos.sell` |
| POST | `/pos/sessions/{id}/cash-movements` | Cash in or out with reason | `pos.cash-movement` |
| POST | `/pos/sessions/{id}/close` | Blind count by denomination; returns the Z report | `pos.sell` |
| GET, POST, DELETE | `/pos/held-bills` | Held bills (only when online; offline they stay on the device) | `pos.sell` |
| POST | `/pos/sales` | Issue a tax invoice | `pos.sell` |
| POST | `/pos/exchanges` | Credit note + new invoice in one transaction | `pos.refund` |
| POST | `/approvals` | Manager PIN approval; returns a one-use approval token | Approver's permission |
| GET | `/sales-invoices` · `/{id}` | List and detail | `sales.view` |
| GET | `/sales-invoices/lookup?no=A1-000412&fy=2083/84` | Find a bill for a return | `pos.refund` |
| POST | `/sales-invoices/{id}/prints` | Log a print, get a print payload (`format=thermal80\|thermal58\|a4`) | `sales.view`; reprint needs `invoices.reprint` |
| GET | `/sales-invoices/{id}/pdf` | A4 PDF (logged as a print) | `sales.view` |
| POST | `/credit-notes` | Sales return or refund | `pos.refund` |
| GET | `/credit-notes/{id}` | Detail | `sales.view` |

### Customers and receivables

| Method | Path | Purpose | Permission |
|---|---|---|---|
| CRUD | `/customers` | Customer master | `customers.manage` (quick-add: `pos.sell`) |
| GET | `/customers/{id}/statement` · `/loyalty` · `/history` | Ledger, points, purchases | `customers.view` |
| POST | `/customers/{id}/loyalty-adjustments` | Manual points adjustment | `customers.manage` |
| POST | `/customer-receipts` | Receipt with allocations | `receivables.manage` |
| GET | `/receivables/aging` | Aging | `receivables.view` |

### Suppliers and purchasing

| Method | Path | Purpose | Permission |
|---|---|---|---|
| CRUD | `/suppliers` · GET `/{id}/statement` | Supplier master and ledger | `suppliers.manage` |
| CRUD | `/purchase-orders` · POST `/{id}/approve` | Purchase orders | `purchases.manage`, `purchases.approve` |
| POST | `/goods-receipts` | GRN at the user's outlet | `goods.receive` |
| POST | `/supplier-bills` | Supplier invoice, matched to GRN lines | `purchases.manage` |
| POST | `/purchase-returns` | Debit note | `purchases.manage` |
| POST | `/supplier-payments` | Payment with allocations | `payables.manage` |
| GET | `/payables/aging` | Aging | `payables.view` |

### Accounting

| Method | Path | Purpose | Permission |
|---|---|---|---|
| GET, POST, PUT | `/accounts` | Chart of accounts (tree) | `accounts.manage` |
| GET, POST | `/journal-entries` | List and manual journal | `journals.view`, `journals.post` |
| POST | `/journal-entries/{id}/reverse` | Reversal entry | `journals.post` |
| GET, POST | `/expenses` | Expense vouchers | `expenses.manage` |
| POST | `/petty-cash/replenish` | Top up the imprest float | `expenses.manage` |
| POST | `/bank-statements/import` | CSV import | `bank.reconcile` |
| POST | `/reconciliations` · `/{id}/match` · `/{id}/close` | Reconciliation | `bank.reconcile` |
| POST | `/opening-balances` | Go-live opening entries | `opening.manage` |

### Reports

All `GET`, with `format=json|pdf|xlsx`, plus `from`, `to` (AD) or `period_bs`, and
`outlet_id`. Exports over 5,000 rows return `202 Accepted` with an export job ID;
`GET /exports/{id}` returns the file when ready.

| Path | Permission |
|---|---|
| `/reports/dashboard` | `dashboard.view` |
| `/reports/sales/daily` · `/monthly` · `/by-outlet` · `/by-item` · `/by-cashier` | `reports.sales` |
| `/reports/vat/sales-register` · `/purchase-register` · `/monthly-summary` · `/ird-view` | `reports.vat` |
| `/reports/purchases` | `reports.purchases` |
| `/reports/profit-analysis` | `reports.profit` |
| `/reports/stock/valuation` · `/aging` · `/movement` · `/negative` | `reports.stock` |
| `/reports/ledger/customer/{id}` · `/supplier/{id}` · `/account/{id}` | `reports.ledgers` |
| `/reports/trial-balance` · `/income-statement` · `/balance-sheet` · `/cash-flow` | `reports.financial` |
| `/reports/day-book` · `/cash-book` · `/bank-book` | `reports.financial` |
| `/reports/controls/{name}` | `reports.controls` |

### Administration

| Method | Path | Purpose | Permission |
|---|---|---|---|
| CRUD | `/users`, `/roles` · GET `/permissions` | Users and roles | `users.manage`, `roles.manage` |
| GET | `/audit-logs` · `/audit-logs/verify` | Audit trail and hash-chain check | `audit.view` |
| GET, POST | `/backups` | List, run now | `backups.manage` |
| POST | `/backups/{id}/restore` | Restore; requires password re-entry | `backups.restore` (Owner only) |

### Node-to-node sync

| Method | Path | Purpose |
|---|---|---|
| POST | `/sync/push` | Send a batch of outbox events |
| GET | `/sync/pull?cursor=…&limit=500` | Fetch the peer's events after a cursor |
| GET | `/sync/status` | Cursors, lag, schema version |
| GET | `/sync/snapshot` | Stream a bootstrap snapshot for a new node |

## 4.4 Key payloads

### Issue a sale from the POS

```http
POST /api/v1/pos/sales
Authorization: Bearer <device token>
X-User-Token: <user token>
Idempotency-Key: 0193a6f2-7c1e-7d40-9b8a-3c2f5e1d9a10
```

```json
{
  "id": "0193a6f2-7c1e-7d40-9b8a-3c2f5e1d9a10",
  "session_id": "0193a5d0-1111-7aaa-8bbb-000000000001",
  "invoice_no": "A1-000412",
  "fiscal_year": "2083/84",
  "issued_at": "2026-12-05T15:42:10+05:45",
  "issued_offline": false,
  "invoice_type": "tax",
  "customer_id": "0193a000-2222-7ccc-8ddd-000000000777",
  "buyer": { "name": "Ram Shrestha", "pan": null, "address": "Lalitpur", "phone": "98XXXXXXXX" },
  "lines": [
    { "variant_id": "0193…01", "quantity": "1", "mrp": "2260.00",
      "discount": { "type": "percent", "value": "10" } },
    { "variant_id": "0193…02", "quantity": "1", "mrp": "3390.00", "discount": null }
  ],
  "bill_discount": null,
  "loyalty_redeem_points": 0,
  "tenders": [
    { "method": "cash", "amount": "3000.00", "tendered": "3000.00" },
    { "method": "esewa", "amount": "2424.00", "reference": "0BXK7Q2" }
  ],
  "approvals": [],
  "client_totals": {
    "subtotal": "5000.00", "discount_amount": "200.00", "taxable_amount": "4800.00",
    "exempt_amount": "0.00", "vat_amount": "624.00", "round_off": "0.00",
    "grand_total": "5424.00"
  },
  "app_version": "1.4.0"
}
```

Server behaviour:

1. Checks the device, user, open session and the terminal's next expected number.
2. Recomputes totals with `VatCalculator`. Online: a mismatch returns
   `422 TOTALS_MISMATCH` and the terminal does not print. Offline-issued
   (`issued_offline: true`): the printed totals are stored as the legal record and a
   review item is raised.
3. Checks discount limits and approval tokens, credit limit and tender sum.
4. In one transaction: invoice, lines, tenders, journal entry, stock movements,
   loyalty entries, `daily_sales_summary` upsert, outbox event.

```json
HTTP/1.1 201 Created

{
  "data": {
    "id": "0193a6f2-7c1e-7d40-9b8a-3c2f5e1d9a10",
    "invoice_no": "A1-000412",
    "fiscal_year": "2083/84",
    "invoice_date": "2026-12-05",
    "invoice_date_bs": "2083-08-20",
    "subtotal": "5000.00",
    "discount_amount": "200.00",
    "taxable_amount": "4800.00",
    "exempt_amount": "0.00",
    "vat_amount": "624.00",
    "round_off": "0.00",
    "grand_total": "5424.00",
    "change_due": "0.00",
    "loyalty": { "earned": 54, "balance": 312 },
    "print_url": "/api/v1/sales-invoices/0193a6f2-7c1e-7d40-9b8a-3c2f5e1d9a10/prints"
  }
}
```

### Catalogue delta for the POS cache

```http
GET /api/v1/pos/catalog?since=01JEXAMPLECURSOR&limit=1000
```

```json
{
  "variants": [
    { "id": "0193…01", "sku": "SHR-0123-BLU-M", "barcodes": ["2000001234567"],
      "name": "Slim Fit Oxford Shirt", "size": "M", "color": "Blue",
      "mrp": "2260.00", "vat_class": "taxable", "category_id": "…", "brand_id": "…",
      "active": true, "version": 7 }
  ],
  "promotions": [],
  "deleted_variant_ids": [],
  "next_cursor": "01JEXAMPLECURSOR2",
  "has_more": false
}
```

### Sync push

```json
POST /api/v1/sync/push
Authorization: Bearer <node token>

{
  "node_id": "0193…b0",
  "schema_version": "2027_05_20_000000_create_sync_tables",
  "events": [
    {
      "seq": 18234,
      "event_id": "0193a6f2-9999-7000-8000-000000000001",
      "entity": "sales_invoice",
      "entity_id": "0193a6f2-7c1e-7d40-9b8a-3c2f5e1d9a10",
      "op": "upsert",
      "hlc": "2026-12-05T10:00:00.120Z-0004-0193…b0",
      "payload": { "invoice": {}, "lines": [], "tenders": [], "journal_entry": {}, "stock_movements": [] }
    }
  ]
}
```

```json
{ "acked_seq": 18234, "rejected": [] }
```

A rejected event (for example, an ownership violation) is listed with its code and
does not stop the batch; it is retried only after someone resolves it.
