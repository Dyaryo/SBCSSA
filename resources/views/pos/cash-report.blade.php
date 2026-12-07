@extends('layouts.print')

@section('title', 'Cash In / Cash Out report')
@section('slip_class', 'report')
@section('body_class', 'report-print')
@section('doc_type', 'CASH IN / OUT REPORT')
@section('back_url', route('pos.cash'))

@section('body')
<style>
@media print {
    .report-table { font-variant-numeric: tabular-nums; }
    .report-table th, .report-table td { padding: 2px 4px; }
}
.tabular { font-variant-numeric: tabular-nums; }
</style>

<div class="ticket-brand">E-SABONG LIVE</div>
<div class="ticket-title">CASH IN / OUT</div>
<div class="ticket-line">TILL: {{ $till->name }} ({{ $till->id }})</div>
<div class="ticket-line">PRINTED: {{ $printedAt->format('Y-m-d H:i:s') }}</div>

<div class="ticket-gap"></div>
<div class="ticket-line strong tabular">Opening balance: {{ number_format($openingBalance, 2) }}</div>
<div class="ticket-line strong tabular">Total cash in: {{ number_format($totalCashIn, 2) }}</div>
<div class="ticket-line strong tabular">Total cash out: {{ number_format($totalCashOut, 2) }}</div>
<div class="ticket-line strong tabular">Net movement: {{ number_format($netMovement, 2) }}</div>
<div class="ticket-line strong tabular">Closing balance: {{ number_format($closingBalance, 2) }}</div>
<div class="ticket-line strong">Redeemed slips: {{ $redeemedCount }} / {{ $transactions->count() }}</div>

<div class="ticket-gap"></div>
<table class="report-table" style="width:100%;font-size:11px;font-variant-numeric:tabular-nums">
    <thead>
        <tr>
            <th style="text-align:left">Time</th>
            <th style="text-align:left">Type</th>
            <th style="text-align:right">Amount</th>
            <th style="text-align:right">Before</th>
            <th style="text-align:right">After</th>
            <th style="text-align:left">Reference</th>
            <th style="text-align:left">QR Redemption</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($transactions as $tx)
        <tr>
            <td>{{ $tx->created_at?->format('H:i:s') }}</td>
            <td>{{ $tx->type === \App\Models\WalletTransaction::TYPE_CASH_IN ? 'IN' : 'OUT' }}</td>
            <td style="text-align:right">{{ number_format((float) $tx->amount, 2) }}</td>
            <td style="text-align:right">{{ number_format((float) $tx->balance_before, 2) }}</td>
            <td style="text-align:right">{{ number_format((float) $tx->balance_after, 2) }}</td>
            <td>{{ $tx->reference }}</td>
            <td>
                @if ($tx->redeemed_at)
                    Redeemed — {{ $tx->redeemed_at->format('Y-m-d H:i:s') }} — {{ $tx->redeemedBy?->name ?? 'Unknown' }}
                @else
                    Unredeemed
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>

<div class="ticket-gap"></div>
<p class="note center">Printed {{ $printedAt->format('d M Y H:i:s') }}</p>
@endsection