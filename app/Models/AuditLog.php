<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor_user_id',
        'actor_role',
        'action',
        'entity_type',
        'entity_id',
        'before',
        'after',
        'ip_address',
        'workstation_id',
        'prev_hash',
        'row_hash',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * The audit log is append-only: rows may be inserted, never updated or
     * deleted through the application. (DB-level truncate during a floor reset
     * is the only permitted way to clear it, and it restarts the hash chain.)
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new \RuntimeException('Audit log rows are append-only and cannot be updated.');
        });

        static::deleting(function () {
            throw new \RuntimeException('Audit log rows are append-only and cannot be deleted.');
        });
    }
}
