@extends('layouts.print')

@section('title', 'Cash In / Cash Out report')
@section('slip_class', 'report')
@section('body_class', 'report-print')
@section('doc_type', 'CASH IN / OUT REPORT')
@section('back_url', route('pos.cash'))

@section('body')
    <div class="ticket-brand">E-SABONG LIVE</div>
    <div class="ticket-title">CASH IN / OUT</div>
    <div class="ticket-line">TILL: {{ $user->username }}</div>
    <div class="ticket-line">DATE: {{ $date }}</div>

    <div class="ticket-gap"></div>
    <div class="ticket-line strong">Cash in total: {{ number_format($cashIn) }}</div>
    <div class="ticket-line strong">Cash out total: {{ number_format($cashOut) }}</div>
    <div class="ticket-line strong">Net: {{ number_format($cashIn - $cashOut) }}</div>

    <div class="ticket-gap"></div>
    <table style="width:100%;font-size:11px">
        <thead>
            <tr><th>Time</th><th>Type</th><th>Amt</th><th>Bal after</th><th>Ref</th></tr>
        </thead>
        <tbody>
        @foreach ($transactions as $tx)
            <tr>
                <td>{{ $tx->created_at?->format('H:i:s') }}</td>
                <td>{{ $tx->type === \App\Models\WalletTransaction::TYPE_CASH_IN ? 'IN' : 'OUT' }}</td>
                <td>{{ number_format($tx->amount_credits) }}</td>
                <td>{{ number_format($tx->balance_after) }}</td>
                <td>{{ $tx->reference_no }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="ticket-gap"></div>
    <p class="note center">Printed {{ now()->format('d M Y H:i:s') }}</p>
@endsection