<?php

namespace App\Domain\Accounting;

use App\Domain\Platform\FiscalCalendar;
use App\Domain\Platform\SequenceAllocator;
use App\Models\Account;
use App\Models\JournalEntry;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * The only way money enters the books: writes one balanced journal entry.
 *
 * Lines are inserted while the entry is unposted; setting posted_at then makes
 * the database check that debits equal credits and lock the entry and its lines
 * for good. A mistake is corrected with reverse(), never by editing.
 *
 * A line is ['account' => code, 'debit' => amount, 'credit' => amount,
 * 'party' => Client|Supplier|null, 'memo' => ?string]. Zero lines are dropped.
 */
final class PostingService
{
    /** @var array<string, int> */
    private array $accountIds = [];

    public function __construct(
        private readonly FiscalCalendar $calendar,
        private readonly SequenceAllocator $sequences,
    ) {}

    public function post(
        string $voucherType,
        DateTimeInterface|string $date,
        string $narration,
        array $lines,
        ?Model $source = null,
    ): JournalEntry {
        $lines = array_map(fn (array $line) => $line + [
            'party_type' => isset($line['party']) ? $line['party']->getMorphClass() : null,
            'party_id' => isset($line['party']) ? $line['party']->getKey() : null,
        ], $lines);

        return $this->write($voucherType, $date, $narration, $lines, $source?->getMorphClass(), $source?->getKey(), null);
    }

    /**
     * Post the mirror image of an entry, cancelling its effect. The reversal is
     * dated like the original, so reports for that date show the corrected
     * position; both entries stay on record. An entry can be reversed only once.
     */
    public function reverse(JournalEntry $entry, string $reason): JournalEntry
    {
        if ($entry->reversal_of !== null) {
            throw new LogicException("Journal entry {$entry->voucher_number} is itself a reversal.");
        }

        if (JournalEntry::where('reversal_of', $entry->id)->exists()) {
            throw new LogicException("Journal entry {$entry->voucher_number} has already been reversed.");
        }

        $lines = $entry->lines()->with('account')->get()->map(fn ($line) => [
            'account' => $line->account->code,
            'debit' => $line->credit,
            'credit' => $line->debit,
            'party_type' => $line->party_type,
            'party_id' => $line->party_id,
            'memo' => $line->memo,
        ])->all();

        return $this->write(
            'reversal',
            $entry->entry_date,
            "Reversal of {$entry->voucher_number}: {$reason}",
            $lines,
            $entry->source_type,
            $entry->source_id,
            $entry,
        );
    }

    /**
     * The entry currently representing a document: posted for it, not itself a
     * reversal, and not yet reversed.
     */
    public function currentEntryFor(Model $source): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->whereNull('reversal_of')
            ->whereDoesntHave('reversal')
            ->latest('id')
            ->first();
    }

    private function write(
        string $voucherType,
        DateTimeInterface|string $date,
        string $narration,
        array $lines,
        ?string $sourceType,
        int|string|null $sourceId,
        ?JournalEntry $reverses,
    ): JournalEntry {
        $lines = $this->normalise($lines);

        return DB::transaction(function () use ($voucherType, $date, $narration, $lines, $sourceType, $sourceId, $reverses) {
            $fiscalYear = $this->calendar->fiscalYearFor($date);

            $entry = JournalEntry::create([
                'voucher_number' => $this->sequences->next('journal', config('accounting.numbering.journal_series'), $fiscalYear),
                'fiscal_year_id' => $fiscalYear->id,
                'voucher_type' => $voucherType,
                'entry_date' => $date,
                'period_bs' => $this->calendar->periodBs($date),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'narration' => mb_substr($narration, 0, 500),
                'reversal_of' => $reverses?->id,
                'posted_by' => Auth::id(),
            ]);

            foreach ($lines as $line) {
                $entry->lines()->create([
                    'account_id' => $this->accountId($line['account']),
                    'debit' => (string) $line['debit'],
                    'credit' => (string) $line['credit'],
                    'party_type' => $line['party_type'],
                    'party_id' => $line['party_id'],
                    'memo' => $line['memo'],
                ]);
            }

            // The database checks the balance at this point and locks the entry.
            $entry->forceFill(['posted_at' => now()])->save();

            return $entry->load('lines');
        });
    }

    /**
     * @return list<array{account: string, debit: BigDecimal, credit: BigDecimal, party_type: ?string, party_id: int|string|null, memo: ?string}>
     */
    private function normalise(array $lines): array
    {
        $normalised = [];
        $debits = BigDecimal::zero();
        $credits = BigDecimal::zero();

        foreach (array_values($lines) as $index => $line) {
            $debit = $this->amount($line['debit'] ?? null, $index);
            $credit = $this->amount($line['credit'] ?? null, $index);

            if ($debit->isZero() && $credit->isZero()) {
                continue; // e.g. the VAT line of a non-VAT invoice
            }

            if ($debit->isPositive() && $credit->isPositive()) {
                throw new InvalidArgumentException("Journal line {$index} has both a debit and a credit.");
            }

            $normalised[] = [
                'account' => $line['account'],
                'debit' => $debit,
                'credit' => $credit,
                'party_type' => $line['party_type'] ?? null,
                'party_id' => $line['party_id'] ?? null,
                'memo' => $line['memo'] ?? null,
            ];

            $debits = $debits->plus($debit);
            $credits = $credits->plus($credit);
        }

        if (count($normalised) < 2) {
            throw new InvalidArgumentException('A journal entry needs at least two non-zero lines.');
        }

        if (! $debits->isEqualTo($credits)) {
            throw new InvalidArgumentException("Journal entry does not balance: debits {$debits}, credits {$credits}.");
        }

        return $normalised;
    }

    private function amount(BigDecimal|string|int|null $value, int $index): BigDecimal
    {
        $amount = BigDecimal::of($value ?? '0');

        if ($amount->isNegative()) {
            throw new InvalidArgumentException("Journal line {$index} has a negative amount.");
        }

        try {
            return $amount->toScale(2, RoundingMode::Unnecessary);
        } catch (RoundingNecessaryException) {
            throw new InvalidArgumentException("Journal line {$index} has an amount finer than one paisa: {$amount}.");
        }
    }

    private function accountId(string $code): int
    {
        return $this->accountIds[$code] ??= Account::where('code', $code)->where('is_group', false)->value('id')
            ?? throw new InvalidArgumentException("No postable account with code {$code}.");
    }
}
