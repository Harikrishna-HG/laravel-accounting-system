<?php

namespace App\Domain\Tax;

/**
 * One line of a bill as entered: quantity, unit price and any line discount.
 *
 * Prices and discount amounts are in the same basis as the bill: VAT-inclusive
 * when the calculator is told prices include VAT (shelf/MRP prices), otherwise
 * VAT-exclusive. Values are decimal strings, never floats.
 */
final class VatLine
{
    public function __construct(
        public readonly string $quantity,
        public readonly string $unitPrice,
        public readonly bool $taxable = true,
        public readonly ?string $discountPercent = null,
        public readonly ?string $discountAmount = null,
    ) {}
}
