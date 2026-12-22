<?php

namespace App\Http\Controllers\Accounting;

use App\Domain\Accounting\DocumentPostings;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpenseController extends Controller
{
    /**
     * Fields whose change alters the ledger entry of an expense.
     */
    private const POSTED_FIELDS = ['category', 'amount', 'expense_date', 'payment_method'];

    public function __construct(private readonly DocumentPostings $postings) {}

    public function index(Request $request)
    {
        $query = Expense::query();
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('expense_number', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%");
            });
        }
        $expenses = $query->latest()->paginate(10);
        $categories = Expense::select('category')->distinct()->pluck('category');

        return view('accounting.expenses.index', compact('expenses', 'categories'));
    }

    public function create()
    {
        $suppliers = Supplier::active()->orderBy('name')->get();

        return view('accounting.expenses.create', compact('suppliers'));
    }

    public function show(Expense $expense)
    {
        $expense->load('supplier');

        return view('accounting.expenses.show', compact('expense'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'category' => 'required|string|max:255',
            'description' => 'nullable|string',
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
            'expense_date' => 'required|date',
            'payment_method' => 'nullable|string|max:50',
            'reference' => 'nullable|string|max:255',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'notes' => 'nullable|string',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        $receiptPath = null;
        if ($request->hasFile('receipt')) {
            $receiptPath = $request->file('receipt')->store('expenses/receipts', 'public');
        }

        DB::transaction(function () use ($validated, $receiptPath) {
            $expense = Expense::create([
                'expense_number' => Expense::generateExpenseNumber(),
                'category' => $validated['category'],
                'description' => $validated['description'] ?? null,
                'amount' => $validated['amount'],
                'expense_date' => $validated['expense_date'],
                'payment_method' => $validated['payment_method'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'supplier_id' => $validated['supplier_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'receipt' => $receiptPath,
            ]);

            $this->postings->expense($expense);
        });

        return redirect()->route('accounting.expenses.index')
            ->with('success', 'Expense recorded successfully.');
    }

    public function edit(Expense $expense)
    {
        $suppliers = Supplier::active()->orderBy('name')->get();

        return view('accounting.expenses.edit', compact('expense', 'suppliers'));
    }

    public function update(Request $request, Expense $expense)
    {
        $validated = $request->validate([
            'category' => 'required|string|max:255',
            'description' => 'nullable|string',
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
            'expense_date' => 'required|date',
            'payment_method' => 'nullable|string|max:50',
            'reference' => 'nullable|string|max:255',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'notes' => 'nullable|string',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        if ($request->hasFile('receipt')) {
            $validated['receipt'] = $request->file('receipt')->store('expenses/receipts', 'public');
        }

        DB::transaction(function () use ($validated, $expense) {
            $expense->update($validated);

            // A posted journal never changes: cancel the old entry and post the
            // expense as it now stands.
            if ($expense->wasChanged(self::POSTED_FIELDS) || ! $this->postings->isPosted($expense)) {
                $this->postings->reverse($expense, 'expense edited');
                $this->postings->expense($expense);
            }
        });

        return redirect()->route('accounting.expenses.index')
            ->with('success', 'Expense updated successfully.');
    }

    public function destroy(Expense $expense)
    {
        DB::transaction(function () use ($expense) {
            // The ledger keeps the original entry and records its reversal.
            $this->postings->reverse($expense, 'expense deleted');

            $expense->delete();
        });

        return redirect()->route('accounting.expenses.index')
            ->with('success', 'Expense deleted successfully.');
    }
}
