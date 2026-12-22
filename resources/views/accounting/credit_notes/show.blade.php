@extends('layouts.dashboard')
@section('title', 'Credit Note ' . $creditNote->credit_note_number)
@section('content')
<div class="dashboard-content">
    <div class="page-header">
        <div class="header-top">
            <div>
                <h1 class="page-title">Credit Note {{ $creditNote->credit_note_number }}</h1>
                <p class="page-subtitle">Sales return against invoice <a href="{{ route('accounting.invoices.show', $creditNote->invoice) }}">{{ $creditNote->invoice->invoice_number }}</a></p>
            </div>
            <div class="header-actions">
                <a href="{{ route('accounting.credit-notes.index') }}" class="btn btn-secondary"><i class="fas fa-list"></i> All credit notes</a>
                <a href="{{ route('accounting.invoices.show', $creditNote->invoice) }}" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Invoice</a>
            </div>
        </div>
    </div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="form-card">
        <div class="meta">
            <div><span class="label">Fiscal Year</span>{{ $creditNote->fiscalYear?->name }}</div>
            <div><span class="label">Date (AD)</span>{{ $creditNote->credit_note_date->format('Y-m-d') }}</div>
            <div><span class="label">मिति (BS)</span>{{ \App\Support\NepaliDate::format($creditNote->credit_note_date) }}</div>
            <div><span class="label">Customer</span>{{ $creditNote->invoice->client_name }}@if($creditNote->invoice->client_pan) · PAN {{ $creditNote->invoice->client_pan }}@endif</div>
            <div><span class="label">Against invoice</span>{{ $creditNote->invoice->invoice_number }} dated {{ $creditNote->invoice->invoice_date->format('Y-m-d') }}</div>
            <div><span class="label">Reason</span>{{ $creditNote->reason }}</div>
            @if($creditNote->creator)<div><span class="label">Issued by</span>{{ $creditNote->creator->name }}</div>@endif
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th><th class="num">Discount</th><th class="num">Taxable</th><th class="num">Tax</th></tr></thead>
                <tbody>
                    @foreach($creditNote->items as $item)
                    <tr>
                        <td>{{ $item->product_name }}</td>
                        <td class="num">{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td>
                        <td class="num">{{ number_format($item->price, 2) }}</td>
                        <td class="num">{{ number_format($item->total, 2) }}</td>
                        <td class="num">{{ number_format($item->discount, 2) }}</td>
                        <td class="num">{{ number_format($item->taxable, 2) }}</td>
                        <td class="num">{{ number_format($item->tax, 2) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <table class="totals">
            <tr><td>Subtotal</td><td>Rs. {{ number_format($creditNote->subtotal, 2) }}</td></tr>
            <tr><td>Discount</td><td>Rs. {{ number_format($creditNote->discount, 2) }}</td></tr>
            <tr><td>Taxable amount</td><td>Rs. {{ number_format($creditNote->taxable, 2) }}</td></tr>
            <tr><td>{{ $creditNote->invoice->tax_type === 'vat' ? 'VAT 13% reversed' : 'Tax reversed' }}</td><td>Rs. {{ number_format($creditNote->tax, 2) }}</td></tr>
            <tr class="grand"><td>Total credited</td><td>Rs. {{ number_format($creditNote->total, 2) }}</td></tr>
        </table>
    </div>
</div>
<style>.dashboard-content{padding:30px}.page-header{margin-bottom:30px}.header-top{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:20px}.page-title{font-size:var(--fs-2-2);font-weight:700;color:#1a1a2e;margin:0}.page-subtitle{color:#6c757d;margin:5px 0 0 0;font-size:var(--fs-1-3)}.page-subtitle a{color:#CD2737;font-weight:600;text-decoration:none}.header-actions{display:flex;gap:10px;flex-wrap:wrap}.alert{padding:10px 16px;border-radius:8px;margin-bottom:20px;font-size:var(--fs-1-3)}.alert-success{background:#d4edda;color:#155724;border:1px solid #c3e6cb}.form-card{background:white;border-radius:16px;padding:30px;box-shadow:0 2px 12px rgba(0,0,0,0.06)}.meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px 24px;margin-bottom:24px;font-size:var(--fs-1-3);color:#333}.meta .label{display:block;font-size:var(--fs-1-2);color:#6c757d;font-weight:600}.table-responsive{overflow-x:auto;margin-bottom:24px}.data-table{width:100%;border-collapse:collapse}.data-table th{text-align:left;padding:10px 12px;font-size:var(--fs-1-2);font-weight:600;color:#6c757d;text-transform:uppercase;background:#fafafa;border-bottom:1px solid #f0f0f0}.data-table td{padding:10px 12px;border-bottom:1px solid #f8f9fa;font-size:var(--fs-1-3);color:#333}.num{text-align:right !important;font-variant-numeric:tabular-nums}.totals{margin-left:auto;border-collapse:collapse;font-size:var(--fs-1-4);min-width:320px}.totals td{padding:6px 12px;font-variant-numeric:tabular-nums}.totals td:last-child{text-align:right}.totals .grand td{font-weight:700;border-top:2px solid #1a1a2e;color:#CD2737}.btn{padding:10px 22px;border:none;border-radius:8px;font-size:var(--fs-1-4);font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}.btn-secondary{background:#6c757d;color:white}@media(max-width:768px){.dashboard-content{padding:20px}.form-card{padding:20px}.totals{min-width:0;width:100%}}</style>
@endsection
