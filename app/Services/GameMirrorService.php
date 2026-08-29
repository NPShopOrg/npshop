<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameShare;
use App\Support\StorageProviderCatalog;
use Illuminate\Support\Collection;

class GameMirrorService
{
    public const COMMUNITY_PROVIDERS = StorageProviderCatalog::COMMUNITY;

    /**
     * Retorna mirrors ativos (compartilhados e com game ativo) para um TitleID.
     */
    public function activeMirrorsByTitleId(
        string $titleId,
        ?int $excludeGameId = null,
        int $limit = 10,
        ?array $providers = null,
        array $with = ['game']
    ): Collection
    {
        if (trim($titleId) === '') {
            return collect();
        }

        $query = GameShare::query()
            ->where('is_active', true)
            ->whereHas('game', function ($q) use ($titleId, $excludeGameId, $providers) {
                $q
                    ->where('status', 'active')
                    ->whereRaw('LOWER(titleid) = ?', [strtolower($titleId)]);

                if (!is_null($excludeGameId)) {
                    $q->where('id', '!=', $excludeGameId);
                }

                if (!empty($providers)) {
                    $q->whereIn('storage_provider', array_values($providers));
                }
            })
            ->with($with)
            ->when(
                !empty($providers)
                && count(array_intersect(StorageProviderCatalog::premium(), array_map('strtolower', $providers))) > 0,
                function ($q) {
                    $premiumProviders = StorageProviderCatalog::premium();
                    $caseParts = [];
                    foreach ($premiumProviders as $index => $provider) {
                        $normalized = strtolower(trim((string) $provider));
                        if ($normalized === '') {
                            continue;
                        }
                        $caseParts[] = "WHEN '{$normalized}' THEN {$index}";
                    }
                    $caseSql = implode(' ', $caseParts);

                    $q->orderByRaw("
                        CASE (
                            SELECT LOWER(TRIM(g.storage_provider))
                            FROM games g
                            WHERE g.id = game_shares.game_id
                            LIMIT 1
                        )
                            {$caseSql}
                            ELSE 99
                        END ASC
                    ");
                }
            )
            ->orderByDesc('id')
            ->limit(max(1, $limit));

        return $query->get();
    }

    public function hasActiveMirror(Game $game): bool
    {
        $titleId = (string)($game->titleid ?? '');
        if ($titleId === '') {
            return false;
        }

        return GameShare::query()
            ->where('is_active', true)
            ->whereHas('game', function ($q) use ($titleId, $game) {
                $q
                    ->where('status', 'active')
                    ->where('titleid', $titleId)
                    ->where('id', '!=', $game->id);
            })
            ->exists();
    }
}
