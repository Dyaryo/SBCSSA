<?php

namespace Database\Seeders;

use App\Models\GameMasterProfile;
use App\Models\TellerProfile;
use App\Models\User;
use App\Models\Workstation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Fifty ready-to-use teller tills: cssa1 … cssa50, password cssa2027.
 *
 * The tills are split between the venue's Game Masters (till 1 → the first
 * Game Master, till 2 → the second, and so on) and are owned by the
 * Supervisor, so the Game Masters and the Supervisor each see the tills they
 * answer for. Re-running the seeder re-aligns tills that already exist, so a
 * newly added Game Master picks up their share.
 *
 * Each account gets its own workstation (CSSA-001 … CSSA-050) that is
 * registered and approved but deliberately NOT bound to a browser, so a
 * teller signs in with a username and password only — no fingerprint step.
 * Sign-in then opens the shift automatically (AttendanceService::clockIn).
 *
 * Tills are seeded with an empty wallet. A supervisor funds each one from
 * Supervisor → Accounts (Grant credits) before it takes its first bet.
 *
 * A shared password means the audit trail cannot tell these 50 tellers
 * apart: every bet, payout and shift reads as "a CSSA teller". Reset each
 * account from Supervisor → Accounts before the venue handles real money.
 */
class CssaTellersSeeder extends Seeder
{
    // All 50 tills share one password: cssa2027.
    private const PASSWORD = 'cssa2027';

    private const COUNT = 50;

    public function run(): void
    {
        $supervisor = User::where('role', User::ROLE_SUPERVISOR)->orderBy('id')->first();
        $gameMasters = GameMasterProfile::orderBy('id')->get();

        if ($gameMasters->isEmpty()) {
            $this->command->warn('No Game Master found — the 50 POS tills were not created.');

            return;
        }

        $created = 0;
        $realigned = 0;

        DB::transaction(function () use ($supervisor, $gameMasters, &$created, &$realigned) {
            for ($i = 1; $i <= self::COUNT; $i++) {
                $username = 'cssa'.$i;
                $password = self::PASSWORD;
                $code = 'CSSA-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);

                // Till 1 to the first Game Master, till 2 to the second, and so on.
                $gameMaster = $gameMasters[($i - 1) % $gameMasters->count()];

                $user = User::firstOrCreate(
                    ['username' => $username],
                    [
                        'name' => 'CSSA POS '.$i,
                        'password' => $password,
                        'role' => User::ROLE_TELLER,
                        'status' => User::STATUS_ACTIVE,
                        'created_by' => $supervisor?->id,
                    ]
                );

                if ($user->tellerProfile) {
                    $profile = $user->tellerProfile;

                    if ($profile->game_master_id !== $gameMaster->id) {
                        $profile->game_master_id = $gameMaster->id;
                        $profile->save();
                        $realigned++;
                    }

                    continue;
                }

                $workstation = Workstation::firstOrCreate(
                    ['code' => $code],
                    [
                        'label' => 'CSSA Counter '.$i,
                        'approved_at' => now(),
                    ]
                );

                // Approved, never bound: no fingerprint, no approval step.
                if (! $workstation->approved_at) {
                    $workstation->approved_at = now();
                }

                $teller = TellerProfile::create([
                    'user_id' => $user->id,
                    'teller_code' => $code,
                    'game_master_id' => $gameMaster->id,
                    'workstation_id' => $workstation->id,
                    'status' => 'active',
                ]);

                $workstation->assigned_teller_id = $teller->id;
                $workstation->save();

                // Wallet exists, balance stays at zero until a supervisor funds it.
                $user->walletOrCreate();

                $created++;
            }
        });

        $this->command->info(
            $created.' teller accounts created, '.$realigned.' re-aligned across '
            .$gameMasters->count().' Game Master(s): cssa1 … cssa'.self::COUNT
            .' / password '.self::PASSWORD
            .' (wallets unchanged)'
        );
    }
}
