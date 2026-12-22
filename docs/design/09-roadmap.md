# 9. Development Roadmap

## 9.1 Assumptions

- Two full-stack developers (Laravel and Vue), the owner available weekly for
  decisions, and the business's accountant for about a day a week from phase 4.
- Work starts on 2026-12-14. A solo-developer path is in section 9.5.
- Target: both outlets live on **2084 Shrawan 1 (2027-07-17)**, the first day of FY
  2084/85, so the new books start with clean opening balances and fresh invoice series.
- The festive peak (Dashain and Tihar, around October 2027) comes three months after
  go-live, by which time the system will have settled in.

## 9.2 Timeline

```mermaid
gantt
    title Delivery plan, two developers
    dateFormat YYYY-MM-DD
    axisFormat %b %Y
    section Both developers
    P0 Foundation and compliance fixes        :p0, 2026-12-14, 21d
    P1 Catalogue and inventory                :p1, after p0, 28d
    section Developer 1
    P2 Purchasing and payables                :p2, after p1, 21d
    P4 Accounting, VAT and reports            :p4, after p2, 28d
    section Developer 2
    P3 POS and tax invoice (online)           :p3, after p1, 35d
    P5 Offline terminals and outlet sync      :p5, after p3, 28d
    section Both developers
    P6 Hardening, migration, training         :p6, after p4 p5, 21d
    Contingency                               :buf, after p6, 21d
    section Rollout
    Pilot at Outlet A (parallel run)          :pa, after buf, 21d
    Outlet B installed and piloted            :pb, after pa, 14d
    Shadow run at both outlets to FY end      :sh, after pb, 26d
    Go-live FY 2084/85                        :milestone, gl, 2027-07-17, 0d
```

| Phase | Dates (approx.) | Weeks |
|---|---|---|
| P0 Foundation | 14 Dec – 3 Jan | 3 |
| P1 Catalogue and inventory | 4 Jan – 31 Jan | 4 |
| P2 Purchasing (dev 1) and P3 POS (dev 2) | 1 Feb – 7 Mar | 3 and 5 |
| P4 Accounting (dev 1) and P5 Offline and sync (dev 2) | 22 Feb – 4 Apr | 4 and 4 |
| P6 Hardening | 5 Apr – 25 Apr | 3 |
| Contingency | 26 Apr – 16 May | 3 |
| Pilot A, then B | 17 May – 20 Jun | 5 |
| Shadow run until FY end | 21 Jun – 16 Jul | 4 |
| **Go-live** | **17 Jul 2027** | |

## 9.3 Phases

### P0: Foundation and compliance fixes (3 weeks)

- Switch to PostgreSQL 16 for dev, CI and production; keep SQLite for fast unit tests.
- Add the PostgreSQL branch of the audit log trigger; start the hash chain.
- UUIDv7 keys, `origin_node_id`, `outlet_id` conventions; `brick/math` for money.
- Domain layer skeleton (`app/Domain/*`) and the action pattern; move
  `InvoiceController::store()` logic into an action as the template for the rest.
- Platform tables: outlets, nodes, terminals, settings, fiscal years, periods,
  `bs_calendar` (seeded from the existing converter), `document_sequences` with
  `SequenceAllocator`.
- Chart of accounts seed, `journal_entries`, `journal_lines`, `PostingService`, the
  balanced-journal constraint trigger, the period-lock trigger.
- New permission set and the five roles; `user_outlets` and `OutletScope`.
- CI: Pest on PostgreSQL, Pint, `composer audit`.
- **Exit:** opening balances posted through `PostingService` produce a balanced trial
  balance; the database rejects an unbalanced journal and a posting into a locked
  period; 10 parallel allocations give 10 consecutive numbers.

### P1: Catalogue and inventory (4 weeks)

- Categories, brands, size groups, colours; products with the size × colour matrix;
  SKU and EAN-13 generation; extra supplier barcodes.
- `StockLedger` with weighted average cost; stock balances; nightly recompute check.
- Opening stock import from Excel per outlet.
- Adjustments (with approval), damage and loss, stock counts, transfers with
  in-transit, reorder levels and low-stock notifications.
- Barcode label printing (TSPL/ZPL) and the print service.
- **Exit:** stock valuation report equals the Inventory account balance for every
  outlet after a scripted month of movements.

