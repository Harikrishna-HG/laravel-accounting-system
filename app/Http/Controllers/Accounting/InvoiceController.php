<?php

namespace App\Http\Controllers\Accounting;

use App\Domain\Sales\IssueInvoice;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Issued invoices are tax documents: they can be created, viewed and printed,
 * never edited or deleted. Corrections go through CreditNoteController.
 */
class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $query = Invoice::query();
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhere('client_name', 'like', "%{$s}%");
            });
        }
        $invoices = $query->latest()->paginate(10);

        return view('accounting.invoices.index', compact('invoices'));
    }

    public function create()
    {
        $clients = Client::active()->orderBy('name')->get();
        $products = Product::active()->orderBy('name')->get();

        return view('accounting.invoices.create', compact('clients', 'products'));
    }

    public function store(Request $request, IssueInvoice $issueInvoice)
    {
        $validated = $request->validate([
            'client_id' => 'nullable|exists:clients,id',
            'client_name' => 'required_without:client_id|string|max:255',
            'client_phone' => 'nullable|string|max:50',
            'client_address' => 'nullable|string',
            'client_pan' => 'nullable|string|max:50',
            'invoice_date' => 'required|date',
            'due_date' => 'nullable|date',
            'discount' => 'nullable|numeric|min:0|decimal:0,2',
            'tax_type' => 'nullable|in:none,vat',
            'notes' => 'nullable|string',
            'payment_method' => 'nullable|string|max:50',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.product_name' => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0|decimal:0,2',
        ]);

        $validated['client_name'] ??= Client::find($validated['client_id'])?->name;

        try {
            $invoice = $issueInvoice->handle($validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['discount' => $e->getMessage()]);
        }

        return redirect()->route('accounting.invoices.index')
            ->with('success', "Invoice {$invoice->invoice_number} created successfully.");
    }

    public function show(Invoice $invoice)
    {
        $invoice->load('items.creditNoteItems', 'payments', 'creditNotes', 'fiscalYear');

        return view('accounting.invoices.show', compact('invoice'));
    }

    public function print(Invoice $invoice)
    {
        $invoice->load('items', 'fiscalYear');

        $pdf = Pdf::loadView('accounting.invoices.pdf', [
            'invoice' => $invoice,
            'business' => config('accounting.business'),
        ])->setPaper('a4');

        $this->registerInvoiceFonts($pdf);

        // Numbers restart each fiscal year, so the fiscal year keeps filenames unique.
        $fiscalYear = str_replace('/', '-', (string) $invoice->fiscalYear?->name);

        return $pdf->download(ltrim("{$fiscalYear}_{$invoice->invoice_number}.pdf", '_'));
    }

    /**
     * Register the bundled Mukta font (Devanagari + Latin) with dompdf so the
     * Nepali date and names render instead of blank boxes.
     */
    private function registerInvoiceFonts(DomPdf $pdf): void
    {
        $dompdf = $pdf->getDomPDF();

        // dompdf writes its generated font metrics here; make sure the
        // directory exists on a fresh deployment before registering fonts.
        $fontDir = $dompdf->getOptions()->getFontDir();
        if (! is_dir($fontDir)) {
            mkdir($fontDir, 0775, true);
        }

        $metrics = $dompdf->getFontMetrics();
        $family = config('accounting.fonts.family');

        $metrics->registerFont(
            ['family' => $family, 'style' => 'normal', 'weight' => 'normal'],
            config('accounting.fonts.regular')
        );

        $metrics->registerFont(
            ['family' => $family, 'style' => 'normal', 'weight' => 'bold'],
            config('accounting.fonts.bold')
        );
    }
}
