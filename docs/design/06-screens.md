# 6. Screen Designs

## 6.1 Design principles

| Principle | What it means on screen |
|---|---|
| One pattern everywhere | Every module is list → detail → action. Filters sit in the same place, primary actions sit top right, and destructive actions are never next to the primary button. |
| The POS is fast and big | 48 px minimum touch targets (56 px on the POS), the search box always focused, every action on a function key, and no page loads during a sale. |
| Numbers you can trust | Tabular figures, right-aligned amounts, Nepali digit grouping (Rs 1,84,250), negative amounts in red with a minus sign, and BS and AD dates side by side. |
| Bilingual | Every label exists in Nepali and English (existing `resources/lang/ne` and `en`). A setting chooses Devanagari or Latin digits. Product names can carry a Nepali name. |
| Learnable in a day | Plain words ("Money in", "Money out" next to accounting terms), inline hints on first use, a setup checklist for the owner, and a Ctrl+K command palette to jump anywhere. |
| Accessible | WCAG AA contrast in both themes, visible focus rings, full keyboard operation, nothing conveyed by colour alone (status chips carry text). |

## 6.2 Theme tokens (light and dark)

Implemented as CSS custom properties on `:root` and `[data-theme="dark"]`. The theme
follows the operating system's preference until the user picks one, and the choice is
stored per user.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--bg` | `#F6F7F9` | `#0F1115` | Page background |
| `--surface` | `#FFFFFF` | `#171A21` | Cards, tables, dialogs |
| `--surface-2` | `#EEF1F5` | `#1F232C` | Table headers, inputs |
| `--border` | `#DDE1E7` | `#2B303B` | Dividers |
| `--text` | `#14171C` | `#E8EAED` | Body text |
| `--text-muted` | `#5B6472` | `#9AA3AF` | Labels, hints |
| `--primary` | `#1F5FBF` | `#6AA3FF` | Primary buttons, links, focus |
| `--success` | `#1E7F4A` | `#43C885` | Paid, balanced, synced |
| `--warning` | `#A86200` | `#F2B54A` | Low stock, due soon |
| `--danger` | `#B8322A` | `#FF6F61` | Overdue, errors, short cash |

Typography: Mukta for both Devanagari and Latin (already bundled for PDFs), 15 px base
in the back office and 17 px on the POS; `font-variant-numeric: tabular-nums` for
every amount.

Breakpoints: phone under 640 px (owner's read-only view), tablet 640–1279 px (POS
target, landscape), desktop 1280 px and up (back office).

## 6.3 Navigation

```
Top bar:  [≡] Store ERP  [Outlet: All ▾]  2083 Mangsir 20 · 05 Dec 2026  [Search Ctrl+K]
          [Bell 3]  [ने | EN]  [Light/Dark]  [User ▾]

Sidebar (items appear only if the role has the permission):
  Dashboard
  POS                          opens the POS app
  Sales          Invoices · Credit notes · Customers · Receipts · Loyalty
  Inventory      Products · Stock · Transfers · Adjustments · Stock counts · Labels
  Purchases      Suppliers · Purchase orders · Goods receipts · Supplier bills ·
                 Purchase returns · Payments
  Accounting     Journals · Expenses · Petty cash · Bank and reconciliation ·
                 Chart of accounts · Periods and year end · Opening balances
  Reports        Sales · Stock · VAT · Financial statements · Ledgers · Control reports
  Administration Users · Roles · Outlets and terminals · Printers · Settings ·
                 Backup · Audit log · Sync status
```

On tablets the sidebar collapses to icons; on phones it becomes a bottom bar with
Dashboard, Sales, Stock, Reports and More.

## 6.4 Dashboard (desktop)

```
+------------------------------------------------------------------------------------------------+
| [≡] Store ERP   [Outlet: All outlets v]   2083 Mangsir 20 · 05 Dec 2026   [Ctrl+K]  [Bell 3]  |
+-------------+----------------------------------------------------------------------------------+
| Dashboard   |  TODAY'S SALES        THIS MONTH (MANGSIR)   GROSS PROFIT TODAY    VAT THIS MONTH  |
| POS         |  Rs 1,84,250          Rs 17,86,400           Rs 61,300  (37.6%)    Rs 71,240       |
| Sales       |  142 bills  +8%       +12% vs Kartik         Net Rs 48,900         Due Poush 25    |
| Inventory   | +--------------------------------------+ +-------------------------------------------+ |
| Purchases   | | Sales by outlet (last 30 days)       | | Top sellers (7 days)        Qty      Rs    | |
| Accounting  | |  A  ################  14.2 L         | | Denim Jeans Straight         86   2,91,540 | |
| Reports     | |  B  ##########         9.9 L         | | Slim Fit Oxford Shirt        71   1,60,460 | |
| Admin       | |  [Daily line chart, A vs B]          | | Cotton Kurta Set             44   1,54,000 | |
|             | +--------------------------------------+ | ...                    [View report >]    | |
|             | +--------------------------------------+ +-------------------------------------------+ |
|             | | Low stock (23)                        | | Receivables  Rs 3,42,800                   | |
|             | | Jeans Straight 32  A:1  B:0  reorder 3| |  0-30  2,10,000 | 31-60 92,800             | |
|             | | Oxford Shirt  M    A:0  B:4  [Transfer]| |  61-90 25,000   | 90+   15,000 (red)       | |
|             | | Broken size run: Kurta Set (no M, L)  | | Largest: Sharma Traders Rs 85,000          | |
|             | +--------------------------------------+ +-------------------------------------------+ |
|             |  System: Outlet B synced 12 s ago · Backup OK 23:41 · 0 unsynced bills · 0 gaps   |
+-------------+----------------------------------------------------------------------------------+
```

