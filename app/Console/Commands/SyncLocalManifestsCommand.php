<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reconcilia os manifests LOCAIS com a verdade do B2.
 *
 * O progresso do site (LibraryConversionProgress) conta manifest.json em
 * storage/app/v3/games/<...>/<type>/manifest.json. Jogos que o chunker "pulou"
 * porque JÁ estavam chunkados no B2 (ou chunkados noutro host) não têm cópia
 * local → ficam subcontados e o % nunca fecha 100%.
 *
 * Este comando: p/ cada candidato (>64MiB) sem manifest local, baixa o manifest
 * do CDN se ele existir no B2 e grava local. Não falseia nada — só materializa
 * localmente o que comprovadamente já existe no B2.
 */
class SyncLocalManifestsCommand extends Command
{
    protected $signature = 'nps:chunk-sync-local
        {--concurrency=40 : Downloads simultâneos}
        {--timeout=15 : Timeout por requisição (s)}
        {--dry-run : Só conta o que baixaria}';

    protected $description = 'Baixa p/ local os manifests de jogos já chunkados no B2 (corrige o % do site)';

    private const MIN_SIZE = 64 * 1024 * 1024;

    public function handle(): int
    {
        $concurrency = max(1, min(64, (int) $this->option('concurrency')));
        $timeout = max(3, (int) $this->option('timeout'));
        $dry = (bool) $this->option('dry-run');

        // (manifestKey) de todos os candidatos, por tipo.
        $keys = array_merge(
            $this->baseKeys(),
            $this->updateKeys(),
            $this->dlcKeys(),
        );

        // Só os que faltam localmente.
        $missing = [];
        foreach ($keys as $key) {
            $local = storage_path('app/v3/' . $key);
            if (!is_file($local)) {
                $missing[$key] = $local;
            }
        }

        $this->info(sprintf(
            'Candidatos: %d | com manifest local: %d | faltando local: %d%s',
            count($keys),
            count($keys) - count($missing),
            count($missing),
            $dry ? ' [dry-run]' : ''
        ));

        if (empty($missing)) {
            $this->info('Nada a sincronizar.');
            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar(count($missing));
        $bar->start();

        $pulled = 0;
        $absent = 0;

        foreach (array_chunk($missing, $concurrency, true) as $batch) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($batch as $key => $local) {
                $ch = curl_init($this->cdnBase() . $key);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_CONNECTTIMEOUT => $timeout,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$key] = [$ch, $local];
            }

            $running = null;
            do {
                curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running > 0);

            foreach ($handles as $key => [$ch, $local]) {
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $body = curl_multi_getcontent($ch);
                if ($code === 200 && is_string($body) && $body !== '' && $this->looksLikeJson($body)) {
                    if (!$dry) {
                        @mkdir(dirname($local), 0775, true);
                        file_put_contents($local, $body);
                    }
                    $pulled++;
                } else {
                    // 404 = ainda não chunkado no B2 (candidato pendente de verdade).
                    $absent++;
                }
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            $bar->advance(count($batch));
        }

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf(
            '%s: %d | ainda não chunkados no B2 (pendentes reais): %d',
            $dry ? 'Baixaria' : 'Manifests sincronizados p/ local',
            $pulled,
            $absent
        ));

        return self::SUCCESS;
    }

    private function looksLikeJson(string $s): bool
    {
        $s = ltrim($s);
        return $s !== '' && ($s[0] === '{' || $s[0] === '[');
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }

    /** @return array<int,string> */
    private function baseKeys(): array
    {
        return DB::table('games')
            ->where('console', 'Switch')->where('is_active', 1)->whereNull('deleted_at')
            ->where('storage_provider', 'b2')
            ->whereNotNull('url')->where('url', '!=', '')
            ->whereRaw('CAST(fileSize AS UNSIGNED) > ?', [self::MIN_SIZE])
            ->distinct()->pluck('titleid')
            ->map(fn ($t) => "games/{$t}/base/manifest.json")->all();
    }

    /** @return array<int,string> */
    private function updateKeys(): array
    {
        return DB::table('game_updates')
            ->join('games', function ($j) {
                $j->on('game_updates.base_title_id', '=', 'games.titleid')
                    ->where('games.console', 'Switch')->where('games.is_active', 1)->whereNull('games.deleted_at');
            })
            ->where('game_updates.storage_provider', 'b2')
            ->whereNotNull('game_updates.url')->where('game_updates.url', '!=', '')
            ->where('game_updates.size_bytes', '>', self::MIN_SIZE)
            ->distinct()->pluck('game_updates.base_title_id')
            ->map(fn ($t) => "games/{$t}/update/manifest.json")->all();
    }

    /** @return array<int,string> */
    private function dlcKeys(): array
    {
        return DB::table('game_dlcs')
            ->join('games', function ($j) {
                $j->on('game_dlcs.base_title_id', '=', 'games.titleid')
                    ->where('games.console', 'Switch')->where('games.is_active', 1)->whereNull('games.deleted_at');
            })
            ->where('game_dlcs.storage_provider', 'b2')
            ->whereNotNull('game_dlcs.url')->where('game_dlcs.url', '!=', '')
            ->where('game_dlcs.size_bytes', '>', self::MIN_SIZE)
            ->pluck('game_dlcs.program_id')
            ->map(fn ($t) => "games/{$t}/dlc/manifest.json")->all();
    }
}
