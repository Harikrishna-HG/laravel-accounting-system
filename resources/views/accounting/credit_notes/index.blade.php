@extends('layouts.dashboard')
@section('title', 'Credit Notes - Accounting')
@section('content')
<div class="dashboard-content">
    <div class="page-header">
        <div class="header-top">
            <div><h1 class="page-title">Credit Notes</h1><p class="page-subtitle">Sales returns and corrections to issued invoices. Issue one from the invoice it corrects.</p></div>
            <div class="header-actions">
                <a href="{{ route('accounting.invoices.index') }}" class="btn btn-secondary"><i class="fas fa-file-invoice"></i> Invoices</a>
            </div>
        </div>
    </div>
    <form method="GET" class="search-form">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Credit note, invoice number or customer" aria-label="Search credit notes">
        <button type="submit" class="btn btn-secondary"><i class="fas fa-search"></i> Search</button>
    </form>
    <div class="list-card">
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Credit Note#</th><th>Date</th><th>Invoice</th><th>Customer</th><th>Reason</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @forelse($creditNotes as $note)
                    <tr>
                        <td><a href="{{ route('accounting.credit-notes.show', $note) }}" class="doc-link">{{ $note->credit_note_number }}</a></td>
                        <td>{{ $note->credit_note_date->format('Y-m-d') }}</td>
                        <td><a href="{{ route('accounting.invoices.show', $note->invoice) }}" class="doc-link">{{ $note->invoice->invoice_number }}</a></td>
                        <td>{{ $note->invoice->client_name }}</td>
                        <td>{{ Str::limit($note->reason, 40) }}</td>
                        <td class="num">Rs. {{ number_format($note->total, 2) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" style="text-align:center;padding:40px;color:#6c757d;"><i class="fas fa-undo" style="font-size:var(--fs-3-6);display:block;margin-bottom:12px;color:#dee2e6;"></i>No credit notes yet. To issue one, open an invoice and choose "Return / Credit Note".</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination-wrapper">{{ $creditNotes->links() }}</div>
    </div>
</div>
<style>.dashboard-content{padding:30px}.page-header{margin-bottom:30px}.header-top{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:20px}.page-title{font-size:var(--fs-2-2);font-weight:700;color:#1a1a2e;margin:0}.page-subtitle{color:#6c757d;margin:5px 0 0 0;font-size:var(--fs-1-3)}.header-actions{display:flex;gap:10px}.search-form{display:flex;gap:10px;margin-bottom:20px;flex-wrap:wrap}.search-form input{flex:1;min-width:220px;padding:10px 14px;border:2px solid #e9ecef;border-radius:8px;font-size:var(--fs-1-4)}.list-card{background:white;border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,0.06);overflow:hidden}.table-responsive{overflow-x:auto}.data-table{width:100%;border-collapse:collapse}.data-table th{text-align:left;padding:10px 12px;font-size:var(--fs-1-2);font-weight:600;color:#6c757d;text-transform:uppercase;letter-spacing:0.5px;background:#fafafa;border-bottom:1px solid #f0f0f0}.data-table td{padding:10px 12px;border-bottom:1px solid #f8f9fa;font-size:var(--fs-1-3);color:#333;vertical-align:middle}.num{text-align:right !important;font-variant-numeric:tabular-nums}.doc-link{color:#CD2737;font-weight:600;text-decoration:none}.pagination-wrapper{padding:12px 20px;border-top:1px solid #f0f0f0}.btn{padding:10px 22px;border:none;border-radius:8px;font-size:var(--fs-1-4);font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}.btn-secondary{background:#6c757d;color:white}</style>
@endsection