The tablet view stacks the KPI tiles two by two and moves the charts below. The phone
view shows only the four KPI tiles and the low stock list, for an owner checking in
from home over the VPN.

## 6.5 POS billing screen (tablet landscape, 1280 × 800)

```
+--------------------------------------------------------------------------------------------+
| Outlet A · Counter A1 · Sita (Cashier)       Online · synced 5 s     Shift #212    [Lock]   |
+-----------------------------------------------------------+--------------------------------+
| [ Scan or search item...                          ] [Cam] | Customer: Ram Shrestha [Change]|
| Men | Women | Kids | Jeans | Shirts | Kurta | Accessories  | 98XXXXXXXX · 312 pts · Due 0   |
+-----------------------------------------------------------+--------------------------------+
| #  Item                        Size / Colour  Qty   Price | Items                        2 |
| 1  Slim Fit Oxford Shirt       M / Blue     [- 1 +] 2,260 | MRP total             5,650.00 |
|    SHR-0123-BLU-M              disc 10%               -226 | Discount               -226.00 |
| 2  Denim Jeans Straight        32 / Indigo  [- 1 +] 3,390 | Taxable               4,800.00 |
|    JNS-0456-IND-32                                         | VAT 13%                 624.00 |
|                                                            | ------------------------------ |
|                                                            | TOTAL          Rs   5,424.00   |
|                                                            |                                |
|                                                            | [Discount F10] [Customer F3]   |
|                                                            | [Hold F8]      [Held (2) F7]   |
|                                                            | [Return / Exchange  F6]        |
|                                                            | [          PAY  F9          ]  |
+-----------------------------------------------------------+--------------------------------+
```

- Tapping a line opens a side sheet with quantity keypad, line discount, other sizes
  and colours of the same style with their stock at both outlets, and "remove line".
- The status pill turns amber ("Offline · 3 bills waiting") when the server is
  unreachable and red when the terminal cannot get persistent storage.
- Prices on the POS are VAT-inclusive, as on the tag. The invoice shows the excluding-
  VAT breakdown ([08-tax-invoice.md](08-tax-invoice.md)).

### Payment dialog

```
+------------------------------------------------------------------+
| Pay  Rs 5,424.00                                           [X]   |
+------------------------------------------------------------------+
| [Cash] [eSewa] [Khalti] [QR] [Card] [Bank] [Credit] [Points]     |
|                                                                  |
| Tender                                  Amount     Reference     |
| Cash                                  3,000.00                   |
| eSewa                                 2,424.00     0BXK7Q2       |
|                                                                  |
| Remaining                                 0.00                   |
| Cash given [ 3,000 ]    Change 0.00                              |
|                                                                  |
|  [7] [8] [9]     Quick cash: [Exact] [500] [1,000] [5,000]       |
|  [4] [5] [6]                                                     |
|  [1] [2] [3]     Print: (*) Thermal 80 mm   ( ) A4               |
|  [0] [.] [<-]    Buyer PAN for a full tax invoice: [_________]   |
|                                                                  |
|               [   Complete sale  (Enter)   ]                     |
+------------------------------------------------------------------+
```

### Return and exchange

```
+----------------------------------------------------------------------------------+
| Return / Exchange        Bill [ A1-000412 ]  FY [2083/84]   [Scan bill QR]        |
+----------------------------------------------------------------------------------+
| A1-000412 · 2083-08-20 · Ram Shrestha · Rs 5,424.00 · Counter A1                  |
|                                                                                  |
| Return  Item                             Sold  Returned  Return qty     Value    |
| [x]     Slim Fit Oxford Shirt M / Blue     1      0        [ 1 ]      2,034.00   |
| [ ]     Denim Jeans Straight 32 / Indigo   1      0        [ 0 ]          0.00   |
| Reason [ Wrong size               v ]                                            |
|                                                                                  |
| Exchange items                                                                   |
| [ Scan replacement... ]   Slim Fit Oxford Shirt L / Blue   1   2,034.00          |
|                                                                                  |
| Credit note Rs 2,034.00    New invoice Rs 2,034.00    Difference Rs 0.00         |
| Settle by: (*) Nothing to settle  ( ) Cash  ( ) Original method  ( ) Store credit |
|                                                       [ Confirm ]                |
+----------------------------------------------------------------------------------+
```

