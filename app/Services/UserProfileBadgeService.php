<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\Donation;
use App\Models\User;

class UserProfileBadgeService
{
    public const TYPE_PADRAO = 'padrao';
    public const TYPE_PREMIUM = 'premium';
    public const TYPE_DIVULGADOR = 'divulgador';
    public const TYPE_APOIADOR = 'apoiador';

    /**
     * @return array<int,string>
     */
    public static function allowedTypes(): array
    {
        return [
            self::TYPE_PADRAO,
            self::TYPE_PREMIUM,
            self::TYPE_DIVULGADOR,
            self::TYPE_APOIADOR,
        ];
    }

    public function sync(User $user, ?string $forcedType = null): void
    {
        $type = $this->resolveType($user, $forcedType);
        if ($type !== (string) $user->type) {
            $user->type = $type;
            $user->saveQuietly();
        }

        $badgeMap = $this->ensureProfileBadges();
        $targetSlug = $this->badgeSlugForType($type);
        $targetBadgeId = $badgeMap[$targetSlug] ?? null;
        if (!$targetBadgeId) {
            return;
        }

        $allProfileBadgeIds = array_values($badgeMap);
        $removeIds = array_values(array_diff($allProfileBadgeIds, [$targetBadgeId]));

        $user->badges()->syncWithoutDetaching([
            $targetBadgeId => ['earned_at' => now()],
        ]);

        if (!empty($removeIds)) {
            $user->badges()->wherePivotIn('badge_id', $removeIds)->detach();
        }

        if (
            empty($user->primary_badge_id)
            || in_array((int) $user->primary_badge_id, $allProfileBadgeIds, true)
        ) {
            $user->primary_badge_id = $targetBadgeId;
            $user->saveQuietly();
        }
    }

    private function resolveType(User $user, ?string $forcedType = null): string
    {
        $forced = trim(strtolower((string) $forcedType));
        if ($forced === self::TYPE_DIVULGADOR) {
            return self::TYPE_DIVULGADOR;
        }

        $current = trim(strtolower((string) $user->type));
        if ($current === self::TYPE_DIVULGADOR) {
            return self::TYPE_DIVULGADOR;
        }

        if ($user->hasReachedAnnualSupport()) {
            return self::TYPE_PREMIUM;
        }

        if (in_array($forced, self::allowedTypes(), true)) {
            return $forced;
        }

        $hasDonation = Donation::query()
            ->where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->exists();

        if ($hasDonation) {
            return self::TYPE_APOIADOR;
        }

        return self::TYPE_PADRAO;
    }

    private function badgeSlugForType(string $type): string
    {
        return match ($type) {
            self::TYPE_PREMIUM => 'perfil-premium',
            self::TYPE_DIVULGADOR => 'perfil-divulgador',
            self::TYPE_APOIADOR => 'perfil-apoiador',
            default => 'perfil-padrao',
        };
    }

    /**
     * @return array<string,int>
     */
    private function ensureProfileBadges(): array
    {
        $definitions = [
            'perfil-padrao' => [
                'name' => 'Padrao',
                'description' => 'Perfil padrão da comunidade',
                'icon' => 'bi-person',
                'color' => '#334155',
                'bg_color' => '#e2e8f0',
                'priority' => 10,
            ],
            'perfil-premium' => [
                'name' => 'Premium',
                'description' => 'Acesso premium ativo',
                'icon' => 'bi-stars',
                'color' => '#92400e',
                'bg_color' => '#fef3c7',
                'priority' => 50,
            ],
            'perfil-divulgador' => [
                'name' => 'Divulgador',
                'description' => 'Parceiro de divulgação NPShop',
                'icon' => 'bi-megaphone',
                'color' => '#065f46',
                'bg_color' => '#d1fae5',
                'priority' => 60,
            ],
            'perfil-apoiador' => [
                'name' => 'Apoiador',
                'description' => 'Contribuiu com o projeto',
                'icon' => 'bi-heart',
                'color' => '#9d174d',
                'bg_color' => '#fce7f3',
                'priority' => 40,
            ],
        ];

        $map = [];
        foreach ($definitions as $slug => $attrs) {
            $badge = Badge::query()->firstOrCreate(
                ['slug' => $slug],
                $attrs + ['is_active' => true]
            );

            if (!$badge->is_active) {
                $badge->is_active = true;
                $badge->save();
            }

            $map[$slug] = (int) $badge->id;
        }

        return $map;
    }
}
