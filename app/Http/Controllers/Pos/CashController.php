<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\AuditService;
use App\Services\QrService;
use App\Services\WalletService;
use Illuminate\Http\Request;

class CashController extends Controller
{
    public function __construct(
        private WalletService $wallets,
        private AuditService $audit,
        private QrService $qr,
    ) {
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $recent = WalletTransaction::where('user_id', $user->id)
            ->whereIn('type', [WalletTransaction::TYPE_CASH_IN, WalletTransaction::TYPE_CASH_OUT])
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $balance = (int) ($this->wallets->walletFor($user)->balance_credits);

        return view('pos.cash', compact('recent', 'balance'));
    }

    public function cashIn(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $amount = (int) $data['amount'];

        $transaction = $this->wallets->credit($user, $amount, WalletTransaction::TYPE_CASH_IN, [
            'performed_by' => $user->id,
            'reason' => $data['reason'] ?? 'Cash in at POS',
        ]);

        $this->audit->log('pos.cash_in', $transaction, $user, [], [
            'amount' => $amount,
            'balance_after' => (int) $transaction->balance_after,
        ]);

        $qr = $this->qr->svg($transaction->reference_no, 180);

        return view('pos.cash-result', [
            'transaction' => $transaction,
            'qr' => $qr,
            'title' => 'Cash In',
        ]);
    }

    public function cashOut(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $amount = (int) $data['amount'];
        $balance = (int) $this->wallets->walletFor($user)->balance_credits;

        if ($amount > $balance) {
            return back()->withInput()->withErrors([
                'amount' => 'Insufficient balance ('.number_format($balance).'). Cash in first to top up, then cash out.',
            ]);
        }

        $transaction = $this->wallets->debit($user, $amount, WalletTransaction::TYPE_CASH_OUT, [
            'performed_by' => $user->id,
            'reason' => $data['reason'] ?? 'Cash out at POS',
        ]);

        $this->audit->log('pos.cash_out', $transaction, $user, [], [
            'amount' => $amount,
            'balance_after' => (int) $transaction->balance_after,
        ]);

        $qr = $this->qr->svg($transaction->reference_no, 180);

        return view('pos.cash-result', [
            'transaction' => $transaction,
            'qr' => $qr,
            'title' => 'Cash Out',
        ]);
    }

    public function report(Request $request)
    {
        $user = $request->user();
        $date = $request->query('date', now()->toDateString());

        $transactions = WalletTransaction::where('user_id', $user->id)
            ->whereIn('type', [WalletTransaction::TYPE_CASH_IN, WalletTransaction::TYPE_CASH_OUT])
            ->whereDate('created_at', $date)
            ->orderBy('id')
            ->get();

        $cashIn = (int) $transactions->where('type', WalletTransaction::TYPE_CASH_IN)->sum('amount_credits');
        $cashOut = (int) $transactions->where('type', WalletTransaction::TYPE_CASH_OUT)->sum('amount_credits');

        return view('pos.cash-report', compact('transactions', 'cashIn', 'cashOut', 'date', 'user'));
    }
}