### PIN sign-in and shift close

```
+--------------------------------------+   +------------------------------------------+
| Outlet A · Counter A1   Online 15:40 |   | Close shift #212 · Counter A1 · Sita      |
|                                      |   +------------------------------------------+
| [ Sita ] [ Ramesh ] [ Manager ] [..] |   | Note     Count    Amount                  |
|                                      |   | 1000     [ 12 ]   12,000                  |
|        Enter PIN for Sita            |   | 500      [  9 ]    4,500                  |
|          *  *  *  _  _  _            |   | 100      [ 23 ]    2,300                  |
|        [1]  [2]  [3]                 |   | 50       [  7 ]      350                  |
|        [4]  [5]  [6]                 |   | 20       [ 11 ]      220                  |
|        [7]  [8]  [9]                 |   | 10       [ 14 ]      140                  |
|        [<-] [0]  [OK]                |   | 5        [  6 ]       30                  |
+--------------------------------------+   | Coins    amount       25                  |
                                           | Counted            19,565                 |
                                           | [Submit count]  expected shown after      |
                                           +------------------------------------------+
                                           | Float 2,000 + cash sales 18,040           |
                                           | - pay-outs 500 = expected 19,540          |
                                           | Over by Rs 25         [Print Z report]    |
                                           +------------------------------------------+
```

The count is blind: the cashier sees the expected figure only after submitting.

### POS keyboard shortcuts

| Key | Action | Key | Action |
|---|---|---|---|
| F1 | Help overlay | F7 | Held bills |
| F2 | Focus search | F8 | Hold bill |
| F3 | Customer | F9 | Pay |
| F4 | Quantity of selected line | F10 | Bill discount |
| F5 | Line discount | F12 | Reprint last bill (logged as copy) |
| F6 | Return / exchange | Esc | Close dialog |
| Ctrl+Del | Remove selected line (logged) | Enter | Confirm |

## 6.6 Product with size × colour matrix

```
+------------------------------------------------------------------------------------------+
| New product                                                            [Save] [Cancel]    |
+------------------------------------------------------------------------------------------+
| Name        [ Slim Fit Oxford Shirt          ]   Nepali name [                       ]    |
| Style code  [ SHR-0123 ] auto   Category [ Men > Shirts > Formal v]  Brand [ House v ]    |
| Gender [ Men v ]  Season [ AW26 v ]  HS code [ 6205.20 ]  Unit [ pcs v ]  VAT [Taxable v]|
| MRP incl. VAT [ 2,260 ]   Standard cost [ 1,450 ]   Track batches [x]                    |
+------------------------------------------------------------------------------------------+
| Sizes  [x] S  [x] M  [x] L  [x] XL  [ ] XXL        Colours [x] Blue  [x] White  [+ add]   |
|                                                                                          |
|              S           M           L           XL                                      |
| Blue     2,260 [x]   2,260 [x]   2,260 [x]   2,260 [x]                                   |
| White    2,260 [x]   2,260 [x]   2,260 [x]   2,400 [x]    price can differ per cell      |
|                                                                                          |
| 8 variants · SKUs SHR-0123-BLU-S ... SHR-0123-WHT-XL · barcodes generated on save         |
| Reorder level per variant:  Outlet A [ 2 ]   Outlet B [ 2 ]                               |
+------------------------------------------------------------------------------------------+
```

## 6.7 Goods receipt with matrix entry

```
+---------------------------------------------------------------------------------------+
| Goods receipt GRN-A-000088 · Outlet A   Supplier [ ABC Garments v ]  PO [ PO-000041 v ]|
+---------------------------------------------------------------------------------------+
| SHR-0123 Slim Fit Oxford Shirt                         Unit cost [ 1,450 ]             |
|              S      M      L      XL     Total   Ordered                               |
| Blue      [ 4]   [ 6]   [ 6]   [ 4]       20       20                                  |
| White     [ 4]   [ 6]   [ 5]   [ 4]       19       20    1 short                       |
|                                                                                       |
| [Scan mode]  [+ Add style]                      8 lines · 39 pcs · Rs 56,550.00        |
| [x] Print 39 barcode labels on "Label printer A" after posting                         |
|                                                     [Save draft]  [Post receipt]       |
+---------------------------------------------------------------------------------------+
```

