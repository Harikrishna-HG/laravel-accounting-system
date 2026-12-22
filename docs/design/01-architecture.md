# 1. System Architecture

## 1.1 Constraints that shape the design

| Constraint | Consequence |
|---|---|
| Two outlets at different addresses | They cannot share one LAN. Either one outlet depends on the internet to reach the other's server, or each outlet has its own server. |
| Must work without internet | Each outlet needs its own server. A single central server would stop Outlet B whenever its internet link drops. |
| Data must stay on the business premises | No cloud database or cloud backup. Data at rest lives only on the two outlet servers and the owner's backup drives. |
| Windows PCs, laptops and Android tablets | The client must be a browser app. A PWA covers all of them with one code base. |
| Multi-user, role-based | Server-side authorization; the POS works with short-lived user sessions on paired devices. |
| Nepal VAT rules | Immutable invoices, gap-free numbering per fiscal year, print logs, registers. |

### Options considered

| Option | Verdict |
|---|---|
| A. One central server at Outlet A; Outlet B's terminals connect over a VPN | Rejected. Outlet B cannot sell during an internet outage. |
| B. Cloud-hosted SaaS | Rejected. It breaks the on-premises data requirement and needs the internet to sell. |
| **C. One server per outlet, each with a full database, syncing asynchronously** | **Chosen.** Each outlet is self-sufficient; consolidated data appears at both outlets when the link is up. |

## 1.2 Deployment topology

```mermaid
flowchart LR
    subgraph A["Outlet A — HQ node"]
        direction TB
        AS["Server PC A<br/>Nginx · Laravel · PostgreSQL<br/>full dataset, owns master data"]
        AT1["POS tablet A1"]
        AT2["POS desktop A2"]
        ABO["Back-office laptop<br/>owner, accountant"]
        AP["Receipt + label printers<br/>(network)"]
        AD["USB backup drive"]
        AT1 & AT2 & ABO -->|"HTTPS over LAN"| AS
        AS -->|"ESC/POS, TCP 9100"| AP
        AS --> AD
    end
    subgraph B["Outlet B node"]
        direction TB
        BS["Server PC B<br/>Nginx · Laravel · PostgreSQL<br/>full dataset, owns its own sales and stock"]
        BT1["POS tablet B1"]
        BT2["POS laptop B2"]
        BP["Receipt + label printers<br/>(network)"]
        BD["USB backup drive"]
        BT1 & BT2 -->|"HTTPS over LAN"| BS
        BS -->|"ESC/POS, TCP 9100"| BP
        BS --> BD
    end
    AS <-->|"WireGuard tunnel over the internet<br/>sync every 30 s + nightly offsite backup copy"| BS
```

- Each outlet server is called a **node**. Outlet A's node is the **HQ node**: it owns
  master data such as products, prices, the chart of accounts and users.
- Both nodes end up holding the full dataset, so the owner can see consolidated
  reports from either outlet. Each node may only *write* the rows it owns
  (section 1.6).
- Each node backs up to its own external drive and pulls an encrypted copy of the
  other node's backup. That gives an offsite copy without any cloud service.

## 1.3 Logical architecture

```mermaid
flowchart TB
    subgraph Clients
        BO["Back office<br/>Blade + Alpine.js"]
        POS["POS PWA<br/>Vue 3 + Pinia + IndexedDB"]
    end
    subgraph Node["Outlet server (one per outlet)"]
        NGINX["Nginx<br/>TLS from the local CA"]
        subgraph App["Laravel 12 application"]
            WEB["Web controllers<br/>(server-rendered pages)"]
            API["API v1 controllers<br/>(JSON)"]
            ACT["Application actions<br/>IssueInvoice · ReceiveGoods · DispatchTransfer · PostJournal …"]
            DOM["Domain services<br/>PostingService · StockLedger · VatCalculator · SequenceAllocator"]
            OUT["Outbox writer"]
        end
        QW["Queue worker<br/>exports, notifications, prints"]
        SCH["Scheduler<br/>backups, summaries, alerts"]
        SYNC["Sync worker"]
        PRN["Print service"]
        PG[("PostgreSQL 16")]
    end
    BO --> NGINX
    POS --> NGINX
    NGINX --> WEB & API
    WEB --> ACT
    API --> ACT
    ACT --> DOM --> PG
    ACT --> OUT --> PG
    QW & SCH --> PG
    SYNC <--> PG
    SYNC <-->|"/api/v1/sync over WireGuard"| PEER["Other outlet's node"]
    PRN --> PRINTERS["Network printers"]
```

