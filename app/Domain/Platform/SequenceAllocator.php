<?php

namespace App\Domain\Platform;

use App\Models\FiscalYear;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gap-free, collision-free document numbers: one counter per document type,
 * series and fiscal year, e.g. INV-000001, INV-000002, … restarting at 1 on
 * Shrawan 1.
 *
 * The counter row is locked (SELECT … FOR UPDATE) for the rest of the caller's
 * transaction, so two cashiers saving at the same moment queue for it instead of
 * reading the same "last number". Because the number is taken inside the same
 * transaction that saves the document, a failed save rolls the counter back too.
 */
final class SequenceAllocator
{
    public function next(string $docType, string $series, FiscalYear $fiscalYear, int $padding = 6): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Allocate document numbers inside the transaction that saves the document; '
                .'otherwise a failed save would leave a gap in the series.'
            );
        }

        $key = [
            'doc_type' => $docType,
            'series' => $series,
            'fiscal_year_id' => $fiscalYear->getKey(),
        ];

        $row = $this->lockedRow($key);

        if ($row === null) {
            // First document of this series in this fiscal year. Only this path
            // inserts, so the steady state never takes the duplicate-key locks that
            // INSERT IGNORE would.
            DB::table('document_sequences')->insertOrIgnore($key + [
                'next_number' => 1,
                'padding' => $padding,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = $this->lockedRow($key);
        }

        DB::table('document_sequences')
            ->where('id', $row->id)
            ->update(['next_number' => $row->next_number + 1, 'updated_at' => now()]);

        return $series.'-'.str_pad((string) $row->next_number, (int) $row->padding, '0', STR_PAD_LEFT);
    }

    private function lockedRow(array $key): ?object
    {
        return DB::table('document_sequences')->where($key)->lockForUpdate()->first();
    }
}
