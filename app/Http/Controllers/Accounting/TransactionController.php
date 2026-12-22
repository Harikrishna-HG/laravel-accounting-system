<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The general ledger: every posted journal line, filterable by account and date.
 * (The route keeps its old "transactions" name so existing links still work.)
 */
class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'account_id' => 'nullable|integer|exists:accounts,id',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $base = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereNotNull('journal_entries.posted_at')
            ->select('journal_lines.*');

        if ($request->filled('account_id')) {
            $base->where('journal_lines.account_id', $request->account_id);
        }
        if ($request->filled('from')) {
            $base->where('journal_entries.entry_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $base->where('journal_entries.entry_date', '<=', $request->to);
        }

        // select() replaces the journal_lines.* column list; leaving it next to the
        // aggregates is rejected by PostgreSQL and by strict MySQL.
        $totals = (clone $base)->reorder()->select(DB::raw(
            'COALESCE(SUM(journal_lines.debit), 0) as debit, COALESCE(SUM(journal_lines.credit), 0) as credit'
        ))->first();

        $lines = $base->with(['entry', 'account'])
            ->orderByDesc('journal_entries.entry_date')
            ->orderByDesc('journal_entries.id')
            ->orderBy('journal_lines.id')
            ->paginate(25)
            ->withQueryString();

        $accounts = Account::where('is_group', false)->orderBy('code')->get();

        return view('accounting.transactions.index', [
            'lines' => $lines,
            'accounts' => $accounts,
            'selectedAccount' => $request->filled('account_id') ? $accounts->firstWhere('id', (int) $request->account_id) : null,
            'totalDebit' => $totals->debit,
            'totalCredit' => $totals->credit,
            'unposted' => $this->unpostedHistory(),
        ]);
    }

    /**
     * Documents saved before the double-entry ledger existed and not yet posted
     * by `php artisan accounting:post-history`.
     */
    private function unpostedHistory(): int
    {
        $count = 0;

        foreach ([Invoice::class, Payment::class, Expense::class] as $model) {
            $count += $model::query()
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                    ->from('journal_entries')
                    ->where('journal_entries.source_type', (new $model)->getMorphClass())
                    ->whereColumn('journal_entries.source_id', (new $model)->getTable().'.id'))
                ->count();
        }

        return $count;
    }
}
