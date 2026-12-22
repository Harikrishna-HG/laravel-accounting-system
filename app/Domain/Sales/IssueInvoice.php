<?php

namespace App\Domain\Sales;

use App\Domain\Accounting\DocumentPostings;
use App\Domain\Platform\FiscalCalendar;
use App\Domain\Platform\SequenceAllocator;
use App\Domain\Tax\VatCalculator;
use App\Domain\Tax\VatLine;
use App\Models\Client;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Issues a tax invoice from the back-office form: calculates the totals exactly,
 * takes the next number in the fiscal year's series, saves the invoice and its
 * lines, and posts it to the ledger, all in one transaction.
 *
 * Back-office prices are entered excluding VAT; tax_type "vat" makes every line
 * taxable at 13 %, "none" makes the invoice VAT-free.
 */
final class IssueInvoice
{
    public function __construct(
        private readonly VatCalculator $calculator,
        private readonly FiscalCalendar $calendar,
        private readonly SequenceAllocator $sequences,
        private readonly DocumentPostings $postings,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated request data.
     *
     * @throws \InvalidArgumentException when the discount exceeds the bill.
     */
    public function handle(array $data): Invoice
    {
        $taxType = $data['tax_type'] ?? 'none';
        // Form rows can arrive with gaps in their keys when a row was removed.
        $items = array_values($data['items']);

        $totals = $this->calculator->calculate(
            array_map(fn (array $item) => new VatLine(
                quantity: (string) $item['quantity'],
                unitPrice: (string) $item['price'],
                taxable: $taxType === 'vat',
            ), $items),
            billDiscount: (string) ($data['discount'] ?? '0'),
        );

        return DB::transaction(function () use ($data, $items, $taxType, $totals) {
            $fiscalYear = $this->calendar->fiscalYearFor($data['invoice_date']);
            $number = $this->sequences->next('sales_invoice', config('accounting.numbering.invoice_series'), $fiscalYear);
            $total = (string) $totals->grandTotal;

            $invoice = Invoice::create([
                'invoice_number' => $number,
                'fiscal_year_id' => $fiscalYear->id,
                'client_id' => $data['client_id'] ?? null,
                'client_name' => $data['client_name'],
                'client_phone' => $data['client_phone'] ?? null,
                'client_address' => $data['client_address'] ?? null,
                'client_pan' => $data['client_pan'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'subtotal' => (string) $totals->subtotal,
                'discount' => (string) $totals->discount,
                'tax' => (string) $totals->vat,
                'tax_type' => $taxType,
                'total' => $total,
                'paid_amount' => 0,
                'credited_amount' => 0,
                'due_amount' => $total,
                'status' => 'unpaid',
                'notes' => $data['notes'] ?? null,
                'payment_method' => $data['payment_method'] ?? null,
            ]);

            foreach ($items as $index => $item) {
                $invoice->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'product_name' => $item['product_name'],
                    'quantity' => $item['quantity'],
                    'price' => (string) $totals->lines[$index]->rate,
                    'total' => (string) $totals->lines[$index]->amount,
                ]);
            }

            if ($invoice->client_id && $client = Client::find($invoice->client_id)) {
                $client->increment('total_purchases', $total);
                $client->increment('balance', $total);
            }

            $this->postings->invoice($invoice);

            return $invoice;
        }, attempts: 3);
    }
}