### P2: Purchasing and payables (3 weeks, developer 1)

- Suppliers (extend existing), purchase orders with matrix entry and approval,
  goods receipts creating batches and labels, supplier bills with VAT matched to
  GRNs, purchase returns (debit notes), supplier payments with allocation and TDS.
- Purchase register, payables aging, supplier statements.
- **Exit:** a PO → GRN → bill → payment cycle posts the expected journals; the
  purchase register matches the bills.

### P3: POS and tax invoice, online (5 weeks, developer 2)

- POS PWA shell (Vue 3, Pinia, Dexie), device pairing, PIN sign-in, shifts.
- Catalogue cache and delta sync; barcode and camera scanning.
- Cart, line and bill discounts with role limits and PIN approval; promotions.
- Tenders (cash, bank, QR, eSewa, Khalti, card, credit, store credit, points).
- `VatCalculator` in PHP and TypeScript with shared fixtures; `IssueSalesInvoice`
  posting journals, stock and loyalty; immutable invoice triggers.
- A4 and thermal templates, print log, reprint marking; cash drawer.
- Hold and resume; returns, refunds and exchanges with credit notes.
- Customers: quick-add, loyalty, credit limit check.
- **Exit:** a simulated 300-bill day at one terminal: every bill balanced, Z report
  matches cash and tenders, invoice checklist in [08-tax-invoice.md](08-tax-invoice.md)
  passes.

### P4: Accounting, VAT and reports (4 weeks, developer 1)

- Manual journals and reversal, expenses, petty cash, bank book, CSV statement import
  and reconciliation, opening balances.
- Trial balance, profit and loss, balance sheet, cash flow, day book, cash book,
  ledgers.
- Sales register, monthly VAT summary, the IRD bill view; period lock; fiscal-year
  close.
- Dashboard tiles from summary tables; PDF and Excel exports (queued when large).
- **Exit:** the accountant closes a test month end to end, and the VAT summary matches
  a hand calculation from the registers.

### P5: Offline terminals and outlet sync (4 weeks, developer 2)

- Terminal offline mode: persistent storage, per-terminal series, ordered idempotent
  outbox, gap detection, re-pairing.
- Node sync: outbox, inbox, HLC, ownership policy, push and pull, schema check,
  bootstrap snapshot, sync status page and lag alerts.
- Consolidated reports across nodes.
- **Exit:** a two-node test harness with random partitions and restarts converges
  every time (table checksums equal on both nodes); a terminal offline for two hours
  with 50 bills catches up with no gaps.

### P6: Hardening, migration and training (3 weeks)

- 2FA, session settings, security headers, device revocation, break-glass command.
- Backup and restore automation, offline drive rotation, peer pull, weekly restore
  test; first restore drill.
