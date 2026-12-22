# 5. User Flow Diagrams

## 5.1 Sign-in and outlet context

```mermaid
flowchart TD
    A([Open app]) --> B{Device type}
    B -->|Back-office browser| C[Email + password]
    B -->|Paired POS terminal| D[Pick user tile, enter 6-digit PIN]
    C --> E{Valid?}
    D --> E
    E -->|No| F[Count failure, lock for 15 min after 5 failures, audit log]
    F --> B
    E -->|Yes| G{Role has 2FA on?}
    G -->|Yes| H[Enter TOTP code from authenticator app]
    G -->|No| I
    H --> I{How many outlets assigned?}
    I -->|One| J[Outlet set automatically]
    I -->|Several| K[Choose outlet or All outlets]
    J --> L{POS terminal?}
    K --> L
    L -->|Yes| M{Shift open on this terminal?}
    M -->|No| N[Open shift: count float]
    M -->|Yes| O[POS billing screen]
    N --> O
    L -->|No| P[Dashboard for the role]
```

## 5.2 POS sale

```mermaid
flowchart TD
    S([Billing screen]) --> A[Scan barcode or search]
    A --> B{Found in local catalogue?}
    B -->|No| C[Search by name or SKU, or ask manager to add item]
    C --> A
    B -->|Yes| D[Add line, same variant again increases qty]
    D --> E{More items?}
    E -->|Yes| A
    E -->|No| F[Optional: select or quick-add customer]
    F --> G[Optional: line or bill discount]
    G --> H{Discount within my limit?}
    H -->|No| I[Manager enters PIN to approve]
    I --> J
    H -->|Yes| J[Pay]
    J --> K[Add tenders: cash, eSewa, Khalti, QR, card, bank, credit, points]
    K --> L{Tenders cover the total?}
    L -->|No| K
    L -->|Yes| M{Credit tender over limit?}
    M -->|Yes| I2[Manager approval or change tender]
    I2 --> K
    M -->|No| N{Server reachable?}
    N -->|Yes| O[Server issues invoice: number, totals check, ledgers]
    N -->|No| P[Terminal issues invoice from its own series, queues it]
    O --> Q[Print receipt, open drawer, show change]
    P --> Q
    Q --> R([Ready for next customer])
```

## 5.3 Hold and resume

```mermaid
sequenceDiagram
    actor C as Cashier
    participant P as POS app
    participant DB as IndexedDB on terminal
    C->>P: Hold (F8), optional note "trying jeans in trial room"
    P->>DB: save cart, customer, discounts as held bill
    P-->>C: empty cart, serve next customer
    C->>P: Held bills (F7), pick the bill
    P->>DB: load held bill
    P->>P: re-price from the current catalogue, keep approved discounts
    P-->>C: cart restored
    Note over P,DB: Held bills never reserve stock and are cleared at shift close
```

## 5.4 Return, refund and exchange

```mermaid
flowchart TD
    A([Customer brings item back]) --> B[Scan bill QR or type bill number]
    B --> C{Bill found?}
    C -->|No, server unreachable| C2[Return must wait until the server is back]
    C -->|No bill at all| C3[Manager decides: no-receipt return at lowest recent price, needs approval]
    C -->|Yes| D[Pick lines and quantities to return]
    D --> E{Within return window and amount limit?}
    E -->|No| F[Manager PIN approval with reason]
    E -->|Yes| G{Exchange or refund?}
    F --> G
    G -->|Refund| H[Choose refund method: cash, original method, store credit]
    H --> I[Issue credit note against original bill]
    G -->|Exchange| J[Scan replacement items]
    J --> K[Credit note for returned items + new invoice for replacements]
    K --> L{Difference}
    L -->|Customer pays more| M[Tender the difference]
    L -->|Store owes| N[Refund or store credit the difference]
    L -->|Equal| O[Nothing to settle]
    I --> P[Stock back in, VAT reversed, print credit note]
    M --> P
    N --> P
    O --> P
```

## 5.5 Shift open and close (cash-up)

```mermaid
flowchart LR
    A[Open shift] --> B[Count float by denomination]
    B --> C[Sell all day]
    C --> D{Cash in or out?}
    D -->|Yes| E[Record pay-in or pay-out with reason, e.g. tea, courier]
    E --> C
    D -->|No| C
    C --> F[Close shift]
    F --> G[Blind count: cashier enters counted cash without seeing expected]
    G --> H[System shows expected, counted, over or short]
    H --> I{Difference above Rs 500?}
    I -->|Yes| J[Manager review and note]
    I -->|No| K
    J --> K[Post over/short, print Z report with audit hash]
    K --> L[Cash handed to manager or banked]
```

## 5.6 Purchase to pay

```mermaid
flowchart TD
    A[Low stock or new season] --> B[Create purchase order with size x colour matrix]
    B --> C{Above approval threshold?}
    C -->|Yes| D[Owner approves]
    C -->|No| E
    D --> E[Send PO to supplier as PDF]
    E --> F[Goods arrive at an outlet]
    F --> G[Storekeeper creates GRN: scan or matrix, against PO]
    G --> H[Stock in at that outlet, batches created]
    H --> I[Print barcode labels, tag garments]
    G --> J[Accountant enters supplier bill: bill no, PAN, VAT]
    J --> K{Matches GRN qty and PO price?}
    K -->|No| L[Resolve variance: debit note, price correction, or accept]
    K -->|Yes| M
    L --> M[Bill posted: inventory, input VAT, payable]
    M --> N[Payment on due date: bank or cash, TDS if any]
    N --> O[Allocate payment to bills, supplier ledger updated]
```

