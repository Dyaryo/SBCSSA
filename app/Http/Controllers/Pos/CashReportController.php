<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Till;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;

class CashReportController extends Controller
{
    public function show(Request $request, Till $till)
    {
        $transactions = WalletTransaction::where('till_id', $till->id)
            ->whereIn('type', [WalletTransaction::TYPE_CASH_IN, WalletTransaction::TYPE_CASH_OUT])
            ->with('redeemedBy')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $totalCashIn = (float) $transactions
            ->where('type', WalletTransaction::TYPE_CASH_IN)
            ->sum('amount');

        $totalCashOut = (float) $transactions
            ->where('type', WalletTransaction::TYPE_CASH_OUT)
            ->sum('amount');

        $netMovement = $totalCashIn - $totalCashOut;

        $openingBalance = $transactions->isNotEmpty()
            ? (float) $transactions->first()->balance_before
            : (float) $till->balance - $netMovement;

        $closingBalance = $transactions->isNotEmpty()
            ? (float) $transactions->last()->balance_after
            : (float) $till->balance;

        $redeemedCount = $transactions->whereNotNull('redeemed_at')->count();

        $printedAt = now();

        return view('pos.cash-report', compact(
            'till', 'transactions', 'openingBalance', 'totalCashIn',
            'totalCashOut', 'netMovement', 'closingBalance', 'redeemedCount',
            'printedAt'
        ));
    }
}
