<?php

use App\Domain\Platform\FiscalCalendar;
use Nutandc\NepaliDateConverter\DateConverter;

function fiscalCalendar(): FiscalCalendar
{
    return new FiscalCalendar(new DateConverter);
}

it('places a date in the Nepali fiscal year that contains it', function (string $date, string $name, string $start, string $end) {
    expect(fiscalCalendar()->bounds($date))->toBe([
        'name' => $name,
        'start_date' => $start,
        'end_date' => $end,
    ]);
})->with([
    'mid-year' => ['2026-12-05', '2083/84', '2026-07-17', '2027-07-16'],
    'Shrawan 1' => ['2026-07-17', '2083/84', '2026-07-17', '2027-07-16'],
    'last day of Ashadh' => ['2026-07-16', '2082/83', '2025-07-16', '2026-07-16'],
    'Baisakh, before Shrawan' => ['2027-04-20', '2083/84', '2026-07-17', '2027-07-16'],
    'next year' => ['2027-07-17', '2084/85', '2027-07-17', '2028-07-15'],
]);

it('names the BS month a date falls in', function () {
    expect(fiscalCalendar()->periodBs('2026-12-05'))->toBe('2083-08')
        ->and(fiscalCalendar()->periodBs('2027-07-17'))->toBe('2084-04');
});

it('refuses dates outside the calendar it knows', function () {
    fiscalCalendar()->bounds('1900-01-01');
})->throws(InvalidArgumentException::class);