### Layer rules

1. **Controllers** validate input and call exactly one action. They hold no business
   logic. Today's `InvoiceController::store()` mixes validation, totals, client balance
   updates and ledger writes; that logic moves into actions.
2. **Actions** own the database transaction. One action is one business event:
   `IssueSalesInvoice`, `IssueCreditNote`, `ReceiveGoods`, `DispatchTransfer`,
   `ReceiveTransfer`, `PostManualJournal`, `CloseFiscalYear`. Inside a single
   transaction, an action writes the document, its journal entry, its stock movements
   and its outbox event.
3. **Domain services** hold the rules and are pure where possible: `VatCalculator`,
   `PostingService` (turns a document into journal lines), `StockLedger` (writes
   movements and updates balances and average cost), `SequenceAllocator`,
   `FiscalCalendar` (AD to BS, fiscal year and period lookup).
4. **Models** are Eloquent models with no posting side effects in observers. Posting
   is explicit so that it is easy to audit and test. The existing `Auditable` trait
   stays.
5. **Both front ends go through the same actions.** A sale entered in the back office
   and a sale from the POS run the same `IssueSalesInvoice` code.

### Code layout

```
app/
  Domain/
    Accounting/   Account, JournalEntry, JournalLine, FiscalYear, Period,
                  PostingService, Posting/Rules/*, PeriodLock, FiscalYearCloser
    Inventory/    Category, Brand, Size, Color, Product, ProductVariant, Batch,
                  StockMovement, StockBalance, StockTransfer, StockCount, StockLedger
    Sales/        SalesInvoice, CreditNote, Tender, PosSession, HeldBill,
                  Actions/IssueSalesInvoice, Actions/IssueCreditNote, Actions/Exchange
    Purchasing/   PurchaseOrder, GoodsReceipt, SupplierBill, PurchaseReturn, SupplierPayment
    Parties/      Customer, Supplier, LoyaltyEntry, CustomerReceipt, Allocation
    Tax/          VatCalculator, InvoiceSeries, SalesRegister, PurchaseRegister,
                  VatReturn, IrdView, CbmsClient (off by default)
    Platform/     Outlet, Node, Terminal, Printer, Setting, DocumentSequence,
                  FiscalCalendar, Backup, Notifications
    Sync/         OutboxWriter, SyncClient, EventApplier, OwnershipPolicy, Hlc
  Http/
    Controllers/Web/      back-office pages (today's Accounting/* controllers move here)
    Controllers/Api/V1/   JSON API for the POS, devices and node sync
    Resources/            API resources
    Middleware/           CheckPermission, CheckRole, SetLocale (exist), OutletScope, DeviceAuth
resources/
  views/                  Blade back office
  pos/                    Vue PWA: src/, db.ts (Dexie), sw.ts (service worker)
database/
  migrations/  seeders/   (chart of accounts, roles, BS calendar, size groups)
```

## 1.4 Technology stack

