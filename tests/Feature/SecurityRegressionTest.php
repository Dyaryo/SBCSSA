<?php

namespace Tests\Feature;

use App\Models\GameMasterProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Security regression tests: role denial and unauthorized access.
 */
class SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $username, string $role): User
    {
        return User::create([
            'name' => $username,
            'username' => $username,
            'password' => 'Password@123',
            'role' => $role,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_guests_are_redirected_from_protected_routes(): void
    {
        $this->get('/supervisor')->assertRedirect(route('login'));
        $this->get('/gm')->assertRedirect(route('login'));
        $this->get('/pos')->assertRedirect(route('login'));
        $this->get('/settings')->assertRedirect(route('login'));
    }

    public function test_teller_cannot_reach_supervisor_or_gm_routes(): void
    {
        $teller = $this->user('teller_sec', User::ROLE_TELLER);

        $this->actingAs($teller)->get('/supervisor')->assertForbidden();
        $this->actingAs($teller)->get('/supervisor/accounts')->assertForbidden();
        $this->actingAs($teller)->get('/gm')->assertForbidden();
        $this->actingAs($teller)->get('/gm/tellers')->assertForbidden();
    }

    public function test_game_master_cannot_reach_supervisor_routes(): void
    {
        $gm = $this->user('gm_sec', User::ROLE_GAME_MASTER);
        GameMasterProfile::create(['user_id' => $gm->id]);

        $this->actingAs($gm)->get('/supervisor')->assertForbidden();
        $this->actingAs($gm)->get('/supervisor/accounts')->assertForbidden();
        $this->actingAs($gm)->get('/supervisor/audit')->assertForbidden();
        $this->actingAs($gm)->get('/supervisor/maintenance')->assertForbidden();
    }

    public function test_supervisor_can_reach_supervisor_routes(): void
    {
        $supervisor = $this->user('super_sec', User::ROLE_SUPERVISOR);

        $this->actingAs($supervisor)->get('/supervisor')->assertOk();
        $this->actingAs($supervisor)->get('/supervisor/accounts')->assertOk();
    }

    public function test_suspended_user_is_denied(): void
    {
        $user = $this->user('suspended_sec', User::ROLE_SUPERVISOR);
        $user->status = User::STATUS_SUSPENDED;
        $user->save();

        $this->actingAs($user)->get('/supervisor')->assertForbidden();
    }

    public function test_teller_cannot_reset_another_users_password(): void
    {
        $supervisor = $this->user('super_sec2', User::ROLE_SUPERVISOR);
        $teller = $this->user('teller_sec2', User::ROLE_TELLER);
        $victim = $this->user('victim_sec', User::ROLE_TELLER);

        $this->actingAs($teller)
            ->post('/supervisor/accounts/'.$victim->id.'/password', ['password' => 'NewPass@2026'])
            ->assertForbidden();
    }

    public function test_teller_cannot_grant_credits(): void
    {
        $teller = $this->user('teller_sec3', User::ROLE_TELLER);
        $victim = $this->user('victim_sec2', User::ROLE_TELLER);

        $this->actingAs($teller)
            ->post('/supervisor/accounts/'.$victim->id.'/credits', ['amount' => 100])
            ->assertForbidden();
    }

    public function test_weak_password_is_rejected_on_account_create(): void
    {
        $supervisor = $this->user('super_sec3', User::ROLE_SUPERVISOR);

        $this->actingAs($supervisor)->post('/supervisor/accounts', [
            'name' => 'Weak User',
            'username' => 'weak.user',
            'password' => 'password',
            'role' => 'teller',
            'teller_code' => 'POS 099',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['username' => 'weak.user']);
    }

    public function test_weak_password_is_rejected_on_password_reset(): void
    {
        $supervisor = $this->user('super_sec4', User::ROLE_SUPERVISOR);
        $teller = $this->user('teller_sec4', User::ROLE_TELLER);

        $this->actingAs($supervisor)
            ->post('/supervisor/accounts/'.$teller->id.'/password', ['password' => 'password'])
            ->assertSessionHasErrors('password');
    }

    public function test_csrf_is_enforced_on_state_changing_routes(): void
    {
        // CSRF is skipped while the app reports it is running unit tests, so
        // flip the environment to force the middleware to enforce tokens.
        $this->app->instance('env', 'production');
        $this->withMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);

        $supervisor = $this->user('super_csrf', User::ROLE_SUPERVISOR);

        $response = $this->actingAs($supervisor)
            ->post('/supervisor/accounts', [
                'name' => 'No CSRF',
                'username' => 'nocsrf',
                'password' => 'Password@123',
                'role' => 'teller',
                'teller_code' => 'POS 099',
            ]);

        $this->assertSame(419, $response->getStatusCode());
    }

    public function test_login_rate_limiter_blocks_after_repeated_failures(): void
    {
        $this->user('ratelimit_user', User::ROLE_SUPERVISOR);

        for ($i = 0; $i < 6; $i++) {
            $response = $this->post('/login', [
                'username' => 'ratelimit_user',
                'password' => 'wrong-password',
            ]);
        }

        // The final attempt must be blocked by the rate limiter.
        $this->assertStringContainsString(
            'Too many failed attempts',
            (string) (session('errors')?->first('username') ?? '')
        );
    }

    public function test_strict_device_binding_refuses_mismatched_fingerprint(): void
    {
        config(['pos.strict_device_binding' => true]);

        $supervisor = $this->user('super_db', User::ROLE_SUPERVISOR);

        $tellerUser = User::create([
            'name' => 'DB Teller',
            'username' => 'db_teller',
            'password' => 'Password@123',
            'role' => User::ROLE_TELLER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $workstation = \App\Models\Workstation::create([
            'code' => 'DB-001',
            'label' => 'DB Till',
            'device_uuid' => 'bound-device-uuid',
            'approved_at' => now(),
            'assigned_teller_id' => null,
        ]);

        $teller = \App\Models\TellerProfile::create([
            'user_id' => $tellerUser->id,
            'teller_code' => 'DB 001',
            'status' => 'active',
            'workstation_id' => $workstation->id,
        ]);
        $workstation->assigned_teller_id = $teller->id;
        $workstation->save();

        // Submitting a different device fingerprint must be refused.
        $this->post('/login', [
            'username' => 'db_teller',
            'password' => 'Password@123',
            'device_uuid' => 'different-device-uuid',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }
}
