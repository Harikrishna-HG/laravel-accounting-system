# 3. Module Breakdown

Each module lists its features, the rules that matter, and what it posts to the
accounting and stock ledgers. Permission slugs are listed in
[07-security.md](07-security.md#73-roles-and-permissions).

```mermaid
flowchart LR
    CAT[Catalogue] --> INV[Inventory]
    PUR[Purchasing] --> INV
    PUR --> AP[Payables]
    POS[POS and Sales] --> INV
    POS --> AR[Customers and Receivables]
    POS --> TAX[VAT]
    PUR --> TAX
    INV --> GL[(General Ledger)]
    AP --> GL
    AR --> GL
    TAX --> GL
    EXP[Expenses and Petty Cash] --> GL
    BANK[Bank and Reconciliation] --> GL
    GL --> REP[Reports and Dashboard]
    INV --> REP
    POS --> REP
    PLAT[Platform: outlets, users, sync, backup] -.-> CAT & POS & GL
```

## 3.1 Dashboard

One dashboard with tiles that respect the user's outlet access. Owners and
accountants get an outlet switcher with "All outlets".

| Tile | Definition | Source |
|---|---|---|
| Today's sales | Σ invoice grand totals − Σ credit-note totals for today; shows bill count and average bill value | `daily_sales_summary` |
| This month's sales | Same, for the current BS month to date, with an AD-month toggle and comparison with last month to the same day | `daily_sales_summary` |
| Sales by outlet | Today and month to date per outlet, as a bar chart | `daily_sales_summary` |
| Top-selling products | Top 10 styles by quantity and by net sales over 7 or 30 days, with drill-down to sizes and colours | `sales_invoice_lines` |
| Low stock | Variants at or below their reorder level per outlet, grouped by style. "Broken size run" flags a style that is missing core sizes while others are in stock. | `stock_balances`, `outlet_variant_settings` |
| Pending receivables | Total customer balance with aging buckets (0–30, 31–60, 61–90, 90+) and the five largest debtors | `v_receivables_aging` |
| VAT this month | Output VAT, input VAT, net payable for the current BS month, and days left until the return is due | Journal lines on VAT accounts |
| Today's profit and loss | Net sales excluding VAT − COGS = gross profit; minus expenses posted today = net. Margin %. | `daily_sales_summary`, journal lines |
| Cash position | Cash in each open drawer, petty cash, bank and wallet balances | Journal lines |
| System health | Last sync per peer, last successful backup, unsynced terminal bills, invoice gaps | Platform tables |

Tiles refresh every 60 seconds. Every figure links to the report that produced it.

## 3.2 Multi-outlet management

- Outlets with code, name, address, phone, type (`store` now; `warehouse` later) and
  their own receipt footer text.
- Users are assigned one or more outlets (`user_outlets`). Cashiers, storekeepers and
  managers see only their outlets' data; owners and accountants see all.
- Every document carries `outlet_id`. An `OutletScope` global scope filters queries
  by the signed-in user's outlets, so an outlet filter cannot be forgotten in a
  controller.
- Stock transfers between outlets (section 3.3).
- Outlet-wise reports, plus consolidated company reports with "outlet" as a column
  or filter.
- Each outlet has its own cash drawer accounts (`Cash in hand – Outlet A`), while
  revenue, VAT and inventory accounts are shared and split by the `outlet_id`
  dimension on each journal line. That gives both an outlet P&L and a company P&L
  from the same chart.

## 3.3 Inventory

### Catalogue structure for clothing

```
Category (tree)   Men › Shirts › Formal
Brand             any brand you stock, or "House brand"
Product (style)   "Slim Fit Oxford Shirt", style code SHR-0123, season AW26, HS code
  Variants        size × colour matrix → each variant has its own SKU, barcode(s), MRP
                  S/Blue  M/Blue  L/Blue  XL/Blue  S/White  M/White …
```

| Feature | Design |
|---|---|
| Categories | Tree with unlimited depth; a category code feeds SKU generation |
| Brands | Name, code, optional logo |
| Size variants | Size groups: Alpha (XS–XXXL), Waist (26–44), Kids (0–3M … 14Y), Shoes (EU 35–46), Free size. Each size has a sort order so size runs print correctly. |
| Colour variants | Name, Nepali name, hex swatch for the POS grid |
| Matrix entry | Choose sizes and colours, and the system creates every combination. Prices default from the style and can be changed per variant (for example XXL costs more). |
| SKU generation | `{category code}-{style no}-{colour code}-{size}`, for example `SHR-0123-BLU-M`. Editable before the first stock movement, locked after. |
| Barcodes | An internal EAN-13 is generated per variant with prefix `2` (GS1's range for in-store use): `2` + 11-digit sequence + check digit. Suppliers' own barcodes can be added as extra rows in `variant_barcodes`. |
| Label printing | Pick variants and quantities (default quantity = quantity just received). Label shows brand, style, size, colour, MRP and barcode, on 38 × 25 mm stock. |
| Batches | Optional per style (`track_batches`). A batch is created per GRN line, with lot number, supplier, received date and season. Batches serve traceability and stock-age reports, not costing. |
| Costing | Weighted average cost per variant per outlet (see [02-database.md](02-database.md#24-key-table-definitions)) |
| Stock adjustments | Reasons: count correction, damage, lost or stolen, found, sample or gift. Quantity and value per line. Adjustments above a value threshold (default Rs 5,000) need manager approval before they post. |
| Damage and lost records | Adjustment types with a mandatory note and an optional photo. Their own report for insurance and loss tracking. |
| Stock transfers | Draft → dispatched → received (or partly received). Dispatch moves stock out of the source into "in transit"; receipt moves it into the destination. Short or excess receipt quantities need a reason and post as a variance. |
| Stock counts | Full or partial (by category, brand or rack). Count by scanning; the system freezes "expected" at count start and shows variances for approval; approval posts a `count_variance` adjustment. |
| Low stock notifications | Reorder level and reorder quantity per variant per outlet. A daily job plus a check after every sale raises notifications; the reorder report suggests a transfer from the other outlet before suggesting a purchase. |
| Stock aging | Days since the batch or first receipt, to plan end-of-season markdowns |

## 3.4 Point of sale

| Feature | Design |
|---|---|
| Fast billing screen | Search box always focused; scanning a barcode adds the item instantly from the local catalogue cache (target under 100 ms). The product grid by category is for unlabelled items. |
| Barcode scanners | USB or Bluetooth scanners in keyboard mode: keystrokes arriving within 30 ms and ending with Enter are treated as a scan. Tablets can also scan with the camera. |
| Touch-friendly | Minimum 48 px touch targets, number pad for quantity, discount and tender amounts. Designed for 10–11 inch tablets in landscape. |
| Customer selection | Search by phone or name, or quick-add with name and phone. Shows points, credit limit and balance. Walk-in default "Cash". |
| Discounts | Line or bill, as percentage or amount, on the VAT-inclusive price. Limits per role (cashier 5 %, manager 20 %, owner unlimited; configurable). Above the limit, a manager approves with their PIN on the same screen, and the approval is logged. Automatic promotions (season sale, category % off, buy 2 get 10 %) apply before manual discounts. |
| Payment methods | Cash, bank transfer, QR (Fonepay or NepalPay), eSewa, Khalti, card, customer credit, store credit, loyalty points. Several methods can be used on one bill. Each method maps to a ledger account. Non-cash methods require a reference (transaction ID or approval code). |
| Wallet and QR verification | Record-only by default: the cashier types the transaction code shown on the customer's phone. Direct API verification with eSewa or Khalti can be switched on later; it needs the internet. |
| Bill hold and resume | Park a cart with an optional note; resume from the held list on the same terminal. Held bills do not reserve stock and expire at shift close. |
| Returns and refunds | Scan or look up the original bill and pick lines and quantities. A credit note is issued against it. Refund by cash, the original method, or store credit. Needs `pos.refund`; refunds above Rs 2,000 or older than 7 days need manager approval. |
| Exchange | The most common clothing case (different size). One flow issues a credit note for the returned item and a new invoice for the replacement, then settles the difference either way. |
| Shift (POS session) | Open with a counted float; cash in and cash out with reasons; close with a blind count by denomination (Rs 1000, 500, 100, 50, 20, 10, 5, coins). Shows over or short, prints the X report (mid-shift) and Z report (close). |
| Receipts | 80 mm thermal by default, A4 on request, reprint marked "Copy of Original" ([08-tax-invoice.md](08-tax-invoice.md)) |
| Offline | Full billing while the server is unreachable ([01-architecture.md](01-architecture.md#15-offline-first-what-fails-and-what-keeps-working)) |

## 3.5 Nepal tax invoice and VAT

Covered in full in [08-tax-invoice.md](08-tax-invoice.md). Summary:

- Tax invoice and abbreviated tax invoice, credit notes for sales returns, debit
  notes for purchase returns.
- Numbering per fiscal year and series; immutable after issue; print log.
- VAT engine for VAT-inclusive MRP with exact rounding and a round-off line.
- Sales register, purchase register, monthly VAT summary, the IRD view, and an
  optional CBMS adapter.

## 3.6 Accounting

### Chart of accounts (seeded, editable)

| Code | Account | Type |
|---|---|---|
| 1000 | **Assets** | group |
| 1110 / 1111 | Cash in hand – Outlet A / Outlet B | asset · cash |
| 1120 | Petty cash | asset · cash |
| 1130 | Bank accounts (one child per bank account) | asset · bank |
| 1140 | eSewa wallet, Khalti wallet | asset · wallet |
| 1150 | Card and QR settlement (clearing) | asset · clearing |
| 1200 | Accounts receivable (customers) | asset · receivable |
| 1300 | Inventory | asset · inventory |
| 1310 | Goods in transit (inter-outlet) | asset · inventory |
| 1400 | VAT receivable (input VAT) | asset · vat_input |
| 1410 | Advance income tax and TDS receivable | asset |
| 1500 | Fixed assets: furniture, fixtures, computers (with accumulated depreciation children) | asset |
| 1600 | Deposits and prepayments (rent deposit) | asset |
| 2000 | **Liabilities** | group |
| 2100 | Accounts payable (suppliers) | liability · payable |
| 2200 | VAT payable (output VAT) | liability · vat_output |
| 2210 | TDS payable | liability |
| 2300 | Customer advances and store credit | liability |
| 2400 | Salaries payable | liability |
| 2500 | Loans | liability |
| 3000 | **Equity** | group |
| 3100 | Owner's capital | equity |
| 3200 | Drawings | equity |
| 3300 | Retained earnings | equity |
| 3900 | Opening balance equity (used only at go-live) | equity |
| 4000 | **Revenue** | group |
| 4100 | Sales | revenue |
| 4110 | Sales returns (contra) | revenue |
| 4120 | Sales discounts (contra) | revenue |
| 4200 | Other income; 4210 rounding off | revenue |
| 5000 | **Cost of sales** | group |
| 5100 | Cost of goods sold | expense · cogs |
| 5200 | Inventory shrinkage, damage and loss | expense |
| 6000 | **Operating expenses** | group |
| 6100–6900 | Rent, salaries, electricity, internet and phone, transport, bank charges, card and wallet fees, marketing, repairs, depreciation, cash over/short | expense |

### Posting rules

Every action produces one balanced journal entry. Amounts are from the example sale in
[08-tax-invoice.md](08-tax-invoice.md): taxable Rs 4,800, VAT Rs 624, paid Rs 3,000
cash and Rs 2,424 by eSewa, at a cost of Rs 2,900.

| Document | Debit | Credit |
|---|---|---|
| Sale (cash and wallet) | Cash in hand A 3,000; eSewa wallet 2,424; COGS 2,900 | Sales 4,800; VAT payable 624; Inventory 2,900 |
| Sale on credit | Accounts receivable (party = customer); COGS | Sales; VAT payable; Inventory |
| Round-off | Rounding off (if negative) | Rounding off (if positive) |
| Credit note (sales return) | Sales returns (taxable); VAT payable; Inventory (at original unit cost) | Cash / original method / AR / store credit; COGS |
| Customer receipt | Cash or bank | AR (party = customer) |
| Goods receipt + supplier bill | Inventory (taxable value); VAT receivable | Accounts payable (party = supplier) |
| Purchase return (debit note) | Accounts payable | Inventory; VAT receivable |
| Supplier payment | Accounts payable | Bank or cash (with TDS payable if deducted) |
| Expense with VAT bill | Expense account; VAT receivable | Cash, bank, petty cash or AP |
| Transfer dispatched (A → B) | Goods in transit (outlet B) | Inventory (outlet A) |
| Transfer received | Inventory (outlet B) | Goods in transit (outlet B); variance to shrinkage |
| Stock adjustment (loss) | Inventory shrinkage | Inventory |
| Shift close over/short | Cash over/short or cash in hand | The other |
| Card and QR settlement | Bank (net); card and wallet fees | Card and QR clearing |
| Monthly VAT settlement | VAT payable | VAT receivable; bank (net payment) |
| Fiscal year close | Each revenue account | Each expense account; retained earnings (net) |

### Accounting features

| Feature | Design |
|---|---|
| Journal entries | Manual journal with any number of lines, outlet dimension and party per line, narration and attachment. Balanced, or it does not save. Posted entries are never edited; "Reverse" creates the mirror entry. |
| General ledger | Any account, any date range, opening balance, running balance, drill-down to the source document |
| Trial balance | As at a date or for a period; by outlet or consolidated; group or leaf level |
| Income statement / profit and loss | Revenue − cost of sales = gross profit; − operating expenses = net profit. Columns per outlet; comparison with the previous period. |
| Balance sheet | Assets = liabilities + equity as at a date, with current-year profit shown under equity until the year is closed |
| Cash flow statement | Indirect method from balance sheet movements, plus a direct view from cash, bank and wallet accounts |
| Day book | All vouchers of a date range in posting order |
| Cash book, bank book | Ledger of each cash or bank account with running balance and reconciliation status |
| Petty cash | Imprest: a fixed float, expense vouchers against it, and a replenishment voucher that tops it back up |
| Expense tracking | Expense vouchers with category account, outlet, supplier and VAT bill details (for input VAT), attachment, and optional TDS |
| Bank reconciliation | Import a CSV statement, auto-match on amount, date (±3 days) and reference, match the rest by hand, and close the reconciliation with matching closing balances |
| Opening balances | One "opening" journal per outlet at go-live, against opening balance equity, plus opening stock per outlet and opening receivables and payables per party |
| Period lock | Each BS month is locked after its VAT return is filed. Locked periods reject postings. Only the owner can unlock, with a reason. |
| Fiscal year closing | Checklist (all periods locked, stock count posted, no unsynced terminals, VAT returns filed) → closing entry to retained earnings → year marked closed → new year's numbering starts. |

## 3.7 Customers

| Feature | Design |
|---|---|
| Customer database | Code, name, phone (main search key), email, address, PAN (required for B2B tax invoices), type (retail or wholesale), birthday and anniversary for offers, marketing consent |
| Loyalty points | Earn 1 point per Rs 100 of net sales (configurable); redeem at Rs 1 per point, as a discount before VAT; points expire after 12 months. Tiers (Silver, Gold) by 12-month spend can raise the earn rate. Every earn, redemption, expiry and adjustment is a `loyalty_entries` row. |
| Purchase history | All invoices and returns, favourite sizes and categories, last visit |
| Credit customers | Credit limit and credit days. The POS blocks a credit sale over the limit unless a manager approves. |
| Receivables | Receipts allocated to specific invoices (oldest first by default), customer statement (PDF or WhatsApp-ready image), aging report, reminders list |

## 3.8 Suppliers and purchasing

| Feature | Design |
|---|---|
| Supplier database | Name, PAN (required to claim input VAT), address, contacts, bank details, payment terms, default TDS |
| Purchase orders | Size × colour matrix entry; approval by owner above a threshold; print or share as PDF; status: draft, approved, partly received, received, closed |
| Goods receipt (GRN) | Received at a specific outlet against a PO or directly; scan or matrix entry; creates batches; posts stock at the supplier bill cost (or PO price until the bill arrives); prints barcode labels |
| Supplier invoice management | Supplier's bill number, date and PAN; matched to GRN lines with quantity and price variance warnings; VAT; due date; goods, capital or import type (imports carry the customs declaration number) |
| Purchase returns | Debit note against a supplier bill; stock out; reduces payable and input VAT |
| Outstanding payables | Supplier statement, aging, due-this-week list; payments allocated to bills |

## 3.9 Reports

Every report can be filtered by date range (AD or BS), outlet, and any relevant
dimension, and exported to PDF and Excel. Exports over 5,000 rows run as a queued job
and notify the user when ready.

| Report | Content |
|---|---|
| Daily sales | Bills, returns, net, by tender, by cashier; matches the Z reports |
| Monthly sales | By day of the BS month, with comparison to the previous month and year |
| Outlet-wise | Side by side per outlet: sales, margin, bills, average bill, returns % |
| Item-wise | By style or variant, category, brand, size or colour: quantity, net sales, cost, margin |
| VAT report | Sales register, purchase register, monthly VAT summary ([08-tax-invoice.md](08-tax-invoice.md)) |
| Purchase report | By supplier, category or month; open POs; GRNs not yet billed |
| Profit analysis | Gross margin by category, brand, style, outlet and cashier; discount impact |
| Stock valuation | Quantity × WAC per outlet, category and brand; ties to the Inventory GL balance |
| Stock movement and aging | Opening, in, out and closing per variant; aging buckets |
| Customer ledger | Statement with opening balance, invoices, returns, receipts, closing |
| Supplier ledger | Statement with bills, returns, payments |
| Control reports | Discounts over limit, voids and held bills abandoned, reprints, refunds, negative stock, price changes, cash over/short, invoice gaps |

## 3.10 Users and security

Five business roles (Owner, Accountant, Manager, Cashier, Storekeeper) plus the
existing read-only Auditor. Local accounts, hashed passwords, POS PIN sign-in,
audit trail, sessions, backups and encryption. Full design in
[07-security.md](07-security.md).

## 3.11 Backup

Manual backup button, automatic daily encrypted backup, export database, restore
with confirmation, local and external drive targets, and the copy to the other
outlet. Full design in [10-deployment.md](10-deployment.md#109-backups).

## 3.12 Additional features

| Feature | Design |
|---|---|
| Barcode printing | Labels from the product page, the GRN screen, or a bulk "print labels" screen |
| Thermal printer support | ESC/POS over the network; 80 mm (48 characters) and 58 mm (32 characters) templates; cash drawer kick |
| Receipt printing | First print and logged reprints; email or WhatsApp a PDF copy when the internet is available |
| Fiscal year closing | Section 3.6 |
| Opening balance entry | Section 3.6; also an Excel import for opening stock per outlet |
| Notification system | Bell menu plus optional email; per-user subscription per notification type |
| Export to PDF and Excel | Every report and list screen |

## 3.13 Platform services

| Service | Purpose |
|---|---|
| Settings | Business profile, PAN, outlets, terminals, printers, payment methods, discount limits, loyalty rules, receipt text, number formats, language and digits |
| Fiscal calendar | BS calendar, fiscal years, periods, conversion helpers (extends the existing `NepaliDate`) |
| Sequences | Gap-free numbering for all documents |
| Sync | Outbox, inbox, peers, status page |
| Health | `/up` (exists) plus a status page: database, queue lag, disk space, last backup, sync lag, printer reachability |
