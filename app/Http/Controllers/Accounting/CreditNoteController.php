<?php

namespace App\Http\Controllers\Accounting;

use App\Domain\Sales\IssueCreditNote;
use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\Invoice;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Credit notes correct issued invoices (returns, price reductions). Like
 * invoices they can be issued and viewed, never edited or deleted.
 */
class CreditNoteController extends Controller
{
    public function index(Request $request)
    {
        $query = CreditNote::with('invoice');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('credit_note_number', 'like', "%{$s}%")
                    ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$s}%")
                        ->orWhere('client_name', 'like', "%{$s}%"));
            });
        }

        $creditNotes = $query->latest('id')->paginate(10);

        return view('accounting.credit_notes.index', compact('creditNotes'));
    }

    public function create(Invoice $invoice)
    {
        $invoice->load('items.creditNoteItems', 'fiscalYear');

        if (! $invoice->canBeCredited()) {
            return redirect()->route('accounting.invoices.show', $invoice)
                ->with('error', 'Everything on this invoice has already been credited.');
        }

        return view('accounting.credit_notes.create', compact('invoice'));
    }

    public function store(Request $request, Invoice $invoice, IssueCreditNote $issueCreditNote)
    {
        $validated = $request->validate([
            'credit_note_date' => 'required|date',
            'reason' => 'required|string|max:255',
            'quantities' => 'required|array',
            'quantities.*' => 'nullable|integer|min:0',
        ]);

        try {
            $note = $issueCreditNote->handle(
                $invoice,
                $validated['quantities'],
                $validated['reason'],
                $validated['credit_note_date'],
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['quantities' => $e->getMessage()]);
        }

        return redirect()->route('accounting.credit-notes.show', $note)
            ->with('success', "Credit note {$note->credit_note_number} issued against invoice {$invoice->invoice_number}.");
    }

    public function show(CreditNote $creditNote)
    {
        $creditNote->load('items', 'invoice', 'fiscalYear', 'creator');

        return view('accounting.credit_notes.show', compact('creditNote'));
    }
}
