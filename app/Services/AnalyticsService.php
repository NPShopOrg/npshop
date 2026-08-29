<?php

namespace App\Services;

use App\Jobs\SendAnalyticsEventJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AnalyticsService
{
    private const ENDPOINT = 'https://www.google-analytics.com/mp/collect';

    private string $measurementId;
    private string $apiSecret;
    private float $timeout;
    private bool $queueEnabled;
    private ?string $queueConnection;
    private bool $enabled;

    public function __construct()
    {
        $config = config('services.google_analytics', []);

        $this->measurementId = (string) ($config['measurement_id'] ?? '');
        $this->apiSecret = (string) ($config['api_secret'] ?? '');
        $this->timeout = max(0.1, (float) ($config['timeout'] ?? 1));
        $this->queueEnabled = (bool) ($config['queue'] ?? false);
        $this->queueConnection = $config['queue_connection'] ?? null;
        $this->enabled = $this->measurementId !== '' && $this->apiSecret !== '';
    }

    public function track(string $eventName, array $params = [], array $options = []): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $payload = $this->buildPayload($eventName, $params, $options);

        if ($this->queueEnabled && empty($options['from_queue'])) {
            $dispatch = SendAnalyticsEventJob::dispatch($payload);
            if ($this->queueConnection) {
                $dispatch->onConnection($this->queueConnection);
            }
            return true;
        }

        return $this->sendPayload($payload);
    }

    public function sendPayload(array $payload): bool
    {
        if (!$this->enabled) {
            return false;
        }

        try {
            $url = self::ENDPOINT . '?' . http_build_query([
                'measurement_id' => $this->measurementId,
                'api_secret' => $this->apiSecret,
            ]);

            Http::timeout($this->timeout)
                ->acceptJson()
                ->post($url, $payload);

            return true;
        } catch (\Throwable $e) {
            Log::debug('GA4 event failed', ['exception' => $e->getMessage()]);
            return false;
        }
    }

    private function buildPayload(string $eventName, array $params, array $options): array
    {
        $request = app()->bound('request') ? request() : null;
        $userId = $this->resolveUserId($options);
        $clientId = $this->resolveClientId($options, $request);
        $deviceId = $this->resolveDeviceId($options, $request);

        $filteredParams = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            $filteredParams[$key] = $value;
        }

        $payload = [
            'client_id' => $clientId,
            'events' => [
                [
                    'name' => $eventName,
                    'params' => $filteredParams,
                ],
            ],
        ];

        if ($userId !== null) {
            $payload['user_id'] = (string) $userId;
        }

        $userProperties = $this->buildUserProperties($options, $clientId, $deviceId, $userId);
        if (!empty($userProperties)) {
            $payload['user_properties'] = $userProperties;
        }

        return $payload;
    }

    private function buildUserProperties(array $options, string $clientId, ?string $deviceId, ?string $userId): array
    {
        $properties = [
            'client_id' => ['value' => $clientId],
            'user_type' => ['value' => $userId ? 'user' : ($deviceId ? 'device' : 'anonymous')],
        ];

        if ($deviceId) {
            $properties['device_id'] = ['value' => $deviceId];
        }

        if (!empty($options['user_properties']) && is_array($options['user_properties'])) {
            foreach ($options['user_properties'] as $key => $value) {
                if (!is_scalar($value)) {
                    continue;
                }
                $properties[$key] = ['value' => (string) $value];
            }
        }

        return $properties;
    }

    private function resolveClientId(array $options, $request): string
    {
        if (!empty($options['client_id'])) {
            return (string) $options['client_id'];
        }

        if (!empty($options['device_id'])) {
            return (string) $options['device_id'];
        }

        if ($request) {
            $header = (string) $request->header('X-Client-ID', '');
            if ($header !== '') {
                return $header;
            }
        }

        if (app()->bound('request')) {
            $header = (string) request()->header('X-Client-ID', '');
            if ($header !== '') {
                return $header;
            }
        }

        return Str::uuid()->toString();
    }

    private function resolveDeviceId(array $options, $request): ?string
    {
        $candidate = $options['device_id'] ?? null;

        if (!$candidate && $request) {
            $candidate = $request->header('X-Device-ID');
        }

        if (!$candidate && app()->bound('request')) {
            $candidate = request()->header('X-Device-ID');
        }

        if (!$candidate) {
            return null;
        }

        $normalized = strtoupper(preg_replace('/[^A-F0-9]/i', '', (string) $candidate));

        return strlen($normalized) >= 16 ? $normalized : null;
    }

    private function resolveUserId(array $options): ?string
    {
        if (!empty($options['user_id'])) {
            return (string) $options['user_id'];
        }

        $user = auth()->user();
        if ($user) {
            return (string) $user->id;
        }

        return null;
    }
}
