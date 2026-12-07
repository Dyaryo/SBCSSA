<?php

namespace App\Services\Pos;

use App\Exceptions\AlreadyRedeemedException;
use App\Models\WalletTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CashQrRedemptionService
{
    public function __construct(private CashQrPayloadService $payloads)
    {
    }

    /**
     * Redeem a signed QR slip. Returns the WalletTransaction on success.
     *
     * @throws \InvalidArgumentException on invalid payload
     * @throws AlreadyRedeemedException on already-redeemed slip
     */
    public function redeem(string $payload, User $redeemer): WalletTransaction
    {
        $data = $this->payloads->verify($payload);

        if ($data === false) {
            throw new \InvalidArgumentException('Invalid or tampered QR payload.');
        }

        return DB::transaction(function () use ($data, $redeemer) {
            $transaction = WalletTransaction::where('reference', $data['tx_ref'])
                ->lockForUpdate()
                ->first();

            if (!$transaction) {
                throw new \InvalidArgumentException('Transaction not found for this slip.');
            }

            if ($transaction->redeemed_at !== null) {
                throw new AlreadyRedeemedException();
            }

            $transaction->redeemed_at = now();
            $transaction->redeemed_by_user_id = $redeemer->id;
            $transaction->save();

            return $transaction;
        });
    }
}
