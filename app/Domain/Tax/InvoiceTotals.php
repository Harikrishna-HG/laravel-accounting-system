<?php

namespace App\Domain\Tax;

use Brick\Math\BigDecimal;

final class InvoiceTotals
{
    /**
     * @param  list<CalculatedLine>  $lines
     */
    public function __construct(
        public readonly array $lines,
        public readonly BigDecimal $subtotal,
        public readonly BigDecimal $discount,
        public readonly BigDecimal $taxable,
        public readonly BigDecimal $exempt,
        public readonly BigDecimal $vat,
        public readonly BigDecimal $roundOff,
        public readonly BigDecimal $grandTotal,
    ) {}

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'subtotal' => (string) $this->subtotal,
            'discount' => (string) $this->discount,
            'taxable' => (string) $this->taxable,
            'exempt' => (string) $this->exempt,
            'vat' => (string) $this->vat,
            'round_off' => (string) $this->roundOff,
            'grand_total' => (string) $this->grandTotal,
        ];
    }
}
