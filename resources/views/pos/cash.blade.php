@extends('layouts.app')

@section('title', 'Cash In / Cash Out')
@section('heading', 'Cash In / Cash Out')
@section('subheading', 'Convert between physical cash and virtual credits at this till.')

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>Current balance</h2>
            <span class="badge">{{ number_format($balance) }} credits</span>
        </div>
    </div>

    <div class="row" style="gap:16px;margin-top:16px">
        <div class="card" style="flex:1">
            <div class="card-head"><h2>Cash In</h2></div>
            <form method="POST" action="{{ route('pos.cash.in') }}">
                @csrf
                <label class="label">Amount (credits)</label>
                <input class="input" type="number" name="amount" min="1" required>
                <label class="label">Reason (optional)</label>
                <input class="input" type="text" name="reason" maxlength="255">
                <div style="margin-top:12px">
                    <button class="btn btn-primary" type="submit">Cash In</button>
                </div>
            </form>
        </div>

        <div class="card" style="flex:1">
            <div class="card-head"><h2>Cash Out</h2></div>
            <form method="POST" action="{{ route('pos.cash.out') }}">
                @csrf
                <label class="label">Amount (credits)</label>
                <input class="input" type="number" name="amount" min="1" required>
                <label class="label">Reason (optional)</label>
                <input class="input" type="text" name="reason" maxlength="255">
                <div style="margin-top:12px">
                    <button class="btn btn-primary" type="submit">Cash Out</button>
                </div>
            </form>
            <p class="muted small" style="margin-top:8px">
                Cash out requires sufficient balance. If insufficient, cash in first.
            </p>
        </div>
    </div>

    <div class="card" style="margin-top:16px">
        <div class="card-head">
            <h2>Recent cash movements</h2>
            <a class="btn btn-sm btn-ghost" href="{{ route('pos.cash.report') }}">Printed report</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>When</th><th>Type</th><th>Amount</th><th>Balance after</th><th>Reference</th></tr>
                </thead>
                <tbody>
                @forelse ($recent as $tx)
                    <tr>
                        <td class="muted small">{{ $tx->created_at?->format('d M Y H:i:s') }}</td>
                        <td><span class="badge muted">{{ $tx->type }}</span></td>
                        <td class="mono">{{ number_format($tx->amount_credits) }}</td>
                        <td class="mono">{{ number_format($tx->balance_after) }}</td>
                        <td class="mono small">{{ $tx->reference_no }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No cash movements yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection