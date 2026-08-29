<?php

namespace App\Services;

class DiscordStateService
{
    private const DEFAULT_TTL_SECONDS = 300;

    public function generate(array $data): string
    {
        $payload = [
            'intent' => $data['intent'] ?? null,
            'user_id' => (int) ($data['user_id'] ?? 0),
            'expires_at' => (int) ($data['expires_at'] ?? (time() + self::DEFAULT_TTL_SECONDS)),
        ];

        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($payloadJson === false) {
            $payloadJson = '{}';
        }

        $encodedPayload = $this->base64UrlEncode($payloadJson);
        $signature = hash_hmac('sha256', $encodedPayload, $this->signingKey());

        return $encodedPayload . '.' . $signature;
    }

    public function validate(string $state): ?array
    {
        $state = trim($state);
        if ($state === '' || !str_contains($state, '.')) {
            return null;
        }

        [$encodedPayload, $signature] = explode('.', $state, 2);
        if ($encodedPayload === '' || $signature === '') {
            return null;
        }

        $expected = hash_hmac('sha256', $encodedPayload, $this->signingKey());
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $decoded = $this->base64UrlDecode($encodedPayload);
        if ($decoded === null) {
            return null;
        }

        $payload = json_decode($decoded, true);
        if (!is_array($payload)) {
            return null;
        }

        $expiresAt = (int) ($payload['expires_at'] ?? 0);
        $userId = (int) ($payload['user_id'] ?? 0);
        if ($expiresAt <= 0 || $userId <= 0 || $expiresAt < time()) {
            return null;
        }

        return [
            'intent' => $payload['intent'] ?? null,
            'user_id' => $userId,
            'expires_at' => $expiresAt,
        ];
    }

    private function signingKey(): string
    {
        $appKey = (string) config('app.key');
        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        return $appKey;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): ?string
    {
        $normalized = strtr($encoded, '-_', '+/');
        $padding = strlen($normalized) % 4;
        if ($padding > 0) {
            $normalized .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($normalized, true);

        return $decoded === false ? null : $decoded;
    }
}
