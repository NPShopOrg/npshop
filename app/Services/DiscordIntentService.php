<?php

namespace App\Services;

use App\Models\HbAppBetaAccess;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DiscordIntentService
{
    public function handle(User $user, string $intent): void
    {
        $intent = trim($intent);
        if ($intent === '') {
            return;
        }

        Log::info('Handling Discord intent', [
            'user_id' => $user->id,
            'intent' => $intent,
        ]);

        if ($intent === 'beta') {
            if (Schema::hasColumn('users', 'is_beta')) {
                $user->is_beta = true;
            }

            $this->grantHbAppBetaAccess($user);
        }

        if ($intent === 'premium') {
            if (Schema::hasColumn('users', 'is_premium')) {
                $user->setAttribute('is_premium', true);
            }

            if (Schema::hasColumn('users', 'premium_grant_lifetime')) {
                $user->premium_grant_lifetime = true;
            }
            if (Schema::hasColumn('users', 'premium_grant_source')) {
                $user->premium_grant_source = 'discord_intent';
            }
            if (Schema::hasColumn('users', 'premium_grant_note')) {
                $user->premium_grant_note = 'Granted via Discord OAuth intent.';
            }
            if (Schema::hasColumn('users', 'premium_granted_from')) {
                $user->premium_granted_from = Carbon::today();
            }
        }

        $user->save();
    }

    private function grantHbAppBetaAccess(User $user): void
    {
        if (!Schema::hasTable('hb_app_beta_accesses')) {
            return;
        }

        $access = HbAppBetaAccess::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereNull('device_id')
                    ->orWhereRaw('TRIM(COALESCE(device_id, "")) = ""');
            })
            ->orderByDesc('id')
            ->first();

        if ($access) {
            $access->fill([
                'device_id' => null,
                'expires_at' => null,
                'is_active' => true,
                'notes' => $access->notes ?: 'Granted via Discord OAuth intent.',
            ])->save();

            return;
        }

        HbAppBetaAccess::query()->create([
            'user_id' => $user->id,
            'device_id' => null,
            'expires_at' => null,
            'is_active' => true,
            'notes' => 'Granted via Discord OAuth intent.',
            'created_by' => null,
        ]);
    }
}
