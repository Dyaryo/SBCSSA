<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const TYPE_SEED = 'seed';
    public const TYPE_BET_HOLD = 'bet_hold';
    public const TYPE_PAYOUT = 'payout';
    public const TYPE_VOID_REFUND = 'void_refund';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_COMMISSION = 'commission';
    public const TYPE_SHIFT_CORRECTION = 'shift_correction';
    public const TYPE_CASH_IN = 'cash_in';
    public const TYPE_CASH_OUT = 'cash_out';

    public const DIRECTION_CREDIT = 'credit';
    public const DIRECTION_DEBIT = 'debit';

    public $timestamps = false;

    protected $fillable = [
        'wallet_id',
        'user_id',
        'till_id',
        'fight_id',
        'bet_id',
        'type',
        'direction',
        'amount_credits',
        'balance_after',
        'reference_no',
        'reference',
        'idempotency_key',
        'performed_by',
        'reason',
        'notes',
        'amount',
        'balance_before',
        'balance_after',
        'redeemed_at',
        'redeemed_by_user_id',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_credits' => 'integer',
            'balance_after' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'amount' => 'decimal:2',
            'redeemed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function wallet()
    {
        return $this->belongsTo(VirtualWallet::class, 'wallet_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function till(): BelongsTo
    {
        return $this->belongsTo(Till::class);
    }

    public function performedBy()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function redeemedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by_user_id');
    }

    public function fight()
    {
        return $this->belongsTo(Fight::class);
    }

    public function bet()
    {
        return $this->belongsTo(Bet::class);
    }
}