| Layer | Choice | Notes |
|---|---|---|
| Server OS | Ubuntu Server 24.04 LTS | A Windows 11 Pro alternative is in [10-deployment.md](10-deployment.md) |
| Runtime | PHP 8.3 or newer, Laravel 12 | The repo already targets Laravel 12 and PHP ^8.2 |
| Database | PostgreSQL 16 | SQLite stays for fast unit tests only |
| Web server | Nginx with TLS from a local certificate authority (step-ca or mkcert) | HTTPS is required for PWA service workers and secure cookies |
| Packaging | Docker Engine + Compose v2 | Optional but makes updates and restores repeatable |
| Back-office UI | Blade + Alpine.js 3 + the existing CSS, with theme variables for dark mode; Chart.js for dashboard charts | |
| POS | Vue 3, Pinia, Dexie 4 (IndexedDB), `vite-plugin-pwa` (Workbox), `@zxing/browser` for camera scanning | Built by the existing Vite setup into `public/pos` |
| API auth | Laravel Sanctum | Session cookies for the back office; device tokens for terminals; node tokens for sync |
| PDF | `barryvdh/laravel-dompdf` (already installed) with the bundled Mukta font | |
| Excel export | `openspout/openspout` | Streams large files without loading them into memory |
| Thermal printing | `mike42/escpos-php` | ESC/POS text and raster modes, cash drawer kick |
| Barcodes | `picqer/php-barcode-generator` for labels, JsBarcode on screen | |
| Money | `brick/math` (`BigDecimal`) | Exact decimal arithmetic |
| BS dates | `nutandc/nepali-date-converter` (installed) plus a `bs_calendar` table | The table drives fiscal periods and reports without per-row conversion |
| Queue | Database driver (already configured) | Redis only if the load ever requires it |
| VPN | WireGuard | Runs on the server or on the router |
| Backup | `pg_dump` + `age` encryption + `rsync` | |
| Tests | Pest (already installed) | |

## 1.5 Offline-first: what fails and what keeps working

| Failure | Who is affected | Still works | Paused or degraded |
|---|---|---|---|
| Internet down | Both outlets | Everything inside each outlet: POS, purchases, stock, back office, that outlet's reports | Inter-outlet sync queues up. Consolidated figures show a "last synced at" time. eSewa, Khalti and QR payments are recorded with their reference code and verified later. Transfers can be dispatched; the receiving outlet sees them after sync. |
| Outlet server down, or LAN/Wi-Fi down | That outlet's terminals | POS keeps scanning, pricing, billing with its own series, holding bills and taking cash, card and wallet tenders with references. It prints through the device's own printer path (section 1.8). | Back office; credit sales above the cached credit limit; returns of bills issued on another terminal; stock levels at other outlets. |
| One terminal dies | That counter | Other terminals | Bills not yet synced from that device are at risk. Each bill normally syncs within seconds, and gap detection flags any missing number. |
| Both outlet servers lost | Business | Restore from the encrypted external-drive backup to a spare PC ([10-deployment.md](10-deployment.md), runbooks) | |

### Terminal offline mode (POS PWA)

Data the PWA keeps in IndexedDB:

| Store | Contents | Refresh |
|---|---|---|
| `catalog` | Active variants with name, barcode(s), MRP, VAT class, category, brand, size, colour | Delta pull every 5 minutes and on app start |
| `promotions` | Active discount rules for the outlet | With the catalogue |
| `customers` | Customers seen at this outlet in the last 12 months: code, name, phone, PAN, credit limit, points balance | Delta pull |
| `settings` | Business profile, outlet, fiscal years and periods, payment methods, receipt template, discount limits per role | On change |
| `series` | This terminal's invoice and credit-note series: last issued number per fiscal year | Written locally on every issue |
| `outbox` | Issued invoices, credit notes, cash movements and session events not yet acknowledged by the server | Flushed in order, one at a time |
| `held` | Held (parked) bills | Local only; never synced |

Rules:

- The terminal asks the browser for persistent storage (`navigator.storage.persist()`)
  so IndexedDB is not evicted. A terminal that cannot get persistent storage refuses
  to enter offline billing mode.
- **Per-terminal series.** Each terminal owns a series such as `A1` and numbers
  invoices `A1-000001`, `A1-000002`, … per fiscal year. Only that terminal writes that
  series, so it can number bills without asking the server. The server accepts
  number *n+1* only after *n*; anything else is recorded as a gap and raised as an
  alert.
