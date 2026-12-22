<?php

use App\Domain\Tax\Allocation;
use App\Domain\Tax\VatCalculator;
use App\Domain\Tax\VatLine;
use Brick\Math\BigDecimal;

// The two worked examples in docs/design/08-tax-invoice.md, section 8.6.

it('reproduces worked example 1: VAT-inclusive tags with a line discount', function () {
    $totals = (new VatCalculator)->calculate([
        new VatLine(quantity: '1', unitPrice: '2260', discountPercent: '10'),
        new VatLine(quantity: '1', unitPrice: '3390'),
    ], pricesIncludeVat: true, roundToRupee: true);

    expect((string) $totals->lines[0]->rate)->toBe('2000.00')
        ->and((string) $totals->lines[1]->rate)->toBe('3000.00')
        ->and((string) $totals->lines[0]->discount())->toBe('200.00')
        ->and($totals->toArray())->toBe([
            'subtotal' => '5000.00',
            'discount' => '200.00',
            'taxable' => '4800.00',
            'exempt' => '0.00',
            'vat' => '624.00',
            'round_off' => '0.00',
            'grand_total' => '5424.00',
        ]);
});

it('reproduces worked example 2: a rate that does not divide evenly, with a bill discount and round-off', function () {
    $totals = (new VatCalculator)->calculate([
        new VatLine(quantity: '3', unitPrice: '999'),
    ], billDiscount: '100', pricesIncludeVat: true, roundToRupee: true);

    expect((string) $totals->lines[0]->rate)->toBe('884.07')
        ->and((string) $totals->lines[0]->amount)->toBe('2652.21')
        ->and($totals->toArray())->toBe([
            'subtotal' => '2652.21',
            'discount' => '88.50',
            'taxable' => '2563.71',
            'exempt' => '0.00',
            'vat' => '333.28',
            'round_off' => '0.01',
            'grand_total' => '2897.00',
        ]);
});

it('keeps every printed figure checkable by hand', function (string $mrp, string $quantity, string $billDiscount) {
    $totals = (new VatCalculator)->calculate(
        [new VatLine(quantity: $quantity, unitPrice: $mrp)],
        billDiscount: $billDiscount,
        pricesIncludeVat: true,
        roundToRupee: true,
    );

    $line = $totals->lines[0];

    expect((string) $line->rate->multipliedBy($quantity)->toScale(2))->toBe((string) $line->amount)
        ->and((string) $totals->subtotal->minus($totals->discount))->toBe((string) $totals->taxable)
        ->and((string) VatCalculator::vatOn($totals->taxable))->toBe((string) $totals->vat)
        ->and($totals->roundOff->abs()->isLessThan('0.50'))->toBeTrue()
        ->and((string) $totals->grandTotal)->toEndWith('.00');
})->with([
    ['999', '7', '0'],
    ['1499', '2', '150'],
    ['250', '13', '37'],
    ['4599', '1', '599'],
]);

it('handles VAT-exclusive prices the way the back-office invoice form enters them', function () {
    $totals = (new VatCalculator)->calculate([
        new VatLine(quantity: '2', unitPrice: '500'),
        new VatLine(quantity: '1', unitPrice: '250.50'),
    ], billDiscount: '50');

    expect($totals->toArray())->toBe([
        'subtotal' => '1250.50',
        'discount' => '50.00',
        'taxable' => '1200.50',
        'exempt' => '0.00',
        'vat' => '156.07',
        'round_off' => '0.00',
        'grand_total' => '1356.57',
    ]);
});

it('charges no VAT on exempt lines and keeps them out of the taxable amount', function () {
    $totals = (new VatCalculator)->calculate([
        new VatLine(quantity: '1', unitPrice: '1130'),
        new VatLine(quantity: '2', unitPrice: '100', taxable: false),
    ], pricesIncludeVat: true);

    expect((string) $totals->taxable)->toBe('1000.00')
        ->and((string) $totals->exempt)->toBe('200.00')
        ->and((string) $totals->vat)->toBe('130.00')
        ->and((string) $totals->grandTotal)->toBe('1330.00');
});

it('converts a VAT-inclusive line discount amount to the exclusive basis', function () {
    $totals = (new VatCalculator)->calculate([
        new VatLine(quantity: '1', unitPrice: '2260', discountAmount: '226'),
    ], pricesIncludeVat: true, roundToRupee: true);

    expect((string) $totals->discount)->toBe('200.00')
        ->and((string) $totals->grandTotal)->toBe('2034.00');
});

it('rejects a discount larger than the bill', function () {
    (new VatCalculator)->calculate([new VatLine(quantity: '1', unitPrice: '100')], billDiscount: '100.01');
})->throws(InvalidArgumentException::class);

it('rejects a line discount larger than the line', function () {
    (new VatCalculator)->calculate([new VatLine(quantity: '1', unitPrice: '100', discountAmount: '150')]);
})->throws(InvalidArgumentException::class);

it('rejects zero quantities and negative prices', function (VatLine $line) {
    (new VatCalculator)->calculate([$line]);
})->with([
    'zero quantity' => [new VatLine(quantity: '0', unitPrice: '100')],
    'negative price' => [new VatLine(quantity: '1', unitPrice: '-1')],
])->throws(InvalidArgumentException::class);

it('splits an amount so the parts add up exactly', function () {
    $parts = Allocation::largestRemainder(BigDecimal::of('100.00'), [
        BigDecimal::of('1'), BigDecimal::of('1'), BigDecimal::of('1'),
    ]);

    expect(array_map('strval', $parts))->toBe(['33.34', '33.33', '33.33'])
        ->and((string) BigDecimal::sum(...$parts))->toBe('100.00');
});
