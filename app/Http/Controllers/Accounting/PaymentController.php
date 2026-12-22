<?php

namespace App\Http\Controllers\Accounting;

use App\Domain\Accounting\DocumentPostings;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    /**
     * Fields whose change alters the ledger entry of a payment.
     */
    private const POSTED_FIELDS = ['type', 'amount', 'payment_method', 'payment_date', 'invoice_id', 'client_id', 'supplier_id'];

    public function __construct(private readonly DocumentPostings $postings) {}

    public function index(Request $request)
    {
        $query = Payment::with('invoice');
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('payment_number', 'like', "%{$s}%")
                    ->orWhere('reference', 'like', "%{$s}%");
            });
        }
        $payments = $query->latest()->paginate(10);

        return view('accounting.payments.index', compact('payments'));
    }

    public function create()
    {
        $invoices = Invoice::whereIn('status', ['unpaid', 'partial'])
            ->orderBy('invoice_number')
            ->get(['id', 'invoice_number', 'client_name', 'due_amount']);
        $clients = Client::active()->orderBy('name')->get();

        return view('accounting.payments.create', compact('invoices', 'clients'));
    }

    public function show(Payment $payment)
    {
        $payment->load('invoice', 'client');

        return view('accounting.payments.show', compact('payment'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'invoice_id' => 'nullable|exists:invoices,id',
            'client_id' => 'nullable|exists:clients,id',
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
            'payment_method' => 'nullable|string|max:50',
            'reference' => 'nullable|string|max:255',
            'payment_date' => 'required|date',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated) {
            $payment = Payment::create([
                'payment_number' => Payment::generatePaymentNumber(),
                'invoice_id' => $validated['invoice_id'] ?? null,
                'client_id' => $validated['client_id'] ?? null,
                'type' => 'incoming',
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'payment_date' => $validated['payment_date'],
                'notes' => $validated['notes'] ?? null,
            ]);

            $this->applyPaymentToInvoice($validated['invoice_id'] ?? null, $validated['amount']);
            $this->adjustClientBalanceFromPayment($validated['invoice_id'] ?? null, $validated['amount'], 'decrement');

            $this->postings->payment($payment);
        });

        return redirect()->route('accounting.payments.index')
            ->with('success', 'Payment recorded successfully.');
    }

    public function edit(Payment $payment)
    {
        $invoices = Invoice::query()
            ->where(function ($q) use ($payment) {
                $q->whereIn('status', ['unpaid', 'partial'])
                    ->orWhere('id', $payment->invoice_id);
            })
            ->orderBy('invoice_number')
            ->get(['id', 'invoice_number', 'client_name']);
        $clients = Client::active()->orderBy('name')->get();

        return view('accounting.payments.edit', compact('payment', 'invoices', 'clients'));
    }

    public function update(Request $request, Payment $payment)
    {
        $validated = $request->validate([
            'invoice_id' => 'nullable|exists:invoices,id',
            'client_id' => 'nullable|exists:clients,id',
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
            'payment_method' => 'nullable|string|max:50',
            'reference' => 'nullable|string|max:255',
            'payment_date' => 'required|date',
            'notes' => 'nullable|string',
        ]);

        $oldInvoiceId = $payment->invoice_id;
        $oldAmount = $payment->amount;

        DB::transaction(function () use ($validated, $payment, $oldInvoiceId, $oldAmount) {
            $payment->update($validated);

            // Reverse old payment effect
            $this->applyPaymentToInvoice($oldInvoiceId, (string) BigDecimal::of($oldAmount)->negated());
            $this->adjustClientBalanceFromPayment($oldInvoiceId, $oldAmount, 'increment');

            // Apply new payment effect
            $this->applyPaymentToInvoice($validated['invoice_id'] ?? null, $validated['amount']);
            $this->adjustClientBalanceFromPayment($validated['invoice_id'] ?? null, $validated['amount'], 'decrement');

            // A posted journal never changes: cancel the old entry and post the
            // payment as it now stands.
            if ($payment->wasChanged(self::POSTED_FIELDS) || ! $this->postings->isPosted($payment)) {
                $this->postings->reverse($payment, 'payment edited');
                $this->postings->payment($payment->refresh());
            }
        });

        return redirect()->route('accounting.payments.index')
            ->with('success', 'Payment updated successfully.');
    }

    public function destroy(Payment $payment)
    {
        DB::transaction(function () use ($payment) {
            $invoiceId = $payment->invoice_id;
            $amount = $payment->amount;

            // Reverse payment effect
            $this->applyPaymentToInvoice($invoiceId, (string) BigDecimal::of($amount)->negated());
            $this->adjustClientBalanceFromPayment($invoiceId, $amount, 'increment');

            // The ledger keeps the original entry and records its reversal.
            $this->postings->reverse($payment, 'payment deleted');

            $payment->delete();
        });

        return redirect()->route('accounting.payments.index')
            ->with('success', 'Payment deleted successfully.');
    }

    private function applyPaymentToInvoice(?int $invoiceId, float|string $amount): void
    {
        if (! $invoiceId || BigDecimal::of($amount)->isZero()) {
            return;
        }

        $invoice = Invoice::find($invoiceId);
        if (! $invoice) {
            return;
        }

        $newPaid = BigDecimal::of($invoice->paid_amount)->plus($amount);
        if ($newPaid->isNegative()) {
            $newPaid = BigDecimal::zero();
        }

        // Only settlement columns change; the issued invoice itself cannot.
        $invoice->update(['paid_amount' => (string) $newPaid->toScale(2)]);
        $invoice->settle();
    }

    private function adjustClientBalanceFromPayment(?int $invoiceId, float $amount, string $operation): void
    {
        if (! $invoiceId || $amount == 0) {
            return;
        }

        $invoice = Invoice::find($invoiceId);
        if (! $invoice || ! $invoice->client_id) {
            return;
        }

        $client = Client::find($invoice->client_id);
        if (! $client) {
            return;
        }

        if ($operation === 'increment') {
            $client->increment('balance', $amount);
        } else {
            $client->decrement('balance', $amount);
        }
    }
}
