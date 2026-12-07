<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Till;
use App\Models\WalletTransaction;
use App\Services\AuditService;
use App\Services\Pos\CashQrPayloadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private CashQrPayloadService $qrPayloads,
        private \App\Services\QrService $qr,
    ) {
    }

    public function index(Request $request)
    {
        $tills = Till::orderBy('id')->get();
        $selectedTillId = $request->query('till_id', $tills->first()?->id);
        $selectedTill = $tills->firstWhere('id', $selectedTillId) ?? $tills->first();

        $recent = [];
        if ($selectedTill) {
            $recent = WalletTransaction::where('till_id', $selectedTill->id)
                ->whereIn('type', [WalletTransaction::TYPE_CASH_IN, WalletTransaction::TYPE_CASH_OUT])
                ->orderByDesc('id')
                ->limit(20)
                ->get();
        }

        return view('pos.cash', compact('tills', 'selectedTill', 'recent'));
    }

    public function cashIn(Request $request)
    {
        $data = $request->validate([
            'till_id' => ['required', 'integer', 'exists:tills,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $idempotencyKey = $data['idempotency_key']
            ?? $request->header('Idempotency-Key');

        $tillId = (int) $data['till_id'];
        $amount = (float) $data['amount'];

        $transaction = DB::transaction(function () use ($tillId, $amount, $data, $idempotencyKey, $request) {
            $till = Till::whereKey($tillId)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey) {
                $existing = WalletTransaction::where('till_id', $till->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing) {
                    return $existing;
                }
            }

            $balanceBefore = (float) $till->balance;
            $balanceAfter = $balanceBefore + $amount;

            try {
                $tx = WalletTransaction::create([
                    'till_id' => $till->id,
                    'user_id' => $request->user()->id,
                    'type' => WalletTransaction::TYPE_CASH_IN,
                    'reference' => $this->reference(),
                    'idempotency_key' => $idempotencyKey,
                    'amount' => $amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'notes' => $data['notes'] ?? null,
                    'created_at' => now(),
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                if ($idempotencyKey) {
                    $existing = WalletTransaction::where('till_id', $till->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();
                    if ($existing) {
                        return $existing;
                    }
                }
                throw $e;
            }

            $till->balance = $balanceAfter;
            $till->save();

            return $tx;
        });

        $this->audit->log('pos.cash_in', $transaction, $request->user(), [], [
            'till_id' => $tillId,
            'amount' => $amount,
            'balance_after' => (float) $transaction->balance_after,
        ]);

        $payload = $this->qrPayloads->generate(
            $tillId,
            $transaction->reference,
            WalletTransaction::TYPE_CASH_IN,
            (float) $transaction->amount
        );

        return view('pos.cash-result', [
            'transaction' => $transaction,
            'qr' => $this->qr->svg($payload, 180),
            'payload' => $payload,
            'title' => 'Cash In',
            'till' => Till::find($tillId),
        ]);
    }

    public function cashOut(Request $request)
    {
        $data = $request->validate([
            'till_id' => ['required', 'integer', 'exists:tills,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $idempotencyKey = $data['idempotency_key']
            ?? $request->header('Idempotency-Key');

        $tillId = (int) $data['till_id'];
        $amount = (float) $data['amount'];

        $transaction = DB::transaction(function () use ($tillId, $amount, $data, $idempotencyKey, $request) {
            $till = Till::whereKey($tillId)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey) {
                $existing = WalletTransaction::where('till_id', $till->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing) {
                    return $existing;
                }
            }

            $balanceBefore = (float) $till->balance;

            if ($balanceBefore < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Insufficient balance. Cash in first to top up.',
                ]);
            }

                $balanceAfter = $balanceBefore - $amount;

                try {
                    $tx = WalletTransaction::create([
                        'till_id' => $till->id,
                        'user_id' => $request->user()->id,
                        'type' => WalletTransaction::TYPE_CASH_OUT,
                        'reference' => $this->reference(),
                        'idempotency_key' => $idempotencyKey,
                        'amount' => $amount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceAfter,
                        'notes' => $data['notes'] ?? null,
                        'created_at' => now(),
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    if ($idempotencyKey) {
                        $existing = WalletTransaction::where('till_id', $till->id)
                            ->where('idempotency_key', $idempotencyKey)
                            ->first();
                        if ($existing) {
                            return $existing;
                        }
                    }
                    throw $e;
                }

                $till->balance = $balanceAfter;
                $till->save();

                return $tx;
            });

        $this->audit->log('pos.cash_out', $transaction, $request->user(), [], [
            'till_id' => $tillId,
            'amount' => $amount,
            'balance_after' => (float) $transaction->balance_after,
        ]);

        $payload = $this->qrPayloads->generate(
            $tillId,
            $transaction->reference,
            WalletTransaction::TYPE_CASH_OUT,
            (float) $transaction->amount
        );

        return view('pos.cash-result', [
            'transaction' => $transaction,
            'qr' => $this->qr->svg($payload, 180),
            'payload' => $payload,
            'title' => 'Cash Out',
            'till' => Till::find($tillId),
        ]);
    }

    private function reference(): string
    {
        return 'CASH-'.now()->format('ymd').'-'.strtoupper(\Illuminate\Support\Str::random(8));
    }
}