## 6.8 Receive a stock transfer

```
+---------------------------------------------------------------------------------------+
| Receive TR-A-000031 · from Outlet A · dispatched 2083-08-19 16:10 by storekeeper A     |
+---------------------------------------------------------------------------------------+
| [ Scan items as you unpack...            ]                                             |
| Item                        Sent    Received    Diff    Reason                         |
| SHR-0123-BLU-M                5         5          0                                   |
| JNS-0456-IND-32               3         2         -1    [ Not in box          v ]      |
| KRT-0077-RED-L                2         2          0                                   |
|                                                                                       |
| Variance Rs 1,280 will post to shrinkage, and the owner will be notified              |
|                                            [Save progress]  [Complete receipt]        |
+---------------------------------------------------------------------------------------+
```

## 6.9 Journal voucher

```
+---------------------------------------------------------------------------------------+
| Journal voucher JV-HQ-000057   Date [ 2083-08-20 ] (2026-12-05)   Mangsir: open        |
+---------------------------------------------------------------------------------------+
| Account                          Outlet   Party                 Debit         Credit  |
| 6170 Repairs and maintenance     A        -                  20,000.00                |
| 1400 VAT receivable              A        -                   2,600.00                |
| 2100 Accounts payable            A        Interior Works                    22,600.00 |
| [+ line]                                                                               |
|                                           Total              22,600.00     22,600.00  |
|                                           Difference 0.00 · balanced                   |
| Narration [ Shop fitting repair, Outlet A, supplier VAT bill 0457               ]      |
| Attachment [ bill-0457.pdf ]                                [Save draft]  [Post]       |
+---------------------------------------------------------------------------------------+
```

Post is disabled until the difference is zero. A posted voucher shows only
"Reverse" and "Print".

## 6.10 Report screen (trial balance shown)

```
+---------------------------------------------------------------------------------------+
| Trial balance   As at [ 2083-08-30 BS ]   Outlet [ All v ]   Level [ Accounts v ]      |
|                                                        [PDF]  [Excel]  [Print]         |
+---------------------------------------------------------------------------------------+
| Code   Account                              Debit              Credit                  |
| 1110   Cash in hand - Outlet A           1,25,400.00                                   |
| 1111   Cash in hand - Outlet B              84,200.00                                  |
| 1300   Inventory                        41,80,500.00                                   |
| 2100   Accounts payable                                     12,40,000.00               |
| 2200   VAT payable                                           3,13,950.00               |
| 4100   Sales                                              1,18,40,000.00               |
| 4110   Sales returns                     1,72,000.00                                   |
| ...                                                                                    |
|        Total                          1,96,48,310.00      1,96,48,310.00   equal       |
+---------------------------------------------------------------------------------------+
```

Every report shares this layout: filters on top, export buttons top right, totals
pinned at the bottom, and each row clickable down to the ledger and then the
source document.

## 6.11 Backup settings

```
+---------------------------------------------------------------------------------------+
| Backup and restore                                                                     |
+---------------------------------------------------------------------------------------+
| Automatic backup  [On]  daily at [23:30]   keep 7 daily · 4 weekly · 12 monthly        |
| Local disk        /srv/backups              ok · 412 GB free                           |
| External drive    BACKUP-1                  ok · connected · last copy 23:41 today     |
| Peer copy         Outlet B                  ok · pulled 00:15                          |
| Last restore test 2083-08-17 · passed · 4 min 12 s                                     |
|                                                                                       |
| [ Back up now ]   [ Export database ]                                                  |
|                                                                                       |
| Date               Size     Type     Encrypted  Verified  Actions                      |
| 2083-08-20 23:30   184 MB   daily    yes        -         [Download] [Restore]         |
| 2083-08-19 23:30   183 MB   daily    yes        -         [Download] [Restore]         |
| 2083-08-17 23:30   181 MB   weekly   yes        yes       [Download] [Restore]         |
+---------------------------------------------------------------------------------------+
```

## 6.12 Shared components

| Component | Notes |
|---|---|
| KPI tile | Value, comparison, sparkline, link to report |
| Data table | Sticky header, column chooser, per-column filter, totals row, keyboard row navigation, export |
| Filter bar | BS/AD date-range picker with presets (Today, This BS month, Last BS month, This FY), outlet picker, saved filters |
| Document form | Header fields, line grid with keyboard entry (Tab across, Enter adds a line), totals panel, attachments, status chip, action bar |
| Matrix grid | Size × colour quantity or price entry with row and column totals |
| Approval dialog | Approver picks their tile, enters PIN, gives a reason; one-use approval token |
| BS date picker | Nepali month grid with AD shown beneath each day |
| Toasts | Success, warning, error; errors stay until dismissed |
| Empty states | Explain what the screen is for and offer the first action |
