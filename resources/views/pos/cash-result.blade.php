@extends('layouts.app')

@section('title', $title)
@section('heading', $title.' complete')
@section('subheading', 'Transaction recorded and balance updated.')

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>{{ $title }}</h2>
            <span class="badge ok">{{ $transaction->reference }}</span>
        </div>

        <div class="row" style="gap:24px;align-items:center">
            <div>
                <div class="ticket-line strong">Amount: {{ number_format((float) $transaction->amount, 2) }}</div>
                <div class="ticket-line">Type: {{ $transaction->type }}</div>
                <div class="ticket-line">Balance before: {{ number_format((float) $transaction->balance_before, 2) }}</div>
                <div class="ticket-line">Balance after: {{ number_format((float) $transaction->balance_after, 2) }}</div>
                <div class="ticket-line">Date: {{ $transaction->created_at?->format('d M Y H:i:s') }}</div>
            </div>
            <div class="ticket-qr">
                {!! $qr !!}
            </div>
        </div>

        <div style="margin-top:12px">
            <label class="label">QR payload (for redemption)</label>
            <textarea class="input" rows="4" style="width:100%;font-family:monospace;font-size:11px" readonly>{{ $payload }}</textarea>
        </div>

        <div style="margin-top:16px">
            <a class="btn btn-primary" href="{{ route('pos.cash') }}">Back to cash</a>
        </div>
    </div>
@endsection