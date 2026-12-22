<?php

namespace App\Domain\Platform;

use App\Models\FiscalYear;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Nutandc\NepaliDateConverter\DateConverter;
use Nutandc\NepaliDateConverter\ValueObjects\NepaliDate;
use Throwable;

/**
 * Nepali fiscal calendar: a fiscal year runs from Shrawan 1 (BS month 4) to the
 * last day of Ashadh, roughly mid-July to mid-July. FY 2083/84 is
 * 2026-07-17 to 2027-07-16.
 */
final class FiscalCalendar
{
    private const SHRAWAN = 4;

    public function __construct(private readonly DateConverter $converter) {}

    /**
     * The fiscal year containing a date, created on first use.
     */
    public function fiscalYearFor(DateTimeInterface|string $date): FiscalYear
    {
        $bounds = $this->bounds($date);

        return FiscalYear::query()->createOrFirst(
            ['name' => $bounds['name']],
            [
                'start_date' => $bounds['start_date'],
                'end_date' => $bounds['end_date'],
                'status' => 'open',
            ],
        );
    }

    /**
     * Name and AD start/end of the fiscal year containing a date, without
     * touching the database.
     *
     * @return array{name: string, start_date: string, end_date: string}
     */
    public function bounds(DateTimeInterface|string $date): array
    {
        $bs = $this->toBs($date);

        $startYear = $bs->month >= self::SHRAWAN ? $bs->year : $bs->year - 1;

        $start = $this->converter->toEnglish($startYear, self::SHRAWAN, 1)->toDateTimeImmutable();
        $nextStart = $this->converter->toEnglish($startYear + 1, self::SHRAWAN, 1)->toDateTimeImmutable();

        return [
            'name' => $startYear.'/'.substr((string) ($startYear + 1), -2),
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $nextStart->modify('-1 day')->format('Y-m-d'),
        ];
    }

    /**
     * BS year and month of a date as "YYYY-MM", e.g. "2083-08" for Mangsir 2083.
     * Used to group VAT and monthly reports by Nepali month.
     */
    public function periodBs(DateTimeInterface|string $date): string
    {
        $bs = $this->toBs($date);

        return sprintf('%04d-%02d', $bs->year, $bs->month);
    }

    private function toBs(DateTimeInterface|string $date): NepaliDate
    {
        $date = is_string($date) ? CarbonImmutable::parse($date) : $date;

        try {
            return $this->converter->toNepaliFromDateTime($date);
        } catch (Throwable $e) {
            throw new InvalidArgumentException(
                "Cannot place {$date->format('Y-m-d')} in a Nepali fiscal year: outside the supported calendar range.",
                previous: $e,
            );
        }
    }
}
