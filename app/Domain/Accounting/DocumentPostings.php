<?php

namespace App\Domain\Accounting;

use App\Models\Client;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Supplier;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * Posting rules: how each business document becomes a balanced journal entry.
 * See docs/design/03-modules.md, "Posting rules".
 */
final class DocumentPostings
{
    private const ROUNDING = '4210';

    public function __construct(private readonly PostingService $posting) {}

    /**
     * Dr Receivable (total) / Cr Sales (taxable) / Cr VAT payable (VAT).
     */
    public function invoice(Invoice $invoice): JournalEntry
    {
        $taxable = $invoice->taxableAmount();

        $lines = [
            ['account' => AccountCode::RECEIVABLE, 'debit' => $invoice->total] + $this->client($invoice->client_id),
            ['account' => AccountCode::SALES, 'credit' => $taxable],
            ['account' => $this->taxAccount($invoice->tax_type), 'credit' => $invoice->tax],
        ];

        return $this->posting->post(
            'sales',
            $invoice->invoice_date,
            "Invoice {$invoice->invoice_number} - {$invoice->client_name}",
            $this->withRounding($lines),
            $invoice,
        );
    }

    /**
     * Dr Sales returns (taxable) / Dr VAT payable (VAT) / Cr Receivable (total).
     */
    public function creditNote(CreditNote $note): JournalEntry
    {
        $invoice = $note->invoice;

        $lines = [
            ['account' => AccountCode::SALES_RETURNS, 'debit' => $note->taxable],
            ['account' => $this->taxAccount($invoice->tax_type), 'debit' => $note->tax],
            ['account' => AccountCode::RECEIVABLE, 'credit' => $note->total] + $this->client($note->client_id),
        ];

        return $this->posting->post(
            'credit_note',
            $note->credit_note_date,
            "Credit note {$note->credit_note_number} against invoice {$invoice->invoice_number}: {$note->reason}",
            $this->withRounding($lines),
            $note,
        );
    }

    /**
     * Money received: Dr cash/bank/wallet / Cr Receivable.
     * Money paid out: Dr Payable / Cr cash/bank/wallet.
     */
    public function payment(Payment $payment): JournalEntry
    {
        $moneyAccount = AccountCode::forPaymentMethod($payment->payment_method);

        if ($payment->type === 'outgoing') {
            $lines = [
                ['account' => AccountCode::PAYABLE, 'debit' => $payment->amount] + $this->supplier($payment->supplier_id),
                ['account' => $moneyAccount, 'credit' => $payment->amount],
            ];
            $narration = "Payment {$payment->payment_number} made";
        } else {
            $clientId = $payment->client_id ?? $payment->invoice?->client_id;
            $lines = [
                ['account' => $moneyAccount, 'debit' => $payment->amount],
                ['account' => AccountCode::RECEIVABLE, 'credit' => $payment->amount] + $this->client($clientId),
            ];
            $narration = "Payment {$payment->payment_number} received"
                .($payment->invoice ? " for invoice {$payment->invoice->invoice_number}" : '');
        }

        return $this->posting->post('receipt', $payment->payment_date, $narration, $lines, $payment);
    }

    /**
     * Dr expense account / Cr cash/bank/wallet.
     */
    public function expense(Expense $expense): JournalEntry
    {
        return $this->posting->post(
            'expense',
            $expense->expense_date,
            "Expense {$expense->expense_number} - {$expense->category}".($expense->description ? ": {$expense->description}" : ''),
            [
                ['account' => AccountCode::forExpenseCategory($expense->category), 'debit' => $expense->amount, 'memo' => $expense->category],
                ['account' => AccountCode::forPaymentMethod($expense->payment_method), 'credit' => $expense->amount],
            ],
            $expense,
        );
    }

    /**
     * Cancel the entry currently standing for a document (before an edit is
     * re-posted, or when the document is deleted).
     */
    public function reverse(Model $source, string $reason): ?JournalEntry
    {
        $entry = $this->posting->currentEntryFor($source);

        return $entry ? $this->posting->reverse($entry, $reason) : null;
    }

    public function isPosted(Model $source): bool
    {
        return $this->posting->currentEntryFor($source) !== null;
    }

    private function taxAccount(?string $taxType): string
    {
        // Only VAT exists now; "service" is kept so invoices issued with it before
        // it was withdrawn can still be posted.
        return $taxType === 'service' ? AccountCode::OTHER_TAX_PAYABLE : AccountCode::VAT_PAYABLE;
    }

    /**
     * Totals saved before amounts were calculated exactly can be a paisa away
     * from taxable + tax. Book that difference to rounding off rather than
     * refusing to post.
     */
    private function withRounding(array $lines): array
    {
        $debits = BigDecimal::zero();
        $credits = BigDecimal::zero();

        foreach ($lines as $line) {
            $debits = $debits->plus($line['debit'] ?? '0');
            $credits = $credits->plus($line['credit'] ?? '0');
        }

        $difference = $debits->minus($credits);

        if ($difference->abs()->isGreaterThan('1.00')) {
            throw new \InvalidArgumentException(
                "Document totals do not add up (off by {$difference}); refusing to post it."
            );
        }

        if (! $difference->isZero()) {
            $lines[] = $difference->isPositive()
                ? ['account' => self::ROUNDING, 'credit' => $difference]
                : ['account' => self::ROUNDING, 'debit' => $difference->negated()];
        }

        return $lines;
    }

    private function client(?int $clientId): array
    {
        return $clientId
            ? ['party_type' => (new Client)->getMorphClass(), 'party_id' => $clientId]
            : [];
    }

    private function supplier(?int $supplierId): array
    {
        return $supplierId
            ? ['party_type' => (new Supplier)->getMorphClass(), 'party_id' => $supplierId]
            : [];
    }
}
