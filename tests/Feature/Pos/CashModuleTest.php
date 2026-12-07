<?php

namespace Tests\Feature\Pos;

use App\Exceptions\AlreadyRedeemedException;
use App\Models\Till;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Pos\CashQrPayloadService;
use App\Services\Pos\CashQrRedemptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CashModuleTest extends TestCase
{
    use RefreshDatabase;

    private function makeTill(float $balance = 100.00): Till
    {
        return Till::create(['name' => 'Till 1', 'balance' => $balance]);
    }

    private function makeUser(): User
    {
        return User::create([
            'name' => 'Teller',
            'username' => 'teller1',
            'password' => 'password',
            'role' => User::ROLE_TELLER,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_insufficient_balance_blocks_cash_out(): void
    {
        $till = $this->makeTill(10.00);
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post(route('pos.cash.out'), [
            'till_id' => $till->id,
            'amount' => 50,
        ]);
        $response->assertSessionHasErrors('amount');

        $till->refresh();
        $this->assertEquals(10.00, (float) $till->balance);
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_valid_cash_out_debits_and_records_balances(): void
    {
        $till = $this->makeTill(100.00);
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post(route('pos.cash.out'), [
            'till_id' => $till->id,
            'amount' => 40,
        ]);
        $response->assertOk();

        $till->refresh();
        $this->assertEquals(60.00, (float) $till->balance);

        $tx = WalletTransaction::first();
        $this->assertEquals(100.00, (float) $tx->balance_before);
        $this->assertEquals(60.00, (float) $tx->balance_after);
        $this->assertEquals(40.00, (float) $tx->amount);
        $this->assertEquals(WalletTransaction::TYPE_CASH_OUT, $tx->type);
    }

    public function test_cash_qr_payload_verifies_and_rejects_tampered_amount(): void
    {
        $service = app(CashQrPayloadService::class);
        $payload = $service->generate(1, 'REF-1', WalletTransaction::TYPE_CASH_OUT, 40.00);

        $this->assertNotFalse($service->verify($payload));

        $tampered = str_replace('"amount":"40.00"', '"amount":"400.00"', $payload);
        $this->assertFalse($service->verify($tampered));
    }

    public function test_duplicate_idempotency_key_applies_debit_once(): void
    {
        $till = $this->makeTill(100.00);
        $user = $this->makeUser();
        $key = 'idem-123';

        $r1 = $this->actingAs($user)->post(route('pos.cash.out'), [
            'till_id' => $till->id,
            'amount' => 40,
            'idempotency_key' => $key,
        ]);
        $r1->assertOk();

        $r2 = $this->actingAs($user)->post(route('pos.cash.out'), [
            'till_id' => $till->id,
            'amount' => 40,
            'idempotency_key' => $key,
        ]);
        $r2->assertOk();

        $till->refresh();
        $this->assertEquals(60.00, (float) $till->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_qr_redeem_once_and_reject_second(): void
    {
        $till = $this->makeTill(100.00);
        $user = $this->makeUser();

        $tx = WalletTransaction::create([
            'till_id' => $till->id,
            'user_id' => $user->id,
            'type' => WalletTransaction::TYPE_CASH_OUT,
            'reference' => 'REF-REDEEM',
            'amount' => 40,
            'balance_before' => 100,
            'balance_after' => 60,
            'created_at' => now(),
        ]);

        $payload = app(CashQrPayloadService::class)->generate(
            $till->id, $tx->reference, $tx->type, (float) $tx->amount
        );

        $service = app(CashQrRedemptionService::class);

        $redeemed = $service->redeem($payload, $user);
        $this->assertNotNull($redeemed->redeemed_at);
        $this->assertEquals($user->id, $redeemed->redeemed_by_user_id);

        try {
            $service->redeem($payload, $user);
            $this->fail('Expected AlreadyRedeemedException');
        } catch (AlreadyRedeemedException $e) {
            $this->assertTrue(true);
        }

        // HTTP endpoint
        $resp = $this->actingAs($user)->post(route('pos.cash.qr.redeem'), ['payload' => $payload]);
        $resp->assertStatus(409);
    }

    public function test_qr_redeem_endpoint_success(): void
    {
        $till = $this->makeTill(100.00);
        $user = $this->makeUser();

        $tx = WalletTransaction::create([
            'till_id' => $till->id,
            'user_id' => $user->id,
            'type' => WalletTransaction::TYPE_CASH_OUT,
            'reference' => 'REF-REDEEM2',
            'amount' => 40,
            'balance_before' => 100,
            'balance_after' => 60,
            'created_at' => now(),
        ]);

        $payload = app(CashQrPayloadService::class)->generate(
            $till->id, $tx->reference, $tx->type, (float) $tx->amount
        );

        $resp = $this->actingAs($user)->post(route('pos.cash.qr.redeem'), ['payload' => $payload]);
        $resp->assertOk();
        $resp->assertJson(['message' => 'Redeemed successfully.']);
    }

    public function test_cash_report_renders(): void
    {
        $till = $this->makeTill(100.00);
        $user = $this->makeUser();
        $redeemer = User::create([
            'name' => 'Redeemer',
            'username' => 'redeemer1',
            'password' => 'password',
            'role' => User::ROLE_TELLER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $tx = WalletTransaction::create([
            'till_id' => $till->id,
            'user_id' => $user->id,
            'type' => WalletTransaction::TYPE_CASH_IN,
            'reference' => 'REF-RPT',
            'amount' => 50,
            'balance_before' => 100,
            'balance_after' => 150,
            'redeemed_at' => now(),
            'redeemed_by_user_id' => $redeemer->id,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('pos.cash.report', $till));
        $response->assertOk();
        $response->assertSee('CASH IN / OUT');
        $response->assertSee('Opening balance');
        $response->assertSee('Total cash in');
        $response->assertSee('Total cash out');
        $response->assertSee('Net movement');
        $response->assertSee('Closing balance');
        $response->assertSee('Redeemed');
        $response->assertSee($redeemer->name);
        $response->assertSee($tx->redeemed_at->format('Y-m-d H:i:s'));
    }
}
