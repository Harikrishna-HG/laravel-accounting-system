<?php

use App\Domain\Platform\FiscalCalendar;
use App\Domain\Platform\SequenceAllocator;
use App\Models\FiscalYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('refuses to hand out a number outside a transaction', function () {
    // RefreshDatabase wraps every test in a transaction; leave it so the
    // allocator really runs outside one. Nothing below writes to the database.
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    app(SequenceAllocator::class)->next('sales_invoice', 'INV', new FiscalYear(['name' => '2083/84']));
})->throws(LogicException::class);

it('hands out consecutive numbers per series and fiscal year', function () {
    $calendar = app(FiscalCalendar::class);
    $sequences = app(SequenceAllocator::class);
    $thisYear = $calendar->fiscalYearFor('2026-12-05');
    $nextYear = $calendar->fiscalYearFor('2027-08-01');

    $numbers = DB::transaction(fn () => [
        $sequences->next('sales_invoice', 'INV', $thisYear),
        $sequences->next('sales_invoice', 'INV', $thisYear),
        $sequences->next('credit_note', 'CN', $thisYear),
        $sequences->next('sales_invoice', 'INV', $thisYear),
        $sequences->next('sales_invoice', 'INV', $nextYear),
    ]);

    expect($numbers)->toBe(['INV-000001', 'INV-000002', 'CN-000001', 'INV-000003', 'INV-000001']);
});

it('gives the number back when the document fails to save', function () {
    $year = app(FiscalCalendar::class)->fiscalYearFor('2026-12-05');
    $sequences = app(SequenceAllocator::class);

    try {
        DB::transaction(function () use ($sequences, $year) {
            $sequences->next('sales_invoice', 'INV', $year);
            throw new RuntimeException('Saving the invoice failed');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect(DB::transaction(fn () => $sequences->next('sales_invoice', 'INV', $year)))->toBe('INV-000001');
});

it('creates each fiscal year once, with its AD dates', function () {
    $calendar = app(FiscalCalendar::class);

    $calendar->fiscalYearFor('2026-07-17');
    $calendar->fiscalYearFor('2026-12-05');
    $year = $calendar->fiscalYearFor('2027-07-16');

    expect(FiscalYear::count())->toBe(1)
        ->and($year->name)->toBe('2083/84')
        ->and($year->start_date->toDateString())->toBe('2026-07-17')
        ->and($year->end_date->toDateString())->toBe('2027-07-16')
        ->and($year->isOpen())->toBeTrue();
});
