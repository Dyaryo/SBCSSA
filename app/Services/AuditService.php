<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AuditService
{
    /**
     * Record an administrative / transactional action. Audit rows are never
     * updated or deleted by the application; each row is hash-chained to the
     * previous one so the trail can be externally verified.
     */
    public function log(
        string $action,
        ?Model $entity = null,
        ?User $actor = null,
        array $before = [],
        array $after = []
    ): AuditLog {
        $request = app()->runningInConsole() ? null : request();

        return DB::transaction(function () use ($action, $entity, $actor, $before, $after, $request) {
            $previous = AuditLog::orderByDesc('id')->lockForUpdate()->first();
            $prevHash = $previous?->row_hash;

            $createdAt = now();

            $row = [
                'actor_user_id' => $actor?->id,
                'actor_role' => $actor?->role,
                'action' => $action,
                'entity_type' => $entity ? class_basename($entity) : null,
                'entity_id' => $entity?->getKey(),
                'before' => $before ?: null,
                'after' => $after ?: null,
                'ip_address' => $request?->ip(),
                'workstation_id' => $request && $request->hasSession()
                    ? $request->session()->get('workstation_id')
                    : null,
                'created_at' => $createdAt,
            ];

            $row['prev_hash'] = $prevHash;
            $row['row_hash'] = $this->hashRow($row, $prevHash);

            return AuditLog::create($row);
        });
    }

    /**
     * Backfill hash-chain columns for rows created before chaining was enabled.
     * Safe to run repeatedly; rows that already have a hash are left untouched.
     */
    public function backfillHashes(): void
    {
        $previous = null;

        foreach (AuditLog::orderBy('id')->get() as $log) {
            if ($log->row_hash !== null) {
                $previous = $log->row_hash;

                continue;
            }

            $prevHash = $previous;
            $rowHash = $this->hashRow($this->rowPayload($log), $prevHash);

            DB::table('audit_logs')->where('id', $log->id)->update([
                'prev_hash' => $prevHash,
                'row_hash' => $rowHash,
            ]);

            $previous = $rowHash;
        }
    }

    /**
     * Re-hash every stored row and check the chain links.
     *
     * @return array{checked:int,issues:array<int,string>}
     */
    public function verifyChain(): array
    {
        $issues = [];
        $previousHash = null;
        $checked = 0;

        foreach (AuditLog::orderBy('id')->get() as $log) {
            $checked++;

            $expected = $this->hashRow($this->rowPayload($log), $log->prev_hash);

            if ($expected !== $log->row_hash) {
                $issues[] = "Audit row #{$log->id} payload does not match its hash.";
            }

            if ($log->prev_hash !== $previousHash) {
                $issues[] = "Audit row #{$log->id} chain link is broken.";
            }

            $previousHash = $log->row_hash;
        }

        return ['checked' => $checked, 'issues' => $issues];
    }

    /**
     * Build a CSV of the audit trail signed with an HMAC so the export can be
     * verified as untampered even after it leaves the system.
     */
    public function toSignedCsv(iterable $logs): string
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'id', 'created_at', 'actor_user_id', 'actor_role', 'action',
            'entity_type', 'entity_id', 'ip_address', 'workstation_id',
            'prev_hash', 'row_hash',
        ]);

        foreach ($logs as $log) {
            fputcsv($handle, [
                $log->id,
                $log->created_at?->toDateTimeString(),
                $log->actor_user_id,
                $log->actor_role,
                $log->action,
                $log->entity_type,
                $log->entity_id,
                $log->ip_address,
                $log->workstation_id,
                $log->prev_hash,
                $log->row_hash,
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        $signature = hash_hmac('sha256', $csv, (string) config('app.key'));

        return $csv."\n# signature: ".$signature."\n# algorithm: hmac-sha256\n";
    }

    /**
     * @param  array<string,mixed>  $row
     */
    private function hashRow(array $row, ?string $prevHash): string
    {
        $payload = [
            'prev_hash' => $prevHash ?? '',
            'actor_user_id' => $row['actor_user_id'],
            'actor_role' => $row['actor_role'],
            'action' => $row['action'],
            'entity_type' => $row['entity_type'],
            'entity_id' => $row['entity_id'],
            'before' => $this->jsonOrEmpty($row['before'] ?? null),
            'after' => $this->jsonOrEmpty($row['after'] ?? null),
            'ip_address' => $row['ip_address'],
            'workstation_id' => $row['workstation_id'],
            'created_at' => $row['created_at'] instanceof \DateTimeInterface
                ? $row['created_at']->format('Y-m-d H:i:s')
                : (string) $row['created_at'],
        ];

        $sortedPayload = $this->sortKeysRecursive($payload);

        return hash('sha256', json_encode($sortedPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return array<string,mixed>
     */
    private function rowPayload(AuditLog $log): array
    {
        return [
            'actor_user_id' => $log->actor_user_id,
            'actor_role' => $log->actor_role,
            'action' => $log->action,
            'entity_type' => $log->entity_type,
            'entity_id' => $log->entity_id,
            'before' => $log->before,
            'after' => $log->after,
            'ip_address' => $log->ip_address,
            'workstation_id' => $log->workstation_id,
            'created_at' => $log->created_at,
        ];
    }

    private function jsonOrEmpty(mixed $value): string
    {
        if ($value === null || $value === [] || $value === '') {
            return '';
        }

        $sorted = $this->sortKeysRecursive($value);

        return json_encode($sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function sortKeysRecursive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sorted = [];

        foreach ($value as $key => $item) {
            $sorted[$key] = $this->sortKeysRecursive($item);
        }

        ksort($sorted);

        return $sorted;
    }
}
