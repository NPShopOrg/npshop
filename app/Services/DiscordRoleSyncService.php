<?php

namespace App\Services;

use App\Models\DiscordRoleSyncRule;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DiscordRoleSyncService
{
    public function resolveRoleId(DiscordRoleSyncRule $rule): string
    {
        $directRoleId = trim((string) $rule->role_id);
        if ($directRoleId !== '') {
            return $directRoleId;
        }

        $configPath = trim((string) $rule->role_config_path);
        if ($configPath !== '') {
            return trim((string) config($configPath));
        }

        return '';
    }

    public function shouldHaveRole(User $user, DiscordRoleSyncRule $rule): bool
    {
        $type = trim((string) $rule->eligibility_type);

        // Tipos dinâmicos: user_has_badge:{slug}
        if (Str::startsWith($type, 'user_has_badge:')) {
            $badgeSlug = trim(Str::after($type, 'user_has_badge:'));
            return $this->hasBadge($user, $badgeSlug);
        }

        return match ($type) {
            'user_is_beta'       => $this->isBeta($user),
            'user_is_premium'    => $this->isPremium($user),
            'user_is_supporter'  => $this->isSupporter($user),
            'user_is_divulgador' => $this->isDivulgador($user),
            default              => false,
        };
    }

    private function isBeta(User $user): bool
    {
        static $hasIsBetaColumn = null;

        if ($hasIsBetaColumn === null) {
            $hasIsBetaColumn = Schema::hasColumn('users', 'is_beta');
        }

        if ($hasIsBetaColumn) {
            return (bool) data_get($user, 'is_beta', false);
        }

        return app(HbAppUpdateService::class)->isBetaEligible($user, '');
    }

    private function isPremium(User $user): bool
    {
        return $user->hasReachedAnnualSupport();
    }

    private function isSupporter(User $user): bool
    {
        return \App\Models\Donation::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['approved', 'paid'])
            ->whereNotNull('paid_at')
            ->exists();
    }

    private function isDivulgador(User $user): bool
    {
        return $user->isDivulgador();
    }

    private function hasBadge(User $user, string $slug): bool
    {
        if ($slug === '') {
            return false;
        }

        return $user->badges()
            ->where('badges.slug', $slug)
            ->where('badges.is_active', true)
            ->exists();
    }
}
