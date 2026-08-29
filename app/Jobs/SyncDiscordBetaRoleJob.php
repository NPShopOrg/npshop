<?php

namespace App\Jobs;

use App\Exceptions\DiscordRateLimitedException;
use App\Models\User;
use App\Services\DiscordService;
use App\Services\HbAppUpdateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SyncDiscordBetaRoleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public int $timeout = 30;

    public function __construct(public int $userId)
    {
    }

    public function backoff(): array
    {
        return [15, 60, 180, 600];
    }

    public function handle(DiscordService $discordService, HbAppUpdateService $hbAppUpdateService): void
    {
        $user = User::withTrashed()->find($this->userId);
        if (!$user) {
            return;
        }

        if (!$discordService->isConfigured()) {
            return;
        }

        $discordId = trim((string) data_get($user, 'discord_id'));
        if ($discordId === '') {
            return;
        }

        $betaRoleId = trim((string) (config('services.discord.roles.beta_testers') ?: config('services.discord.roles.beta')));
        if ($betaRoleId === '') {
            return;
        }

        $isBeta = $this->resolveIsBeta($user, $hbAppUpdateService);

        try {
            if ($isBeta) {
                $discordService->assignRoleToUser($user, $betaRoleId);
                return;
            }

            $discordService->removeRoleFromUser($user, $betaRoleId);
        } catch (DiscordRateLimitedException $e) {
            $this->release($e->retryAfterSeconds());
        } catch (\Throwable $e) {
            Log::error('Failed to sync Discord beta role', [
                'user_id' => $user->id,
                'discord_id' => $discordId,
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function resolveIsBeta(User $user, HbAppUpdateService $hbAppUpdateService): bool
    {
        static $hasIsBetaColumn = null;

        if ($hasIsBetaColumn === null) {
            $hasIsBetaColumn = Schema::hasColumn('users', 'is_beta');
        }

        if ($hasIsBetaColumn) {
            return (bool) data_get($user, 'is_beta', false);
        }

        return $hbAppUpdateService->isBetaEligible($user, '');
    }
}
