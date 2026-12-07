<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditHashChainTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_rows_are_hash_chained(): void
    {
        $audit = app(AuditService::class);

        $first = $audit->log('first.action', null, null, [], ['x' => 1]);
        $second = $audit->log('second.action', null, null, [], ['x' => 2]);

        $this->assertNotNull($first->row_hash);
        $this->assertNull($first->prev_hash);
        $this->assertSame($first->row_hash, $second->prev_hash);
        $this->assertNotSame($first->row_hash, $second->row_hash);
    }

    public function test_verify_chain_passes_for_intact_chain(): void
    {
        $audit = app(AuditService::class);

        $audit->log('a', null, null);
        $audit->log('b', null, null);
        $audit->log('c', null, null);

        $result = $audit->verifyChain();

        $this->assertSame(3, $result['checked']);
        $this->assertSame([], $result['issues']);
    }

    public function test_verify_chain_detects_payload_tampering(): void
    {
        $audit = app(AuditService::class);

        $audit->log('a', null, null, [], ['v' => 1]);
        $audit->log('b', null, null);

        // Tamper with a stored payload directly (bypassing the model guard).
        \Illuminate\Support\Facades\DB::table('audit_logs')
            ->where('id', 1)
            ->update(['after' => json_encode(['v' => 999])]);

        $result = $audit->verifyChain();

        $this->assertNotEmpty($result['issues']);
        $this->assertStringContainsString('payload does not match', $result['issues'][0]);
    }

    public function test_verify_chain_detects_broken_link(): void
    {
        $audit = app(AuditService::class);

        $audit->log('a', null, null);
        $audit->log('b', null, null);

        \Illuminate\Support\Facades\DB::table('audit_logs')
            ->where('id', 2)
            ->update(['prev_hash' => str_repeat('0', 64)]);

        $result = $audit->verifyChain();

        $this->assertNotEmpty($result['issues']);
        $this->assertStringContainsString('chain link is broken', implode(' ', $result['issues']));
    }

    public function test_audit_log_is_append_only(): void
    {
        $audit = app(AuditService::class);
        $log = $audit->log('a', null, null);

        $this->expectException(\RuntimeException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_signed_csv_export_and_verification(): void
    {
        $audit = app(AuditService::class);
        $audit->log('a', null, null, [], ['v' => 1]);
        $audit->log('b', null, null);

        $supervisor = \App\Models\User::create([
            'name' => 'Supervisor',
            'username' => 'sup_csv',
            'password' => 'Password@123',
            'role' => \App\Models\User::ROLE_SUPERVISOR,
            'status' => \App\Models\User::STATUS_ACTIVE,
        ]);

        $csv = $this->actingAs($supervisor)
            ->get(route('supervisor.audit.csv'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('# signature:', $csv);
        $this->assertStringContainsString('# algorithm: hmac-sha256', $csv);

        // Verify via endpoint with the CSV body.
        $response = $this->actingAs($supervisor)
            ->post(route('supervisor.audit.verify-csv'), ['csv' => $csv])
            ->assertOk()
            ->json();

        $this->assertTrue($response['valid']);

        // Tamper with the body but keep the old signature: verification must fail.
        $marker = "\n# signature: ";
        $pos = strpos($csv, $marker);
        $body = substr($csv, 0, $pos);
        $tail = substr($csv, $pos);
        $tampered = $body.'X'.$tail;

        $tamperedResponse = $this->actingAs($supervisor)
            ->post(route('supervisor.audit.verify-csv'), ['csv' => $tampered])
            ->assertOk()
            ->json();

        $this->assertFalse($tamperedResponse['valid']);
    }
}
