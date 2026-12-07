<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Till extends Model
{
    protected $fillable = ['name', 'balance'];

    protected $casts = [
        'balance' => 'decimal:2',
    ];

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
