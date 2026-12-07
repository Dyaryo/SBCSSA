<?php

namespace App\Services\Pos;

class CashQrPayloadService
{
    public const VERSION = 1;

    /**
     * Generate a signed QR payload JSON string.
     */
    public function generate(int $tillId, string $txRef, string $type, $amount): string
    {
        $payload = [
            'v' => self::VERSION,
            'tx_ref' => $txRef,
            'type' => $type,
            'till_id' => $tillId,
            'amount' => number_format((float) $amount, 2, '.', ''),
            'ts' => now()->toIso8601String(),
        ];

        $canonical = $this->canonical($payload);
        $payload['sig'] = hash_hmac('sha256', $canonical, (string) config('app.key'));

        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Verify a payload. Returns the decoded array on success, false otherwise.
     */
    public function verify(string $payload): array|false
    {
        $data = json_decode($payload, true);

        if (!is_array($data) || !isset($data['sig']) || !is_string($data['sig'])) {
            return false;
        }

        $required = ['v', 'tx_ref', 'type', 'till_id', 'amount', 'ts'];
        foreach ($required as $key) {
            if (!array_key_exists($key, $data)) {
                return false;
            }
        }

        $sig = $data['sig'];
        unset($data['sig']);

        // Amount must be formatted to 2 decimals.
        if (!preg_match('/^\d+\.\d{2}$/', (string) $data['amount'])) {
            return false;
        }

        $canonical = $this->canonical($data);
        $expected = hash_hmac('sha256', $canonical, (string) config('app.key'));

        if (!hash_equals($expected, $sig)) {
            return false;
        }

        return $data;
    }

    private function canonical(array $data): string
    {
        ksort($data);

        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
