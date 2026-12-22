@extends('layouts.dashboard')
@section('title', 'Ledger - Accounting')
@section('content')
<div class="dashboard-content">
    <div class="page-header"><div class="header-top"><div><h1 class="page-title">General Ledger</h1><p class="page-subtitle">Every posted journal line. Debits always equal credits; corrections appear as reversal entries, never as edits.</p></div></div></div>

    @if($unposted > 0)
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        {{ $unposted }} {{ Str::plural('document', $unposted) }} saved before the double-entry ledger existed {{ $unposted === 1 ? 'is' : 'are' }} not in the ledger yet.
        Run <code>php artisan accounting:post-history</code> on the server to post {{ $unposted === 1 ? 'it' : 'them' }}.
    </div>
    @endif

    <form method="GET" class="filters">
        <div class="filter"><label for="account_id">Account</label>
            <select name="account_id" id="account_id">
                <option value="">All accounts</option>
                @foreach($accounts as $account)
                <option value="{{ $account->id }}" @selected((string) request('account_id') === (string) $account->id)>{{ $account->code }} · {{ $account->displayName() }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter"><label for="from">From</label><input type="date" id="from" name="from" value="{{ request('from') }}"></div>
        <div class="filter"><label for="to">To</label><input type="date" id="to" name="to" value="{{ request('to') }}"></div>
        <div class="filter filter-actions"><button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button><a href="{{ route('accounting.transactions.index') }}" class="btn btn-secondary">Reset</a></div>
    </form>

    <div class="stats-grid" style="margin-bottom:20px;">
        <div class="stat-card"><div class="stat-icon" style="background:#1976d2;"><i class="fas fa-plus"></i></div><div class="stat-info"><h3>Rs. {{ number_format($totalDebit, 2) }}</h3><p>Total debit</p></div></div>
        <div class="stat-card"><div class="stat-icon" style="background:#6c757d;"><i class="fas fa-minus"></i></div><div class="stat-info"><h3>Rs. {{ number_format($totalCredit, 2) }}</h3><p>Total credit</p></div></div>
        @if($selectedAccount)
        @php($net = $totalDebit - $totalCredit)
        <div class="stat-card"><div class="stat-icon" style="background:#28a745;"><i class="fas fa-balance-scale"></i></div><div class="stat-info"><h3>Rs. {{ number_format(abs($net), 2) }} {{ $net >= 0 ? 'Dr' : 'Cr' }}</h3><p>Net movement · {{ $selectedAccount->code }} {{ $selectedAccount->displayName() }}</p></div></div>
        @endif
    </div>

    <div class="list-card">
        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Voucher#</th><th>Date</th><th>Account</th><th>Particulars</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
                <tbody>
                    @forelse($lines as $line)
                    <tr>
                        <td><strong>{{ $line->entry->voucher_number }}</strong>@if($line->entry->voucher_type === 'reversal')<br><span class="type-badge reversal">Reversal</span>@endif</td>
                        <td>{{ $line->entry->entry_date->format('Y-m-d') }}</td>
                        <td>{{ $line->account->code }} · {{ $line->account->displayName() }}</td>
                        <td>{{ Str::limit($line->entry->narration, 70) }}</td>
                        <td class="num">@if($line->debit > 0)Rs. {{ number_format($line->debit, 2) }}@else—@endif</td>
                        <td class="num">@if($line->credit > 0)Rs. {{ number_format($line->credit, 2) }}@else—@endif</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" style="text-align:center;padding:40px;color:#6c757d;"><i class="fas fa-book" style="font-size:var(--fs-3-6);display:block;margin-bottom:12px;color:#dee2e6;"></i>No ledger entries yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination-wrapper">{{ $lines->links() }}</div>
    </div>
</div>
<style>.dashboard-content{padding:30px}.page-header{margin-bottom:30px}.header-top{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:20px}.page-title{font-size:var(--fs-2-2);font-weight:700;color:#1a1a2e;margin:0}.page-subtitle{color:#6c757d;margin:5px 0 0 0;font-size:var(--fs-1-3)}.alert{padding:12px 16px;border-radius:8px;margin-bottom:20px;font-size:var(--fs-1-3)}.alert-warning{background:#fff3cd;color:#856404;border:1px solid #ffeeba}.alert code{background:rgba(0,0,0,0.06);padding:1px 6px;border-radius:4px}.filters{display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end;margin-bottom:20px}.filter{display:flex;flex-direction:column;gap:6px}.filter label{font-size:var(--fs-1-2);font-weight:600;color:#6c757d}.filter select,.filter input{padding:9px 12px;border:2px solid #e9ecef;border-radius:8px;font-size:var(--fs-1-3);background:white;min-width:160px}.filter-actions{flex-direction:row}.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px}.stat-card{background:white;border-radius:14px;padding:20px;display:flex;align-items:center;gap:16px;box-shadow:0 2px 12px rgba(0,0,0,0.06)}.stat-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;color:white;font-size:var(--fs-1-8);flex-shrink:0}.stat-info h3{font-size:var(--fs-2);font-weight:700;color:#1a1a2e;margin:0 0 2px 0}.stat-info p{color:#6c757d;font-size:var(--fs-1-3);margin:0}.list-card{background:white;border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,0.06);overflow:hidden}.table-responsive{overflow-x:auto}.data-table{width:100%;border-collapse:collapse}.data-table th{text-align:left;padding:10px 12px;font-size:var(--fs-1-2);font-weight:600;color:#6c757d;text-transform:uppercase;letter-spacing:0.5px;background:#fafafa;border-bottom:1px solid #f0f0f0}.data-table td{padding:10px 12px;border-bottom:1px solid #f8f9fa;font-size:var(--fs-1-3);color:#333;vertical-align:middle}.num{text-align:right !important;font-variant-numeric:tabular-nums;white-space:nowrap}.type-badge{background:#e3f2fd;color:#1976d2;padding:2px 8px;border-radius:12px;font-size:var(--fs-1-1);font-weight:500}.type-badge.reversal{background:#fce4ec;color:#CD2737}.pagination-wrapper{padding:12px 20px;border-top:1px solid #f0f0f0}.btn{padding:9px 18px;border:none;border-radius:8px;font-size:var(--fs-1-3);font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}.btn-primary{background:#CD2737;color:white}.btn-secondary{background:#6c757d;color:white;margin-left:8px}</style>
@endsection
