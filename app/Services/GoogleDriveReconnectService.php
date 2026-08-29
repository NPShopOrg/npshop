<?php

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class GoogleDriveReconnectService
{
    public const PENDING_STATUS = 'pending_google_reauth';

    public function quarantineMissingMirrorGames(User $user): int
    {
        $count = 0;

        Game::query()
            ->where('user_id', $user->id)
            ->where('storage_provider', 'google')
            
            ->whereNull('deleted_at')
            ->chunkById(200, function ($games) use ($user, &$count) {
                foreach ($games as $game) {
                    if ($this->hasAccessibleMirror($game, $user)) {
                        continue;
                    }

                    $game->forceFill([
                        'status' => self::PENDING_STATUS,
                    ]);
                    $game->saveQuietly();
                    $game->deleteQuietly();
                    $count++;
                }
            });

        if ($count > 0) {
            Log::warning('Google invalid_grant quarantined games without mirrors', [
                'user_id' => $user->id,
                'count' => $count,
            ]);
        }

        return $count;
    }

    public function restoreQuarantinedGames(User $user): int
    {
        $restored = Game::withTrashed()
            ->where('user_id', $user->id)
            ->where('storage_provider', 'google')
            ->where('status', self::PENDING_STATUS)
            ->whereNotNull('deleted_at')
            ->get();

        foreach ($restored as $game) {
            $game->restoreQuietly();
            $game->forceFill([
                'status' => 'active',
            ]);
            $game->saveQuietly();
        }

        $count = $restored->count();
        if ($count > 0) {
            Log::info('Google reconnect restored quarantined games', [
                'user_id' => $user->id,
                'count' => $count,
            ]);
        }

        return $count;
    }

    public function pendingGamesCount(User $user): int
    {
        return Game::withTrashed()
            ->where('user_id', $user->id)
            ->where('storage_provider', 'google')
            ->where('status', self::PENDING_STATUS)
            ->whereNotNull('deleted_at')
            ->count();
    }

    private function hasAccessibleMirror(Game $game, User $owner): bool
    {
        $titleId = strtoupper(trim((string) ($game->titleid ?? '')));
        if ($titleId === '') {
            return false;
        }

        return Game::query()
            
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->where('user_id', '<>', $owner->id)
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            // game_shares deixou de ser requisito: basta outra cópia ativa do título.
            ->exists();
    }
}
