# 8. Nepal Tax Invoice Format

> Points marked **(verify)** should be confirmed with a tax advisor or IRD before go-live.
> See the checklist in the [README](README.md#verify-with-a-tax-advisor-or-ird-before-go-live).

## 8.1 Legal basis

| Source | What it governs |
|---|---|
| Value Added Tax Act, 2052 and VAT Rules, 2053 | VAT at 13 %; tax invoice contents; sales and purchase registers; monthly VAT return due within 25 days after the end of each month |
| IRD electronic billing procedure (विद्युतीय बीजक सम्बन्धी कार्यविधि) | Requirements for billing software: no deletion or editing of issued bills, reprints marked as copies, audit trail, a "materialized view" of bills for inspection, and software registration with IRD **(verify current version)** |
| Central Billing Monitoring System (CBMS) | Real-time bill reporting to IRD for taxpayers above a turnover threshold **(verify whether it applies)** |

## 8.2 Document types

| Document | Nepali | When | Series |
|---|---|---|---|
| Tax invoice | कर बीजक | Every sale (default) | `{terminal}-{000000}` per fiscal year, e.g. `A1-000412` |
| Abbreviated tax invoice | संक्षिप्त कर बीजक | Optional, walk-in sales below IRD's limit **(verify limit)** | `{terminal}S-{000000}`. Off by default; issuing full tax invoices for every sale is simpler and always valid. |
| Credit note | क्रेडिट नोट | Sales return or price reduction after sale | `CN-{terminal}-{000000}` |
| Debit note | डेबिट नोट | Purchase return to supplier | `DN-{outlet}-{000000}` |

## 8.3 Mandatory content

| Field | Rule | Source in the system |
|---|---|---|
| Heading "Tax Invoice" / "कर बीजक" | Required | Template |
| Seller name, address, PAN / VAT number | Required | `company_profile`, `outlets` |
| Invoice number | Required, sequential, unique per fiscal year | `sales_invoices.invoice_no` |
| Fiscal year | Shown (and a key field in IRD's bill view) | `fiscal_years.name` |
| Date of issue | Required; BS shown first, AD alongside | `invoice_date_bs`, `invoice_date` |
| Buyer name and address | Required on a tax invoice | Customer or "Cash" for walk-in |
| Buyer PAN | Required when the buyer is registered and wants to claim input VAT; optional otherwise **(verify)** | Customer PAN or typed at the POS |
| Description of goods | Required | Snapshot of product name, size, colour, SKU |
| Quantity, unit, rate, amount | Required | Lines |
| Discount | Shown when given | Lines and bill |
| Taxable amount | Required, separately | `taxable_amount` |
| Exempt amount | Shown when any exempt goods are on the bill | `exempt_amount` |
| VAT at 13 % | Required, separately | `vat_amount` |
| Total | Required | `grand_total` (with round-off shown) |
| Amount in words | Customary | Generated |
| Payment mode | Customary, and a field of IRD's bill view | Tenders |
| Copy marking | Reprints marked "COPY OF ORIGINAL (n)" | `invoice_print_logs` |
| Entered by, printed by, print time | Required by the e-billing procedure **(verify)** | User and print log |

## 8.4 Numbering rules

- One series per billing terminal (`A1`, `A2`, `B1` …), restarting at `000001` on
  Shrawan 1 each fiscal year. Uniqueness is on (fiscal year, invoice number).
- Numbers are consecutive with no gaps. The server allocates them under a row lock
  when online; an offline terminal owns its series and continues it
  ([01-architecture.md](01-architecture.md#terminal-offline-mode-pos-pwa)).
- A gap (for example, a device destroyed before syncing) is never filled by reusing
  the number. It is recorded in `invoice_gaps` with a manager's explanation and shown
  in the control reports.
- Whether a per-terminal series is acceptable for your registration is the first item
  to **verify**. If IRD requires one series per outlet, terminals fall back to drawing
  numbers from the outlet server and offline billing is limited to the outlet LAN.

## 8.5 Calculation

Shelf prices (MRP) on clothing tags include VAT. The invoice must show the price
excluding VAT, the taxable amount and the VAT separately, and every figure on the
face of the invoice must be checkable by hand. The algorithm:

```
For each line
    rate      = round2(MRP ÷ 1.13)          for taxable goods; MRP for exempt goods
    amount    = round2(qty × rate)
    discount  = round2(amount × line %)     or round2(amount-off incl. VAT ÷ 1.13)
Bill discount entered incl. VAT
    split across lines pro rata by each line's VAT-inclusive value left after
    its own discount (largest remainder, so the split adds up exactly), then
    each share = round2(share ÷ 1.13) on taxable lines, as is on exempt lines
Loyalty redemption
    treated as a bill discount (points value incl. VAT)            (verify treatment)
Totals
    subtotal  = Σ amount
    discount  = Σ line discounts + bill_disc
    taxable   = Σ (amount − discount) of taxable lines
    exempt    = Σ (amount − discount) of exempt lines
    vat       = round2(taxable × 0.13)
    total     = taxable + exempt + vat
    grand     = round to the nearest rupee (setting; on by default)
    round_off = grand − total                (always less than 0.50 either way)
```

Rounding is half-up throughout and done with `brick/math`, never floats. Because
`rate × qty = amount` and `taxable × 13 % = VAT` hold exactly on the printed figures,
an auditor can verify any invoice with a calculator. The few paisa between what the
tag promised and `taxable + VAT` go to the round-off line and post to account 4210
(Rounding off).

**Credit notes** reuse the original line's figures: returning *q* of *Q* units gives
`taxable = round2(line taxable × q ÷ Q)` (the last unit returned takes the remainder),
VAT at 13 % of that, and the same rounding.

## 8.6 Worked examples

**Example 1:** shirt MRP 2,260 with 10 % off, jeans MRP 3,390.

| | Shirt | Jeans | Bill |
|---|---|---|---|
| Rate (2,260 ÷ 1.13, 3,390 ÷ 1.13) | 2,000.00 | 3,000.00 | |
| Amount | 2,000.00 | 3,000.00 | Subtotal 5,000.00 |
| Discount | 200.00 | 0.00 | 200.00 |
| Taxable | 1,800.00 | 3,000.00 | 4,800.00 |
| VAT 13 % | | | 624.00 |
| Total | | | 5,424.00 (round-off 0.00) |

The customer pays 5,424, which is exactly the tag prices less 10 % on the shirt
(2,260 − 226 + 3,390).

**Example 2:** three T-shirts at MRP 999, Rs 100 off the bill.

| Step | Value |
|---|---|
| Rate = round2(999 ÷ 1.13) | 884.07 |
| Amount = 3 × 884.07 | 2,652.21 |
| Bill discount = round2(100 ÷ 1.13) | 88.50 |
| Taxable = 2,652.21 − 88.50 | 2,563.71 |
| VAT = round2(2,563.71 × 0.13) | 333.28 |
| Total | 2,896.99 |
| Round-off | +0.01 |
| **Grand total** | **2,897.00** (3 × 999 − 100) |

## 8.7 A4 tax invoice

```
+----------------------------------------------------------------------------------------------+
|                                   SAMPLE CLOTHING STORE                                       |
|                     New Road, Kathmandu · Outlet A · Phone 01-4XXXXXX                         |
|                                   PAN / VAT No: 123456789                                     |
|                                                                                              |
|                                 TAX INVOICE  ·  कर बीजक                                       |
|                                                                                              |
| Invoice No : A1-000412                               Fiscal Year : 2083/84                   |
| Date (BS)  : 2083-08-20                              Date (AD)   : 2026-12-05  15:42          |
| Buyer      : Ram Shrestha                            Buyer PAN   : -                         |
| Address    : Lalitpur                                Phone       : 98XXXXXXXX                 |
| Payment    : Cash 3,000.00 · eSewa 2,424.00 (ref 0BXK7Q2)                                    |
+----+---------------------------------------+---------+------+------+------------+------------+
| SN | Particulars                           | HS Code |  Qty | Unit |       Rate |     Amount |
+----+---------------------------------------+---------+------+------+------------+------------+
|  1 | Slim Fit Oxford Shirt (M, Blue)       | 6205.20 |    1 | pcs  |   2,000.00 |   2,000.00 |
|    |   SHR-0123-BLU-M · discount 10 %      |         |      |      |            |    -200.00 |
|  2 | Denim Jeans Straight (32, Indigo)     | 6203.42 |    1 | pcs  |   3,000.00 |   3,000.00 |
|    |   JNS-0456-IND-32                     |         |      |      |            |            |
+----+---------------------------------------+---------+------+------+------------+------------+
|                                                                  Sub Total      |   5,000.00 |
|                                                                  Discount       |     200.00 |
|                                                                  Taxable Amount |   4,800.00 |
|                                                                  Exempt Amount  |       0.00 |
|                                                                  VAT 13 %       |     624.00 |
|                                                                  Round Off      |       0.00 |
|                                                                  GRAND TOTAL    |   5,424.00 |
+---------------------------------------------------------------------------------+------------+
| In words: Rupees Five Thousand Four Hundred Twenty-Four Only                                 |
|           पाँच हजार चार सय चौबीस रुपैयाँ मात्र                                                    |
|                                                                                              |
| [QR]  Loyalty: earned 54 points, balance 312                                                 |
|       Exchange within 7 days with this invoice. Thank you for shopping with us.             |
|                                                                                              |
| Entered by: Sita (A1)      Printed by: Sita      Printed at: 2026-12-05 15:42                |
|                                                              ________________________        |
|                                                              Authorised signature            |
+----------------------------------------------------------------------------------------------+
```

The A4 template replaces the current `resources/views/accounting/invoices/pdf.blade.php`
and keeps its Mukta font registration, so the Nepali line renders. The business name
and PAN come from `company_profile`, which takes over from today's `BUSINESS_*`
environment values.

## 8.8 Thermal receipt (80 mm, 48 characters)

```
================================================
             SAMPLE CLOTHING STORE
       New Road, Kathmandu · Outlet A
      PAN/VAT: 123456789  Ph: 01-4XXXXXX
                  TAX INVOICE
------------------------------------------------
Inv No : A1-000412             FY : 2083/84
Date   : 2083-08-20 BS   2026-12-05 15:42
Buyer  : Ram Shrestha          PAN: -
------------------------------------------------
Item                    Qty      Rate    Amount
------------------------------------------------
Oxford Shirt M/Blue       1  2,000.00  2,000.00
  SHR-0123-BLU-M           Disc 10%     -200.00
Jeans Straight 32/Ind     1  3,000.00  3,000.00
  JNS-0456-IND-32
------------------------------------------------
Sub Total                              5,000.00
Discount                                 200.00
Taxable Amount                         4,800.00
VAT 13%                                  624.00
Round Off                                  0.00
------------------------------------------------
GRAND TOTAL                     Rs     5,424.00
------------------------------------------------
Rupees Five Thousand Four Hundred Twenty-Four
Only
Cash 3,000.00   eSewa 2,424.00   Change 0.00
Points +54   Balance 312
Cashier: Sita   Counter: A1
------------------------------------------------
   Exchange within 7 days with this invoice.
                  Thank you!
                    [ QR ]
================================================
```

The 58 mm variant (32 characters) drops the HS code and SKU lines and wraps item
names. Receipts print in English in ESC/POS text mode; a raster mode renders Nepali
text with the Mukta font if wanted ([01-architecture.md](01-architecture.md#18-printing)).

## 8.9 Credit note

Same layout with these differences:

- Heading "CREDIT NOTE (Sales Return)" / "क्रेडिट नोट".
- Its own number (`CN-A1-000045`) plus **"Against invoice A1-000412 dated
  2083-08-20"**. A credit note without an original invoice is not allowed.
- Lines show returned quantities at the original rates and discounts.
- Totals show taxable amount returned, VAT reversed, and refund total.
- Reason for return and refund method (cash, original method, store credit).
- For the shirt in example 1: taxable 1,800.00, VAT 234.00, refund 2,034.00.

## 8.10 Printing and reprint rules

| Rule | Implementation |
|---|---|
| The first print is the original | Heading "TAX INVOICE" |
| Every later print is marked | "TAX INVOICE · COPY OF ORIGINAL (2)", numbering each copy |
| Every print is logged | `invoice_print_logs`: invoice, copy number, user, terminal, printer, format, time |
| Reprint permission | `invoices.reprint`; cashiers only for their own bills on the same day |
| PDF and email copies | Count as prints and carry the copy marking |
| Cannot be suppressed | The sale is only complete once the original has printed (or been sent as PDF for a remote order) |

## 8.11 VAT registers and monthly summary

### Sales register (बिक्री खाता), per BS month **(verify column layout)**

| Date (BS) | Invoice No | Buyer name | Buyer PAN | Goods / service | Qty | Unit | Total sales | Exempt sales | Taxable amount | VAT | Export value | Export country | Export declaration no and date |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|

Credit notes appear as negative rows referencing their invoice. The register is built
from `v_sales_register` and exported to Excel and PDF.

### Purchase register (खरिद खाता), per BS month **(verify column layout)**

| Date (BS) | Supplier invoice no | Customs declaration no | Supplier name | Supplier PAN | Goods / service | Qty | Unit | Total purchase | Exempt purchase | Taxable purchase | VAT | Taxable import | Import VAT | Capital taxable purchase / import | Capital VAT |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|

Built from supplier bills, debit notes and expense vouchers that carry a VAT bill.
Input VAT is only claimed when the supplier's PAN and bill number are recorded.

### Monthly VAT summary (example: Mangsir 2083, both outlets)

| | Value | VAT |
|---|---:|---:|
| Taxable sales | 24,50,000.00 | 3,18,500.00 |
| Less: sales returns (credit notes) | 35,000.00 | 4,550.00 |
| **Net taxable sales / output VAT** | **24,15,000.00** | **3,13,950.00** |
| Exempt sales | 0.00 | |
| Exports | 0.00 | |
| Taxable purchases of goods | 16,00,000.00 | 2,08,000.00 |
| Less: purchase returns (debit notes) | 20,000.00 | 2,600.00 |
| Taxable expenses with VAT bills | 50,000.00 | 6,500.00 |
| Capital purchases | 0.00 | 0.00 |
| Imports | 0.00 | 0.00 |
| **Total input VAT** | | **2,11,900.00** |
| Exempt purchases | 1,20,000.00 | |
| Output VAT − input VAT | | 1,02,050.00 |
| Less: credit brought forward from last month | | 0.00 |
| **VAT payable** | | **1,02,050.00** |
| Due | | Within 25 days of month end (Poush 25, 2083) |

The summary maps line by line to the IRD VAT return form, so the accountant can copy
the figures into the IRD portal. Each figure links to the register rows behind it.
Once filed, the accountant records the return reference and payment, and locks the
period.

## 8.12 IRD bill view and CBMS

The electronic billing procedure expects a database view of all bills that IRD
officers can inspect. The fields below are the ones commonly implemented; **verify**
against the current procedure.

```sql
CREATE MATERIALIZED VIEW ird_sales_view AS
SELECT fy.name                              AS fiscal_year,
       si.invoice_no                        AS bill_no,
       si.buyer_name                        AS customer_name,
       si.buyer_pan                         AS customer_pan,
       si.invoice_date                      AS bill_date,
       si.subtotal                          AS amount,
       si.discount_amount                   AS discount,
       si.taxable_amount                    AS taxable_amount,
       si.vat_amount                        AS tax_amount,
       si.grand_total                       AS total_amount,
       si.ird_synced                        AS sync_with_ird,
       si.print_count > 0                   AS is_bill_printed,
       si.status <> 'returned'              AS is_bill_active,
       si.first_printed_at                  AS printed_time,
       eu.name                              AS entered_by,
       pu.name                              AS printed_by,
       si.ird_realtime                      AS is_realtime,
       si.payment_summary                   AS payment_method,
       0::numeric(14,2)                     AS vat_refund_amount,
       si.id                                AS transaction_id
  FROM sales_invoices si
  JOIN fiscal_years fy ON fy.id = si.fiscal_year_id
  JOIN users eu        ON eu.id = si.created_by
  LEFT JOIN users pu   ON pu.id = si.first_printed_by;

GRANT SELECT ON ird_sales_view TO ird_inspector;  -- read-only database role
```

A matching view covers credit notes. A read-only `ird_inspector` database role and
an "IRD view" report screen (exportable to Excel) give an officer what they need
without access to anything else.

**CBMS.** A `CbmsClient` adapter posts each bill and credit note to IRD's API from a
queue when the internet is available, and sets `ird_synced` and `ird_realtime`. It is
off by default and only switched on if your turnover brings you under CBMS, with
credentials issued by IRD. It is the one feature that sends data off premises, and it
does so only because the law would require it.

## 8.13 QR code

Optional, printed on both A4 and thermal formats. Its content is compact and holds no
personal data:

```
123456789|2083/84|A1-000412|2083-08-20|5424.00|624.00|9f2c4e1a7b03d5e8
  PAN      FY       Bill no    Date     Total   VAT    HMAC-SHA256 (first 16 hex)
```

Scanning it at the POS opens the bill for a return or exchange. The HMAC, keyed with a
secret held on the servers, lets the shop tell a genuine bill from a forged one. If IRD
later prescribes its own QR format, the template switches to it.

## 8.14 Amount in words

- English uses the Nepali/Indian grouping: thousand, lakh, crore, arab. Example:
  "Rupees One Lakh Two Thousand Fifty Only". Paisa are appended as "and Fifty Paisa".
- Nepali needs a lookup table for 1–99, because those numbers have irregular names
  (२४ = चौबीस, ९९ = उनान्सय), then सय, हजार, लाख, करोड, अर्ब. Example: ५,४२४ = पाँच हजार
  चार सय चौबीस रुपैयाँ मात्र.
- Both are implemented in `App\Domain\Tax\AmountInWords` with table-driven tests.

## 8.15 Implementation

Implemented in `app/Domain/Tax/VatCalculator.php` (with `VatLine`, `CalculatedLine`,
`InvoiceTotals` and `Allocation` for the largest-remainder split), using
`Brick\Math\BigDecimal` and `RoundingMode::HalfUp`; no floats anywhere. Both worked
examples above are unit tests in `tests/Unit/VatCalculatorTest.php`, alongside
property checks that `rate × qty = amount`, `VAT = 13 % × taxable` and a round-off
under 0.50 hold for awkward prices.

```php
$totals = (new VatCalculator)->calculate([
    new VatLine(quantity: '1', unitPrice: '2260', discountPercent: '10'),
    new VatLine(quantity: '1', unitPrice: '3390'),
], pricesIncludeVat: true, roundToRupee: true);

$totals->taxable;     // 4800.00
$totals->vat;         // 624.00
$totals->grandTotal;  // 5424.00
```

Credit notes use `CreditNoteCalculator` (section 8.5's rule: proportional for a
partial return, the remainder for the return that clears a line or the invoice).

When the POS app is built (phase P3), it ships a TypeScript port of the same class,
and one shared JSON fixture file of cases runs against both implementations in CI,
so the terminal and the server can never disagree on a total.
