@extends('layouts.app')

@section('title', 'Cash In / Cash Out')
@section('heading', 'Cash In / Cash Out')
@section('subheading', 'Convert between physical cash and virtual credits at a till.')

@section('content')
    <div class="card">
        <form method="GET" action="{{ route('pos.cash') }}" class="row" style="gap:8px;align-items:center">
            <label class="label" style="margin:0">Till</label>
            <select class="input" name="till_id" style="width:200px" onchange="this.form.submit()">
                @foreach ($tills as $t)
                    <option value="{{ $t->id }}" @selected($selectedTill && $selectedTill->id === $t->id)>
                        {{ $t->name }} ({{ number_format((float) $t->balance, 2) }})
                    </option>
                @endforeach
            </select>
        </form>
    </div>

    @if ($selectedTill)
        <div class="card" style="margin-top:12px">
            <div class="card-head">
                <h2>{{ $selectedTill->name }}</h2>
                <span class="badge">{{ number_format((float) $selectedTill->balance, 2) }}</span>
            </div>
        </div>

        <div class="row" style="gap:16px;margin-top:16px">
            <div class="card" style="flex:1">
                <div class="card-head"><h2>Cash In</h2></div>
                <form method="POST" action="{{ route('pos.cash.in') }}">
                    @csrf
                    <input type="hidden" name="till_id" value="{{ $selectedTill->id }}">
                    <label class="label">Amount</label>
                    <input class="input" type="number" name="amount" min="0.01" step="0.01" required>
                    <label class="label">Notes (optional)</label>
                    <input class="input" type="text" name="notes" maxlength="255">
                    <div style="margin-top:12px">
                        <button class="btn btn-primary" type="submit">Cash In</button>
                    </div>
                </form>
            </div>

            <div class="card" style="flex:1">
                <div class="card-head"><h2>Cash Out</h2></div>
                <form method="POST" action="{{ route('pos.cash.out') }}">
                    @csrf
                    <input type="hidden" name="till_id" value="{{ $selectedTill->id }}">
                    <label class="label">Amount</label>
                    <input class="input" type="number" name="amount" min="0.01" step="0.01" required>
                    <label class="label">Notes (optional)</label>
                    <input class="input" type="text" name="notes" maxlength="255">
                    <div style="margin-top:12px">
                        <button class="btn btn-primary" type="submit">Cash Out</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px">
            <div class="card-head">
                <h2>Recent cash movements</h2>
                <a class="btn btn-sm btn-ghost" href="{{ route('pos.cash.report', $selectedTill) }}">Printed report</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>When</th><th>Type</th><th>Amount</th><th>Before</th><th>After</th><th>Reference</th><th>Redemption</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($recent as $tx)
                        <tr>
                            <td class="muted small">{{ $tx->created_at?->format('d M Y H:i:s') }}</td>
                            <td><span class="badge muted">{{ $tx->type }}</span></td>
                            <td class="mono">{{ number_format((float) $tx->amount, 2) }}</td>
                            <td class="mono">{{ number_format((float) $tx->balance_before, 2) }}</td>
                            <td class="mono">{{ number_format((float) $tx->balance_after, 2) }}</td>
                            <td class="mono small">{{ $tx->reference }}</td>
                            <td class="muted small">{{ $tx->redeemed_at ? 'Redeemed' : 'Unredeemed' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No cash movements yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection