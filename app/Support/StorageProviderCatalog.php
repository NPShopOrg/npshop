<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Throwable;

class StorageProviderCatalog
{
    // Catalogo e B2 single-storage; google/onedrive permanecem apenas para saves.
    public const COMMUNITY = ['b2'];
    public const PREMIUM = ['b2'];
    private const PREMIUM_SETTING_KEY = 'premium_enabled_providers';
    private const PREMIUM_DEFAULT = ['b2'];

    public const PREMIUM_PRIORITY = [
        'b2' => 0,
    ];
    private const PREMIUM_CACHE_KEY = 'storage_provider_catalog:premium_enabled';

    public const COMMUNITY_PRIORITY = [
        'b2' => 0,
    ];

    public static function availablePremium(): array
    {
        return self::PREMIUM;
    }

    public static function premium(): array
    {
        try {
            return Cache::remember(self::PREMIUM_CACHE_KEY, now()->addSeconds(30), function (): array {
                $enabled = self::readEnabledPremiumFromSettings();
                if (empty($enabled)) {
                    $enabled = self::PREMIUM_DEFAULT;
                }

                $normalized = array_values(array_unique(array_filter(
                    array_map([self::class, 'normalize'], $enabled),
                    fn (string $provider) => in_array($provider, self::PREMIUM, true)
                )));

                if (empty($normalized)) {
                    $normalized = self::PREMIUM_DEFAULT;
                }

                return self::supportedPremiumProviders($normalized);
            });
        } catch (Throwable) {
            $enabled = self::readEnabledPremiumFromSettings();
            if (empty($enabled)) {
                $enabled = self::PREMIUM_DEFAULT;
            }

            $normalized = array_values(array_unique(array_filter(
                array_map([self::class, 'normalize'], $enabled),
                fn (string $provider) => in_array($provider, self::PREMIUM, true)
            )));

            if (empty($normalized)) {
                $normalized = self::PREMIUM_DEFAULT;
            }

            return self::supportedPremiumProviders($normalized);
        }
    }

    public static function community(): array
    {
        return self::COMMUNITY;
    }

    public static function isPremium(?string $provider): bool
    {
        return in_array(self::normalize($provider), self::premium(), true);
    }

    public static function isCommunity(?string $provider): bool
    {
        return in_array(self::normalize($provider), self::COMMUNITY, true);
    }

    public static function premiumPriority(?string $provider): int
    {
        $normalized = self::normalize($provider);
        $enabled = self::premium();
        $position = array_search($normalized, $enabled, true);
        if ($position !== false) {
            return (int) $position;
        }

        return self::PREMIUM_PRIORITY[$normalized] ?? 99;
    }

    public static function communityPriority(?string $provider): int
    {
        return self::COMMUNITY_PRIORITY[self::normalize($provider)] ?? 99;
    }

    public static function normalize(?string $provider): string
    {
        $normalized = strtolower(trim((string) $provider));

        return match ($normalized) {
            'backblaze', 'backblazeb2', 'backblaze_b2' => 'b2',
            default => $normalized,
        };
    }

    public static function visibilityLabel(?string $provider): string
    {
        $normalized = self::normalize($provider);

        if ($normalized === 'b2') {
            return 'B2';
        }

        return ucfirst($normalized ?: 'Comunitario');
    }

    private static function readEnabledPremiumFromSettings(): array
    {
        try {
            $raw = (string) Setting::get(self::PREMIUM_SETTING_KEY, '');
        } catch (Throwable) {
            return self::PREMIUM_DEFAULT;
        }

        if (trim($raw) === '') {
            return self::PREMIUM_DEFAULT;
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $csv = array_filter(array_map('trim', explode(',', $raw)));
        return !empty($csv) ? $csv : self::PREMIUM_DEFAULT;
    }

    /**
     * @param array<int,string> $providers
     * @return array<int,string>
     */
    private static function supportedPremiumProviders(array $providers): array
    {
        return array_values(array_unique(array_filter(
            array_map([self::class, 'normalize'], $providers),
            fn (string $provider) => in_array($provider, self::PREMIUM, true)
        )));
    }
}
