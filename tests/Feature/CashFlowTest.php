<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_page_renders_for_teller(): void
    {
        $teller = User::create([
            'name' => 'Teller',
            'username' => 'pos01',
            'password' => 'password',
            'role' => User::ROLE_TELLER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($teller)->get(route('pos.cash'));
        $response->assertOk();
        $response->assertSee('Cash In');
        $response->assertSee('Cash Out');
    }

    public function test_cash_in_and_out_flow(): void
    {
        $teller = User::create([
            'name' => 'Teller',
            'username' => 'pos01',
            'password' => 'password',
            'role' => User::ROLE_TELLER,
            'status' => User::STATUS_ACTIVE,
        ]);

        // Cash in 100
        $r = $this->actingAs($teller)->post(route('pos.cash.in'), ['amount' => 100]);
        $r->assertOk();
        $r->assertSee('Cash In');

        // Cash out 40
        $r2 = $this->actingAs($teller)->post(route('pos.cash.out'), ['amount' => 40]);
        $r2->assertOk();
        $r2->assertSee('Cash Out');

        // Insufficient cash out
        $r3 = $this->actingAs($teller)->post(route('pos.cash.out'), ['amount' => 999999]);
        $r3->assertSessionHasErrors('amount');

        // Report renders
        $r4 = $this->actingAs($teller)->get(route('pos.cash.report'));
        $r4->assertOk();
        $r4->assertSee('CASH IN / OUT');
    }
}
