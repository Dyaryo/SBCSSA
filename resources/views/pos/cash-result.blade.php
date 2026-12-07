@extends('layouts.app')

@section('title', $title)
@section('heading', $title.' complete')
@section('subheading', 'Transaction recorded and balance updated.')

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>{{ $title }}</h2>
            <span class="badge ok">{{ $transaction->reference_no }}</span>
        </div>

        <div class="row" style="gap:24px;align-items:center">
            <div>
                <div class="ticket-line strong">Amount: {{ number_format($transaction->amount_credits) }} credits</div>
                <div class="ticket-line">Type: {{ $transaction->type }}</div>
                <div class="ticket-line">Direction: {{ $transaction->direction }}</div>
                <div class="ticket-line">Balance after: {{ number_format($transaction->balance_after) }}</div>
                <div class="ticket-line">Date: {{ $transaction->created_at?->format('d M Y H:i:s') }}</div>
            </div>
            <div class="ticket-qr">
                {!! $qr !!}
            </div>
        </div>

        <div style="margin-top:16px">
            <a class="btn btn-primary" href="{{ route('pos.cash') }}">Back to cash</a>
        </div>
    </div>
@endsection