- **Ordered, idempotent upload.** The outbox sends one document at a time, in number
  order, with its client-generated UUID as `Idempotency-Key`. A retry after a timeout
  returns the original response instead of creating a duplicate.
- **Online issue is server-confirmed.** When the server is reachable, the terminal
  prints only after the server has accepted the invoice and re-computed the same
  totals. Offline, the terminal prints first; the server later accepts the printed
  totals as the legal record and flags any recomputation difference for review.
- **Device clock.** Offline invoices carry the device time. The terminal refuses to
  issue a bill timed earlier than its last issued bill, and the server flags any bill
  whose device time differs from its arrival time by more than the time it spent
  offline.
- **Fiscal year rollover.** The terminal has the fiscal year table cached, so on
  Shrawan 1 it starts the new year's series at 1 even while offline.
- **Re-pairing a wiped device.** The server's last accepted number for the series is
  restored to the device when it is paired again. Numbers issued but lost with the
  device show up as a gap, which a manager closes with a reason.

## 1.6 Multi-outlet synchronisation

### Ownership: who may write what

| Data | Only writer | Replicated to |
|---|---|---|
| Company profile, chart of accounts, tax rates, fiscal years, periods, period locks, users, roles, permissions | HQ | All nodes |
| Categories, brands, size groups, colours, products, variants, barcodes, prices, promotions | HQ | All nodes |
| Sales invoices, credit notes, tenders, POS sessions, cash movements | Node of the outlet where they were issued | All nodes |
| Stock movements and stock balances of outlet X | Outlet X's node | All nodes (read-only elsewhere) |
| Stock transfer | Header, lines and dispatch: source outlet. Receipt and variances: destination outlet | Both |
| Purchase orders and supplier bills | HQ (accountant) | All nodes |
| Goods receipts (GRN) and purchase returns | Node of the receiving outlet | All nodes |
| Customers | Created on any node. Edits are last-writer-wins per row by hybrid logical clock (HLC) | All nodes |
| Loyalty entries, customer receipts, store-credit entries | Node where they happened | All nodes |
| Journal entries | Node where the source document was posted; manual journals at HQ | All nodes |
| Audit logs | Node where the action happened | HQ |

Customer balances and loyalty points are sums of append-only entries. When both
outlets serve the same customer during an outage, the entries simply union on sync
and the sums come out right. Only customer *profile* edits (name, phone, address) can
conflict, and those resolve last-writer-wins with the losing version kept in
`sync_conflicts` for review.

**Credit limits during an outage.** Outlet B cannot see Outlet A's newest credit sales
while the link is down. Each outlet therefore checks credit against
`credit limit − balance as last synced − its own unsynced credit sales`, and the POS
warns when the last sync is older than one hour.

**New styles during an outage.** Products are created only at HQ. If Outlet B receives
a style that does not exist yet while the link is down, the storekeeper saves the
goods receipt as a draft with placeholder lines and posts it once HQ has created the
product and it has synced. Stock already in the catalogue is received normally.

### Mechanism

- **IDs.** All business rows use UUIDv7 primary keys generated by the writer, whether
  that is a server or an offline terminal. Rows never need renumbering on sync.
- **Outbox.** In the same database transaction as the business write, the action
  appends an event to `sync_outbox`: event ID, entity type and ID, operation,
  HLC timestamp, origin node and the full row with its child rows (an invoice travels
  with its lines and tenders).
- **Push and pull.** Every 30 seconds while the peer is reachable, the sync worker
  pushes outbox events after the peer's acknowledged cursor, then pulls the peer's
  events after its own cursor. Batches hold up to 500 events.
- **Inbox.** The receiver deduplicates by event ID in `sync_inbox`, checks the
  ownership rule (an event for a row the sender does not own is rejected and
  alerted), and applies events in sequence order inside one transaction per batch.
