<?php

namespace App\Domain\Tax;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Works out a credit note's figures from the invoice it corrects.
 *
 * Returned quantities are valued at the invoice's own rates, with each line's
 * share of the invoice discount. A partial return takes the proportional share;
 * the return that clears a line (or the whole invoice) takes whatever remains,
 * so that crediting everything gives back exactly what the invoice charged.
 * VAT on a partial return is 13 % of the returned taxable amount.
 * See docs/design/08-tax-invoice.md, section 8.5.
 */
final class CreditNoteCalculator
{
    /**
     * @param  Invoice  $invoice  With items.creditNoteItems and creditNotes loaded.
     * @param  array<int|string, int|string|float|null>  $quantities  Invoice item id => quantity to return now.
     * @return array{lines: list<array{item: InvoiceItem, quantity: string, total: BigDecimal, discount: BigDecimal, taxable: BigDecimal, tax: BigDecimal}>, subtotal: BigDecimal, discount: BigDecimal, taxable: BigDecimal, tax: BigDecimal, total: BigDecimal}
     */
    public function calculate(Invoice $invoice, array $quantities): array
    {
        $items = $invoice->items->sortBy('id')->values();
        $discountShares = Allocation::largestRemainder(
            BigDecimal::of($invoice->discount)->toScale(2),
            $items->map(fn (InvoiceItem $item) => BigDecimal::of($item->total))->all(),
        );

        $lines = [];
        $clearsInvoice = true;

        foreach ($items as $position => $item) {
            $requested = BigDecimal::of((string) ($quantities[$item->id] ?? '0'));
            $already = BigDecimal::of((string) $item->creditNoteItems->sum('quantity'));
            $ordered = BigDecimal::of((string) $item->quantity);
            $remaining = $ordered->minus($already);

            if ($requested->isNegative()) {
                throw new InvalidArgumentException("Return quantity for {$item->product_name} cannot be negative.");
            }

            if ($requested->isGreaterThan($remaining)) {
                throw new InvalidArgumentException(
                    "Only {$remaining} of {$item->product_name} can still be returned."
                );
            }

            if ($requested->isLessThan($remaining)) {
                $clearsInvoice = false;
            }

            if ($requested->isZero()) {
                continue;
            }

            $lineDiscount = $discountShares[$position];

            if ($requested->isEqualTo($remaining)) {
                $total = BigDecimal::of($item->total)->minus($this->sum($item, 'total'));
                $discount = $lineDiscount->minus($this->sum($item, 'discount'));
            } else {
                $total = $requested->multipliedBy($item->price)->toScale(2, RoundingMode::HalfUp);
                $discount = $lineDiscount->multipliedBy($requested)->dividedBy($ordered, 2, RoundingMode::HalfUp);
            }

            $lines[] = [
                'item' => $item,
                'quantity' => (string) $requested,
                'total' => $total,
                'discount' => $discount,
                'taxable' => $total->minus($discount),
                'tax' => BigDecimal::zero()->toScale(2),
            ];
        }

        if ($lines === []) {
            throw new InvalidArgumentException('Choose at least one item to return.');
        }

        $taxable = BigDecimal::sum(...array_column($lines, 'taxable'));
        $tax = $this->tax($invoice, $taxable, $clearsInvoice);

        // Spread the tax over the lines for the record, adding up exactly.
        foreach (Allocation::largestRemainder($tax, array_column($lines, 'taxable')) as $index => $share) {
            $lines[$index]['tax'] = $share;
        }

        return [
            'lines' => $lines,
            'subtotal' => BigDecimal::sum(...array_column($lines, 'total')),
            'discount' => BigDecimal::sum(...array_column($lines, 'discount')),
            'taxable' => $taxable,
            'tax' => $tax,
            'total' => $taxable->plus($tax),
        ];
    }

    private function tax(Invoice $invoice, BigDecimal $taxable, bool $clearsInvoice): BigDecimal
    {
        $invoiceTax = BigDecimal::of($invoice->tax)->toScale(2);

        if ($invoiceTax->isZero()) {
            return $invoiceTax;
        }

        if ($clearsInvoice) {
            $remaining = $invoiceTax->minus(BigDecimal::sum('0', ...$invoice->creditNotes->pluck('tax')->all()));

            return $remaining->isNegative() ? BigDecimal::zero()->toScale(2) : $remaining;
        }

        if ($invoice->tax_type === 'vat') {
            return VatCalculator::vatOn($taxable);
        }

        // A tax type no longer offered (e.g. the old 5 % service charge): credit
        // the same proportion of it as of the taxable amount.
        $invoiceTaxable = $invoice->taxableAmount();

        return $invoiceTaxable->isZero()
            ? BigDecimal::zero()->toScale(2)
            : $invoiceTax->multipliedBy($taxable)->dividedBy($invoiceTaxable, 2, RoundingMode::HalfUp);
    }

    private function sum(InvoiceItem $item, string $column): BigDecimal
    {
        return BigDecimal::sum('0', ...$item->creditNoteItems->pluck($column)->all())->toScale(2);
    }
}
