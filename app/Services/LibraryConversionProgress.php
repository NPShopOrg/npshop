<?php

namespace App\Services;

use App\Models\GameDlc;
use App\Models\GameUpdate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Progresso da "conversão da biblioteca" — o pipeline v3 (npshop:chunk-all-v3)
 * que converte cada NSP em formato chunkado (manifest.json + install.json + .bin).
 *
 * - TOTAL de candidatos: mesma regra do NpshopChunkAllV3Command::fetchCandidates()
 *   (Switch, ativo, storage b2, > 64 MiB), para base/update/dlc.
 * - CONVERTIDOS: conta os manifest.json já gerados localmente em
 *   storage/app/v3/games/<...>/{base,update,dlc}/manifest.json. A conversão roda
 *   neste host e mantém os manifests locais, então o número local espelha o B2.
 *
 * Resultado é cacheado (o denominador é um COUNT e o numerador um glob de disco).
 */
class LibraryConversionProgress
{
    private const MIN_SIZE = 64 * 1024 * 1024; // 64 MiB — igual ao chunker
    private const CACHE_KEY = 'library_conversion_progress';
    private const CACHE_TTL = 120; // segundos

    public function summary(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $base   = $this->bucket($this->baseTotal(),   $this->localManifestCount('base'));
            $update = $this->bucket($this->updateTotal(), $this->localManifestCount('update'));
            $dlc    = $this->bucket($this->dlcTotal(),    $this->localManifestCount('dlc'));

            $total = $base['total'] + $update['total'] + $dlc['total'];
            $done  = $base['done'] + $update['done'] + $dlc['done'];

            return [
                'base'        => $base,
                'update'      => $update,
                'dlc'         => $dlc,
                'overall'     => $this->bucket($total, $done),
                'in_progress' => $total > 0 && $done < $total,
                'updated_at'  => now()->toIso8601String(),
            ];
        });
    }

    private function bucket(int $total, int $done): array
    {
        $done    = max(0, min($done, $total)); // nunca passa de 100%
        $percent = $total > 0 ? (int) floor($done / $total * 100) : 100;

        return ['total' => $total, 'done' => $done, 'percent' => $percent];
    }

    private function baseTotal(): int
    {
        return DB::table('games')
            ->where('console', 'Switch')
            ->where('is_active', 1)
            ->whereNull('deleted_at')
            ->where('storage_provider', 'b2')
            ->whereNotNull('url')->where('url', '!=', '')
            ->whereRaw('CAST(fileSize AS UNSIGNED) > ?', [self::MIN_SIZE])
            ->distinct()
            ->count('titleid');
    }

    private function updateTotal(): int
    {
        return GameUpdate::query()
            ->join('games', function ($j) {
                $j->on('game_updates.base_title_id', '=', 'games.titleid')
                    ->where('games.console', 'Switch')
                    ->where('games.is_active', 1)
                    ->whereNull('games.deleted_at');
            })
            ->where('game_updates.storage_provider', 'b2')
            ->whereNotNull('game_updates.url')->where('game_updates.url', '!=', '')
            ->where('game_updates.size_bytes', '>', self::MIN_SIZE)
            ->distinct()
            ->count('game_updates.base_title_id'); // uma update (a mais nova) por base
    }

    private function dlcTotal(): int
    {
        return GameDlc::query()
            ->join('games', function ($j) {
                $j->on('game_dlcs.base_title_id', '=', 'games.titleid')
                    ->where('games.console', 'Switch')
                    ->where('games.is_active', 1)
                    ->whereNull('games.deleted_at');
            })
            ->where('game_dlcs.storage_provider', 'b2')
            ->whereNotNull('game_dlcs.url')->where('game_dlcs.url', '!=', '')
            ->where('game_dlcs.size_bytes', '>', self::MIN_SIZE)
            // por program_id (granularidade do manifest = games/<program_id>/dlc),
            // não por linha: program_ids duplicados travavam o dlc em 99% pra sempre.
            ->distinct()
            ->count('game_dlcs.program_id');
    }

    /**
     * Conta os manifest.json já gerados localmente para o tipo dado.
     * Estrutura: storage/app/v3/games/<id>/<type>/manifest.json
     */
    private function localManifestCount(string $type): int
    {
        $pattern = storage_path("app/v3/games/*/{$type}/manifest.json");
        $matches = glob($pattern, GLOB_NOSORT);

        return $matches ? count($matches) : 0;
    }
}
