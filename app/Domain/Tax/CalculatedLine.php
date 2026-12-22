<?php

namespace App\Domain\Tax;

use Brick\Math\BigDecimal;

/**
 * A bill line after calculation. Every figure is VAT-exclusive and rounded to
 * paisa, so rate × quantity = amount holds on the printed invoice.
 */
final class CalculatedLine
{
    public function __construct(
        public readonly VatLine $input,
        public readonly BigDecimal $rate,
        public readonly BigDecimal $amount,
        public readonly BigDecimal $lineDiscount,
        public readonly BigDecimal $billDiscountShare,
    ) {}

    public function discount(): BigDecimal
    {
        return $this->lineDiscount->plus($this->billDiscountShare);
    }

    public function net(): BigDecimal
    {
        return $this->amount->minus($this->discount());
    }
}
