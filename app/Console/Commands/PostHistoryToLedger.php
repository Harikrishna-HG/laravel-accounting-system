<?php

namespace App\Console\Commands;

use App\Domain\Accounting\DocumentPostings;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Posts documents saved before the double-entry ledger existed (live invoices,
 * payments and expenses with no journal entry). Run once after upgrading;
 * running it again posts nothing that is already posted.
 */
class PostHistoryToLedger extends Command
{
    protected $signature = 'accounting:post-history {--dry-run : Count what would be posted without posting it}';

    protected $description = 'Post invoices, payments and expenses from before the double-entry ledger into it';

    public function handle(DocumentPostings $postings): int
    {
        $plan = [
            'invoice' => [Invoice::class, 'invoice_date', fn (Invoice $i) => $postings->invoice($i)],
            'payment' => [Payment::class, 'payment_date', fn (Payment $p) => $postings->payment($p)],
            'expense' => [Expense::class, 'expense_date', fn (Expense $e) => $postings->expense($e)],
        ];

        $failures = 0;

        foreach ($plan as $label => [$model, $dateColumn, $post]) {
            $query = $this->unposted($model)->orderBy($dateColumn)->orderBy('id');
            $count = (clone $query)->count();

            if ($this->option('dry-run')) {
                $this->line("{$count} {$label}(s) would be posted.");

                continue;
            }

            // Loaded in date order so voucher numbers follow the documents' dates.
            // History in a business of this size fits comfortably in memory.
            $posted = 0;
            foreach ($query->get() as $document) {
                try {
                    DB::transaction(fn () => $post($document));
                    $posted++;
                } catch (Throwable $e) {
                    $failures++;
                    $this->error("Could not post {$label} #{$document->id}: {$e->getMessage()}");
                }
            }

            $this->info("Posted {$posted} of {$count} {$label}(s).");
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Live (not soft-deleted) documents that have no journal entry at all.
     */
    private function unposted(string $model): Builder
    {
        $instance = new $model;

        return $model::query()->whereNotExists(fn ($q) => $q->select(DB::raw(1))
            ->from((new JournalEntry)->getTable())
            ->where('source_type', $instance->getMorphClass())
            ->whereColumn('source_id', $instance->getTable().'.id'));
    }
}
