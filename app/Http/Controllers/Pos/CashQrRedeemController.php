<?php

namespace App\Http\Controllers\Pos;

use App\Exceptions\AlreadyRedeemedException;
use App\Http\Controllers\Controller;
use App\Services\Pos\CashQrRedemptionService;
use Illuminate\Http\Request;

class CashQrRedeemController extends Controller
{
    public function __construct(private CashQrRedemptionService $redeemer)
    {
    }

    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'payload' => ['required', 'string'],
        ]);

        $user = $request->user();

        try {
            $transaction = $this->redeemer->redeem($data['payload'], $user);
        } catch (AlreadyRedeemedException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Redeemed successfully.',
            'transaction_id' => $transaction->id,
            'redeemed_at' => $transaction->redeemed_at?->format('Y-m-d H:i:s'),
        ]);
    }
}
