<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_SUPERVISOR = 'supervisor';
    public const ROLE_GAME_MASTER = 'game_master';
    public const ROLE_TELLER = 'teller';
    public const ROLE_HOUSE = 'house';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'status',
        'theme',
        'created_by',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function gameMasterProfile()
    {
        return $this->hasOne(GameMasterProfile::class);
    }

    public function tellerProfile()
    {
        return $this->hasOne(TellerProfile::class);
    }

    public function wallet()
    {
        return $this->hasOne(VirtualWallet::class);
    }

    public function walletOrCreate(): VirtualWallet
    {
        return $this->wallet()->firstOrCreate([], [
            'balance_credits' => 0,
            'version' => 0,
        ]);
    }

    /**
     * The console ships as a light theme; dark mode is a per-account choice
     * made on the Settings screen.
     */
    public function prefersDark(): bool
    {
        return ($this->theme ?? 'light') === 'dark';
    }

    public function isSupervisor(): bool
    {
        return $this->role === self::ROLE_SUPERVISOR;
    }

    public function isGameMaster(): bool
    {
        return $this->role === self::ROLE_GAME_MASTER;
    }

    public function isTeller(): bool
    {
        return $this->role === self::ROLE_TELLER;
    }

    public function isHouse(): bool
    {
        return $this->role === self::ROLE_HOUSE;
    }

    /**
     * Verify a second Supervisor's approval for a sensitive action.
     * Returns the approver when valid, null otherwise.
     */
    public static function verifyApprover(string $username, string $password, self $requestingUser): ?self
    {
        $approver = static::whereRaw('LOWER(username) = ?', [strtolower($username)])->first();

        if (! $approver
            || $approver->id === $requestingUser->id
            || ! $approver->isSupervisor()
            || $approver->status !== self::STATUS_ACTIVE
            || ! Hash::check($password, $approver->password)) {
            return null;
        }

        return $approver;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function openShift(): ?ShiftSession
    {
        if (! $this->isTeller()) {
            return null;
        }

        return $this->tellerProfile?->shifts()
            ->where('status', ShiftSession::STATUS_OPEN)
            ->latest('id')
            ->first();
    }

    public function creditBalance(): int
    {
        return (int) ($this->wallet?->balance_credits ?? 0);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_SUPERVISOR => 'Supervisor',
            self::ROLE_GAME_MASTER => 'Game Master',
            self::ROLE_HOUSE => 'House',
            default => 'POS Teller',
        };
    }
}
