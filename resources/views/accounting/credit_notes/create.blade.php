@extends('layouts.dashboard')
@section('title', 'Credit Note for ' . $invoice->invoice_number)
@section('content')
<div class="dashboard-content">
    <div class="page-header">
        <div class="header-top">
            <div>
                <h1 class="page-title">Credit Note</h1>
                <p class="page-subtitle">Against invoice {{ $invoice->invoice_number }}@if($invoice->fiscalYear) (FY {{ $invoice->fiscalYear->name }})@endif · {{ $invoice->client_name }} · {{ $invoice->invoice_date->format('Y-m-d') }}</p>
            </div>
            <div class="header-actions">
                <a href="{{ route('accounting.invoices.show', $invoice) }}" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to invoice</a>
            </div>
        </div>
    </div>

    <div class="form-card">
        <p class="hint">Enter how many of each item are coming back. Each line is credited at the invoice's own rate, less its share of the invoice discount@if($invoice->tax > 0), and the VAT on it is reversed@endif. A credit note cannot be changed once issued.</p>

        @error('quantities')<div class="alert alert-danger">{{ $message }}</div>@enderror

        <form action="{{ route('accounting.invoices.credit-notes.store', $invoice) }}" method="POST">
            @csrf
            <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th>Item</th><th class="num">Rate</th><th class="num">Sold</th><th class="num">Already returned</th><th class="num">Return now</th></tr></thead>
                    <tbody>
                        @foreach($invoice->items as $item)
                        <tr>
                            <td>{{ $item->product_name }}</td>
                            <td class="num">Rs. {{ number_format($item->price, 2) }}</td>
                            <td class="num">{{ $item->quantity }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($item->returnedQuantity(), 3), '0'), '.') }}</td>
                            <td class="num">
                                @if($item->returnableQuantity() > 0)
                                <input type="number" name="quantities[{{ $item->id }}]" min="0" max="{{ $item->returnableQuantity() }}" step="1" value="{{ old('quantities.'.$item->id, 0) }}" class="qty-input" aria-label="Quantity of {{ $item->product_name }} to return">
                                @else
                                <span class="muted">Fully returned</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="credit_note_date">Date <span class="required">*</span></label>
                    <input type="date" id="credit_note_date" name="credit_note_date" value="{{ old('credit_note_date', now()->toDateString()) }}" min="{{ $invoice->invoice_date->toDateString() }}" required>
                    @error('credit_note_date')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-group">
                    <label for="reason">Reason <span class="required">*</span></label>
                    <input type="text" id="reason" name="reason" value="{{ old('reason') }}" maxlength="255" placeholder="e.g. Wrong size, damaged item, price correction" required>
                    @error('reason')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary" onclick="return confirm('Issue this credit note? It cannot be changed afterwards.')"><i class="fas fa-check"></i> Issue Credit Note</button>
                <a href="{{ route('accounting.invoices.show', $invoice) }}" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
<style>.dashboard-content{padding:30px}.page-header{margin-bottom:30px}.header-top{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:20px}.page-title{font-size:var(--fs-2-2);font-weight:700;color:#1a1a2e;margin:0}.page-subtitle{color:#6c757d;margin:5px 0 0 0;font-size:var(--fs-1-3)}.form-card{background:white;border-radius:16px;padding:30px;box-shadow:0 2px 12px rgba(0,0,0,0.06)}.hint{font-size:var(--fs-1-3);color:#6c757d;margin:0 0 20px}.alert{padding:10px 16px;border-radius:8px;margin-bottom:20px;font-size:var(--fs-1-3)}.alert-danger{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb}.table-responsive{overflow-x:auto;margin-bottom:24px}.data-table{width:100%;border-collapse:collapse}.data-table th{text-align:left;padding:10px 12px;font-size:var(--fs-1-2);font-weight:600;color:#6c757d;text-transform:uppercase;background:#fafafa;border-bottom:1px solid #f0f0f0}.data-table td{padding:10px 12px;border-bottom:1px solid #f8f9fa;font-size:var(--fs-1-3);color:#333;vertical-align:middle}.data-table .num{text-align:right}.qty-input{width:90px;padding:8px 10px;border:2px solid #e9ecef;border-radius:8px;text-align:right;font-size:var(--fs-1-4)}.muted{color:#6c757d}.form-grid{display:grid;grid-template-columns:1fr 2fr;gap:24px;margin-bottom:24px}.form-group{display:flex;flex-direction:column;gap:8px}.form-group label{font-weight:600;color:#1a1a2e;font-size:var(--fs-1-3)}.form-group .required{color:#CD2737}.form-group input{padding:10px 14px;border:2px solid #e9ecef;border-radius:8px;font-size:var(--fs-1-4);background:#f8f9fa}.form-group input:focus,.qty-input:focus{outline:none;border-color:#CD2737;background:white}.field-error{font-size:var(--fs-1-2);color:#CD2737}.form-actions{display:flex;gap:16px}.btn{padding:10px 22px;border:none;border-radius:8px;font-size:var(--fs-1-4);font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}.btn-primary{background:#CD2737;color:white}.btn-secondary{background:#6c757d;color:white}@media(max-width:768px){.dashboard-content{padding:20px}.form-card{padding:20px}.form-grid{grid-template-columns:1fr}}</style>
@endsection