## 5.7 Stock transfer from Outlet A to Outlet B

```mermaid
sequenceDiagram
    actor SA as Storekeeper A
    participant A as Node A
    participant B as Node B
    actor SB as Storekeeper B
    SA->>A: Create transfer (scan items), dispatch
    A->>A: stock out at A, in transit to B, print delivery note
    A-->>B: sync: transfer dispatched (whenever the link is up)
    B->>SB: notification "Transfer TR-A-000031 arriving"
    SB->>B: Receive: scan items as unpacked
    alt quantities match
        B->>B: stock in at B, in-transit cleared
    else short or excess
        B->>SB: ask reason per line
        B->>B: stock in what arrived, variance to shrinkage, alert owner
    end
    B-->>A: sync: transfer received
```

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Dispatched: source dispatches
    Draft --> Cancelled: source cancels
    Dispatched --> Received: destination receives all
    Dispatched --> PartlyReceived: destination receives with variance
    PartlyReceived --> Received: variance resolved
    Received --> [*]
    Cancelled --> [*]
```

## 5.8 Stock count and adjustment

```mermaid
flowchart TD
    A[Manager starts count: whole outlet, category or rack] --> B[Expected quantities frozen]
    B --> C[Staff scan items rack by rack, several devices at once]
    C --> D[Variance sheet: expected vs counted]
    D --> E{Variance value above threshold?}
    E -->|Yes| F[Recount the flagged lines]
    F --> D
    E -->|No| G[Manager approves]
    G --> H[Post count_variance movements and shrinkage journal]
```

## 5.9 Month end: VAT return and period lock

```mermaid
flowchart TD
    A[BS month ends] --> B[All terminals synced? Both nodes synced?]
    B -->|No| C[Resolve: bring terminals online, fix sync]
    C --> B
    B -->|Yes| D[Accountant enters remaining supplier bills and expenses]
    D --> E[Bank reconciliation for the month]
    E --> F[Review sales and purchase registers]
    F --> G[Monthly VAT summary: output VAT - input VAT]
    G --> H[File VAT return on the IRD portal within 25 days]
    H --> I[Record payment: VAT settlement journal]
    I --> J[Lock the period]
```

## 5.10 Fiscal year closing

```mermaid
flowchart TD
    A[Ashadh end] --> B[Checklist]
    B --> B1[All 12 periods locked]
    B --> B2[Year-end stock count posted at every outlet]
    B --> B3[No unsynced terminal bills, no open invoice gaps]
    B --> B4[Depreciation and accruals posted]
    B1 & B2 & B3 & B4 --> C{All done?}
    C -->|No| B
    C -->|Yes| D[Owner runs Close Fiscal Year]
    D --> E[Closing journal: revenue and expenses to retained earnings]
    E --> F[Year status closed, new numbering already running since Shrawan 1]
    F --> G[Archive reports as PDF: trial balance, profit and loss, balance sheet, registers]
```

The new year's sales do not wait for the close. Numbering resets automatically on
Shrawan 1, and the close of the old year can happen weeks later, because closing
entries touch only the old year's periods.

## 5.11 Backup and restore

```mermaid
flowchart LR
    A[23:30 daily or Backup now] --> B[pg_dump + uploaded files]
    B --> C[Encrypt with age public key]
    C --> D[Local backup disk]
    C --> E[External USB drive if connected]
    D --> F[Peer node pulls a copy over WireGuard]
    D --> G[Verify: restore into scratch DB weekly]
    G --> H{OK?}
    H -->|No| I[Alert owner]
    H -->|Yes| J[Record success on dashboard]
```

Restore is owner-only: choose a backup, re-enter the password, confirm by typing the
outlet name. The system takes a safety backup first, enters maintenance mode,
restores, runs integrity checks (journals balanced, stock balances recomputed, audit
chain verified), then resumes sync from the restored cursor.

## 5.12 Offline terminal recovery

```mermaid
sequenceDiagram
    participant T as POS terminal
    participant S as Outlet server
    Note over T: Server unreachable for 40 minutes, 23 bills issued A1-000413..000435
    T->>S: health check succeeds
    loop for each queued bill, in number order
        T->>S: POST /pos/sales (Idempotency-Key = bill UUID)
        S->>S: expect next number, post ledgers
        S-->>T: 201 or 200 (already received)
        T->>T: remove from outbox
    end
    T->>S: GET /pos/catalog?since=... (refresh prices)
    S-->>T: delta
    Note over T,S: Any gap or totals difference is raised for the manager
```

## 5.13 Tax invoice lifecycle

```mermaid
stateDiagram-v2
    [*] --> Issued: number allocated, ledgers posted
    Issued --> Issued: printed again (logged, marked Copy of Original)
    Issued --> PartlyReturned: credit note for some lines
    PartlyReturned --> Returned: remaining lines credited
    Issued --> Returned: full credit note
    Returned --> [*]
    note right of Issued
        Never edited, never deleted.
        Payment status (paid, partial, due)
        is tracked separately.
    end note
```
