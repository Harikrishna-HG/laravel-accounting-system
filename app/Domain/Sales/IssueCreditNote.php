<?php

namespace App\Domain\Sales;

use App\Domain\Accounting\DocumentPostings;
use App\Domain\Platform\FiscalCalendar;
use App\Domain\Platform\SequenceAllocator;
use App\Domain\Tax\CreditNoteCalculator;
use App\Models\Client;
use App\Models\CreditNote;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Issues a credit note against an invoice: the only way to correct or reverse
 * an issued invoice. Records the returned lines, reduces what the customer owes,
 * and posts the reversal of sales and VAT to the ledger in one transaction.
 */
final class IssueCreditNote
{
    public function __construct(
        private readonly CreditNoteCalculator $calculator,
        private readonly FiscalCalendar $calendar,
        private readonly SequenceAllocator $sequences,
        private readonly DocumentPostings $postings,
    ) {}

    /**
     * @param  array<int|string, int|string|null>  $quantities  Invoice item id => quantity returned.
     *
     * @throws InvalidArgumentException when the quantities or date are not acceptable.
     */
    public function handle(Invoice $invoice, array $quantities, string $reason, string $date): CreditNote
    {
        return DB::transaction(function () use ($invoice, $quantities, $reason, $date) {
            // Lock the invoice so two returns against it cannot both pass the
            // "still returnable" check.
            $invoice = Invoice::whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            $invoice->load('items.creditNoteItems', 'creditNotes');

            if (CarbonImmutable::parse($date)->lt($invoice->invoice_date)) {
                throw new InvalidArgumentException('A credit note cannot be dated before its invoice.');
            }

            $figures = $this->calculator->calculate($invoice, $quantities);
            $fiscalYear = $this->calendar->fiscalYearFor($date);

            $note = CreditNote::create([
                'credit_note_number' => $this->sequences->next('credit_note', config('accounting.numbering.credit_note_series'), $fiscalYear),
                'fiscal_year_id' => $fiscalYear->id,
                'invoice_id' => $invoice->id,
                'client_id' => $invoice->client_id,
                'credit_note_date' => $date,
                'reason' => $reason,
                'subtotal' => (string) $figures['subtotal'],
                'discount' => (string) $figures['discount'],
                'taxable' => (string) $figures['taxable'],
                'tax' => (string) $figures['tax'],
                'total' => (string) $figures['total'],
                'created_by' => Auth::id(),
            ]);

            foreach ($figures['lines'] as $line) {
                $note->items()->create([
                    'invoice_item_id' => $line['item']->id,
                    'product_id' => $line['item']->product_id,
                    'product_name' => $line['item']->product_name,
                    'quantity' => $line['quantity'],
                    'price' => $line['item']->price,
                    'total' => (string) $line['total'],
                    'discount' => (string) $line['discount'],
                    'taxable' => (string) $line['taxable'],
                    'tax' => (string) $line['tax'],
                ]);
            }

            $total = (string) $figures['total'];

            $invoice->update([
                'credited_amount' => (string) BigDecimal::of($invoice->credited_amount)->plus($total),
            ]);
            $invoice->settle();

            if ($invoice->client_id && $client = Client::find($invoice->client_id)) {
                $client->decrement('total_purchases', $total);
                $client->decrement('balance', $total);
            }

            $this->postings->creditNote($note);

            return $note;
        }, attempts: 3);
    }
}
