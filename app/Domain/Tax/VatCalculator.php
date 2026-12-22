<?php

namespace App\Domain\Tax;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Calculates bill totals the way a Nepali tax invoice prints them.
 *
 * Every figure on the face of the invoice can be checked by hand:
 *   rate × quantity = amount, Σ amount − discount = taxable,
 *   taxable × 13 % = VAT, taxable + exempt + VAT (+ round-off) = grand total.
 *
 * When prices include VAT (shelf/MRP prices) the VAT-exclusive rate is derived
 * per unit, and the few paisa between the tag prices and taxable + VAT go to the
 * round-off line when rounding to the rupee is on.
 *
 * Arithmetic is exact decimal throughout; floats are never used.
 * See docs/design/08-tax-invoice.md, sections 8.5 and 8.6.
 */
final class VatCalculator
{
    public const RATE = '0.13';

    private const DIVISOR = '1.13';

    /**
     * @param  list<VatLine>  $lines
     * @param  string  $billDiscount  Discount on the whole bill, in the same basis as the prices.
     */
    public function calculate(
        array $lines,
        string $billDiscount = '0',
        bool $pricesIncludeVat = false,
        bool $roundToRupee = false,
    ): InvoiceTotals {
        if ($lines === []) {
            throw new InvalidArgumentException('A bill needs at least one line.');
        }

        $billDiscount = $this->money($billDiscount, 'Bill discount');

        $rates = [];
        $amounts = [];
        $lineDiscounts = [];

        foreach ($lines as $index => $line) {
            $quantity = BigDecimal::of($line->quantity);
            if (! $quantity->isPositive()) {
                throw new InvalidArgumentException('Line '.($index + 1).': quantity must be more than zero.');
            }

            $price = $this->money($line->unitPrice, 'Line '.($index + 1).' price', allowMorePrecision: true);

            $rates[$index] = $this->exclusive($price, $line->taxable, $pricesIncludeVat);
            $amounts[$index] = $rates[$index]->multipliedBy($quantity)->toScale(2, RoundingMode::HalfUp);
            $lineDiscounts[$index] = $this->lineDiscount($line, $amounts[$index], $pricesIncludeVat, $index);
        }

        $billShares = $this->billDiscountShares($lines, $amounts, $lineDiscounts, $billDiscount, $pricesIncludeVat);

        $calculated = [];
        foreach ($lines as $index => $line) {
            $calculated[$index] = new CalculatedLine($line, $rates[$index], $amounts[$index], $lineDiscounts[$index], $billShares[$index]);

            if ($calculated[$index]->net()->isNegative()) {
                throw new InvalidArgumentException('Line '.($index + 1).': discount is more than the line amount.');
            }
        }

        $zero = BigDecimal::zero()->toScale(2);
        $subtotal = $zero;
        $discount = $zero;
        $taxable = $zero;
        $exempt = $zero;

        foreach ($calculated as $line) {
            $subtotal = $subtotal->plus($line->amount);
            $discount = $discount->plus($line->discount());

            if ($line->input->taxable) {
                $taxable = $taxable->plus($line->net());
            } else {
                $exempt = $exempt->plus($line->net());
            }
        }

        $vat = $taxable->multipliedBy(self::RATE)->toScale(2, RoundingMode::HalfUp);
        $total = $taxable->plus($exempt)->plus($vat);
        $grand = $roundToRupee ? $total->toScale(0, RoundingMode::HalfUp)->toScale(2) : $total;

        return new InvoiceTotals(
            array_values($calculated),
            $subtotal,
            $discount,
            $taxable,
            $exempt,
            $vat,
            $grand->minus($total),
            $grand,
        );
    }

    /**
     * VAT for a taxable amount, rounded to paisa.
     */
    public static function vatOn(BigDecimal $taxable): BigDecimal
    {
        return $taxable->multipliedBy(self::RATE)->toScale(2, RoundingMode::HalfUp);
    }

    private function exclusive(BigDecimal $amount, bool $taxable, bool $pricesIncludeVat): BigDecimal
    {
        return $taxable && $pricesIncludeVat
            ? $amount->dividedBy(self::DIVISOR, 2, RoundingMode::HalfUp)
            : $amount->toScale(2, RoundingMode::HalfUp);
    }

    private function lineDiscount(VatLine $line, BigDecimal $amount, bool $pricesIncludeVat, int $index): BigDecimal
    {
        if ($line->discountPercent !== null && $line->discountAmount !== null) {
            throw new InvalidArgumentException('Line '.($index + 1).': give a discount percentage or an amount, not both.');
        }

        if ($line->discountPercent !== null) {
            $percent = BigDecimal::of($line->discountPercent);
            if ($percent->isNegative() || $percent->isGreaterThan(100)) {
                throw new InvalidArgumentException('Line '.($index + 1).': discount percentage must be between 0 and 100.');
            }

            return $amount->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp);
        }

        if ($line->discountAmount !== null) {
            $entered = $this->money($line->discountAmount, 'Line '.($index + 1).' discount');

            return $this->exclusive($entered, $line->taxable, $pricesIncludeVat);
        }

        return BigDecimal::zero()->toScale(2);
    }

    /**
     * The bill discount is split across lines in proportion to what is left of
     * each line after its own discount, in the basis it was entered in, and each
     * share is then converted to the VAT-exclusive basis of its line.
     *
     * @param  list<VatLine>  $lines
     * @param  array<int, BigDecimal>  $amounts
     * @param  array<int, BigDecimal>  $lineDiscounts
     * @return array<int, BigDecimal>
     */
    private function billDiscountShares(array $lines, array $amounts, array $lineDiscounts, BigDecimal $billDiscount, bool $pricesIncludeVat): array
    {
        $weights = [];
        foreach ($lines as $index => $line) {
            $remaining = $amounts[$index]->minus($lineDiscounts[$index]);
            if ($remaining->isNegative()) {
                $remaining = BigDecimal::zero();
            }

            // Back to the entry basis, so a VAT-inclusive discount is shared out
            // in proportion to VAT-inclusive values.
            $weights[$index] = $line->taxable && $pricesIncludeVat
                ? $remaining->multipliedBy(self::DIVISOR)
                : $remaining;
        }

        $shares = Allocation::largestRemainder($billDiscount, array_values($weights));

        $converted = [];
        foreach (array_keys($lines) as $position => $index) {
            $converted[$index] = $this->exclusive($shares[$position], $lines[$index]->taxable, $pricesIncludeVat);
        }

        return $converted;
    }

    private function money(string $value, string $label, bool $allowMorePrecision = false): BigDecimal
    {
        $amount = BigDecimal::of($value);

        if ($amount->isNegative()) {
            throw new InvalidArgumentException("{$label} cannot be negative.");
        }

        return $allowMorePrecision ? $amount : $amount->toScale(2, RoundingMode::HalfUp);
    }
}