- Dark mode and Nepali translation pass; keyboard shortcuts; empty states.
- Load test on the target hardware (section 9.6).
- Legacy importer ([02-database.md](02-database.md#27-migrating-from-the-current-schema));
  training material in Nepali; one-page cheat sheets for cashier and storekeeper.
- **Exit:** the go-live checklist in [10-deployment.md](10-deployment.md) is complete
  in a staging install.

### Rollout

| Step | What happens |
|---|---|
| Pilot at Outlet A (3 weeks) | Real sales on the new system with the current method running alongside. Daily comparison of totals; issues fixed daily. |
| Outlet B (2 weeks) | Install node B, bootstrap from HQ, pair terminals, pilot the same way |
| Shadow run to FY end (4 weeks) | Both outlets on the new system for operations; final checks of stock and balances |
| Cut-over (2084 Shrawan 1) | Year-end stock count at both outlets, opening balances agreed and signed by the accountant, fresh series, go live |

## 9.4 Start now in this repository

> **Status (2026-12-05):** items 1–5 are done on branch `feat/phase-0-foundation`,
> tested on SQLite, MariaDB 10.4 and PostgreSQL. `bs_calendar` was deferred: the
> converter already supplies every BS date the code needs, so the table would have
> no reader yet. It arrives with the BS-month reports in P4. After upgrading an
> existing database, run `php artisan accounting:post-history` once.

The first two weeks of P0 can begin immediately on the current code base:

1. Add PostgreSQL to `.env.example` and CI; add the `pgsql` branch to
   `2026_09_28_000004_add_append_only_trigger_to_audit_logs.php`.
2. Use `brick/math`; write `VatCalculator` with the two worked examples from
   [08-tax-invoice.md](08-tax-invoice.md) as the first tests; remove the `service` tax
   type.
3. Create `fiscal_years`, `bs_calendar` and `document_sequences`; replace
   `Invoice::generateInvoiceNumber()` with `SequenceAllocator`.
4. Make issued invoices immutable: remove the update and destroy routes for invoices
   and add a credit-note action in their place.
5. Add `accounts`, `journal_entries` and `journal_lines` with the balancing trigger,
   and post invoices, payments and expenses through `PostingService` instead of
   writing `transactions` rows.

## 9.5 Solo developer path

With one developer, the same scope takes about 10 to 11 months. To still go live on
2084 Shrawan 1, deliver in two stages:

| Stage | Scope | When |
|---|---|---|
| Stage 1 | Phases P0–P4 and P6, plus the terminal half of P5 (offline queue and per-terminal series). One server at Outlet A; Outlet B's terminals connect to it over the WireGuard tunnel. If the tunnel drops, B's terminals keep billing offline and catch up later. | Go-live 2084 Shrawan 1 |
| Stage 2 | The node half of P5: install a server at Outlet B, bootstrap it, and switch B's terminals to it | After Tihar 2084 |

Stage 1 gives up B's back office and B's stock lookups during an internet outage, but
never B's ability to sell.

## 9.6 Testing strategy

| Level | What | Tooling |
|---|---|---|
| Unit | `VatCalculator`, `AmountInWords`, `FiscalCalendar`, `SequenceAllocator`, WAC maths, discount allocation | Pest; shared JSON fixtures also run against the TypeScript port with Vitest |
| Invariants | After every feature test: all journals balanced; Inventory account = stock valuation; receivables account = Σ customer balances; payables account = Σ supplier balances | Pest global `afterEach` hook |
| Feature | Every action and every route × role permission (extending the existing `RoleAccessTest`) | Pest on PostgreSQL |
| Property-based | Random carts (quantities, discounts, exempt mix) always satisfy `rate × qty = amount`, `VAT = 13 % × taxable`, round-off under 0.50 | Pest with generated datasets |
| Sync | Two databases, random interleavings, partitions and restarts; must converge | Custom harness in Pest |
| End to end | POS flows including offline (network cut in the browser), printing to a virtual printer | Playwright |
| Load | 10 terminals each issuing a bill every 10 s for an hour on the target server: p95 issue time under 300 ms, scan-to-line under 100 ms | k6 against the API |
| User acceptance | Accountant closes a month; cashiers run a mock busy Saturday | Scripts in Nepali |

## 9.7 Risks

| Risk | Likelihood | Impact | Response |
|---|---|---|---|
| IRD rules differ from the assumptions (series, invoice layout, software registration) | Medium | High | Verify in week 1 of P0; tax rules are isolated in `Domain/Tax` and templates |
| Offline sync is harder than planned | Medium | High | Ownership model removes most conflicts; sync tests written first; the solo path's Stage 1 is a fallback |
| Scope creep from new ideas during the build | High | Medium | Everything not in this document goes on a "later" list reviewed after go-live |
| Printers or scanners do not work with tablets | Medium | Medium | Buy one of each candidate model in P0 and test early |
| Power cuts corrupt data | Medium | High | UPS with automatic clean shutdown; PostgreSQL is crash-safe; daily backups |
| Staff resist the change | Medium | Medium | Nepali UI, cheat sheets, pilot with the most willing cashier first |
| Opening balances are wrong | Medium | High | Accountant signs off a reconciliation of every opening figure before cut-over |
| Single developer bus factor | High (solo) | High | This design set, tests, CI and a runbook for every operation |

## 9.8 Definition of done (every feature)

- Works in English and Nepali, light and dark, desktop and tablet.
- Permission-checked and outlet-scoped; audited.
- Posts balanced journals and correct stock movements, proven by tests.
- Has a report or screen where its effect can be seen.
- Documented in the user guide if staff will use it.