- **Applying is not re-posting.** A replicated invoice arrives with its journal entry
  and stock movements already attached; the receiver stores them as they are and
  does not post them again. Only the owner node ever runs posting logic for a
  document.
- **Schema check.** Every batch carries the sender's latest migration name. Nodes on
  different schema versions pause sync and raise an alert, so both nodes are always
  upgraded together ([10-deployment.md](10-deployment.md), updates).
- **Bootstrap.** A new node starts from a snapshot of HQ (a filtered `pg_dump` of the
  shared tables), then pulls from the snapshot's cursor.
- **Monitoring.** The dashboard shows sync lag per peer. A lag over 1 hour raises a
  notification, and over 24 hours it emails the owner if mail is configured.

```mermaid
sequenceDiagram
    participant T as POS terminal B2
    participant B as Outlet B node
    participant A as HQ node (Outlet A)
    T->>B: POST /api/v1/pos/sales (uuid, number B2-000412)
    B->>B: one transaction: invoice + journal + stock movements + outbox event
    B-->>T: 201 Created (200 with the same body on a retry)
    loop every 30 s while the tunnel is up
        B->>A: POST /api/v1/sync/push (events after A's ack cursor)
        A->>A: dedupe in inbox, check ownership, apply in order
        A-->>B: acked up to event n
        B->>A: GET /api/v1/sync/pull?cursor=m
        A-->>B: A's events (prices, products, transfers dispatched to B, …)
        B->>B: apply in order, advance cursor
    end
```

## 1.7 Cross-cutting concerns

| Concern | Approach |
|---|---|
| Time | Timestamps stored as UTC `timestamptz`, displayed in Asia/Kathmandu (UTC+05:45). Business dates (`invoice_date`) are local dates. |
| BS calendar | `bs_calendar` table (BS year, month, AD start, AD end) seeded from the converter. Every document stores `period_bs` (for example `2083-08`) so VAT and monthly reports group by Nepali month with a plain index. |
| Fiscal year | `fiscal_years` rows (name `2083/84`, AD and BS start and end, status). Numbering and period locks hang off them. |
| Money | `brick/math` `BigDecimal` in PHP with 2-decimal NPR, `NUMERIC(14,2)` in the database, money as strings in JSON. |
| Quantities | `NUMERIC(12,3)` so fabric can be sold by the metre; pieces display without decimals. |
| Languages | English and Nepali UI from the existing `resources/lang`. Product and account names have optional `name_ne`. A setting switches between Devanagari and Latin digits. |
| Numbering | `document_sequences` row per document type, series and fiscal year, allocated with `UPDATE … RETURNING` inside the posting transaction. Gap-free because a rollback releases the number. |
| Caching | Dashboard tiles read from summary tables updated at posting time and cached for 60 seconds. The repo already caches dashboard totals and permission slugs. |
| Notifications | Laravel database notifications: low stock, transfer arrived, sync lag, backup failed, VAT return due, credit limit exceeded, invoice gap. Shown in the bell menu. |
| Errors | Back office: flash messages in Nepali and English. API: RFC 9457 problem details with stable error codes. |

## 1.8 Printing

| Device | Receipt printing | Label printing |
|---|---|---|
| Any terminal, server reachable | Server sends ESC/POS bytes to the network receipt printer at that counter (TCP 9100). The drawer opens through the printer's RJ11 port. | Server sends TSPL or ZPL to the label printer |
| Windows terminal, server down | Chrome in kiosk mode (`--kiosk-printing`) prints the 80 mm HTML receipt silently to the locally installed printer driver | Not available offline |
| Android tablet, server down | The PWA hands the receipt to a print-service app (for example RawBT) by URL intent, or prints over Bluetooth. A thin Capacitor wrapper is an option if browser printing proves unreliable. | Not available offline |

Thermal printers' built-in code pages have no Devanagari. Receipts print in ESC/POS
text mode in English by default (fast and crisp). If Nepali text is wanted on the
receipt, the server renders it as a bitmap with the Mukta font and sends a raster
image instead.
