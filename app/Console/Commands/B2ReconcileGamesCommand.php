<?php

namespace App\Console\Commands;

use App\Models\Game;
use Illuminate\Console\Command;

/**
 * Concilia a tabela `games` com o que realmente existe no B2 (via CDN).
 * Cada jogo b2 ativo deveria ter OU o manifest v3 (chunkado) OU o NSP cheio.
 * Órfão = nenhum dos dois → o download dá "arquivo não encontrado".
 *
 * Reporta as categorias e, opcionalmente, lista/desativa os órfãos.
 */
class B2ReconcileGamesCommand extends Command
{
    protected $signature = 'nps:b2-reconcile-games
        {--concurrency=40   : HEADs simultâneos}
        {--timeout=10       : Timeout por HEAD (s)}
        {--list-orphans     : Lista os titleids órfãos}
        {--deactivate-orphans : is_active=0 nos órfãos (somem do catálogo)}
        {--trust-chunked    : Confia no chunked_at (pula HEAD do manifest, só checa NSP dos não-chunkados)}
        {--limit=0          : Só os N primeiros (0 = todos)}';

    protected $description = 'Concilia games x B2 (manifest/NSP) e acha órfãos sem arquivo';

    public function handle(): int
    {
        $concurrency = max(1, min(64, (int) $this->option('concurrency')));
        $timeout = max(3, (int) $this->option('timeout'));

        $q = Game::query()->where('storage_provider', 'b2')->where('is_active', 1)->whereNull('deleted_at')
            ->select(['id', 'titleid', 'url', 'title', 'filename', 'chunked_at']);
        if (($lim = (int) $this->option('limit')) > 0) {
            $q->limit($lim);
        }
        $games = $q->get();
        $trustChunked = (bool) $this->option('trust-chunked');
        $this->info("Conciliando {$games->count()} games b2 ativos com o B2...");

        // Pass 1: manifest v3 (games/<TID>/base/manifest.json).
        // Com --trust-chunked: chunked_at != null já conta como manifest (pula HEAD).
        $hasManifest = [];
        $manifestUrls = [];
        foreach ($games as $g) {
            if ($trustChunked) {
                // chunked_at != null → confia (tem manifest); não-chunkado pula
                // o manifest e vai direto pro NSP na pass 2.
                if ($g->chunked_at !== null) {
                    $hasManifest[$g->id] = true;
                }
                continue;
            }
            $tid = strtoupper(trim((string) $g->titleid));
            if (preg_match('/^[0-9A-F]{16}$/', $tid)) {
                $manifestUrls[$g->id] = $this->cdnBase() . "games/{$tid}/base/manifest.json";
            }
        }
        if ($manifestUrls !== []) {
            $hasManifest += $this->headBatch($manifestUrls, $concurrency, $timeout, 'manifest');
        }

        // Pass 2: NSP (game->url) só pra quem não tem manifest
        $nspUrls = [];
        foreach ($games as $g) {
            if (!empty($hasManifest[$g->id])) {
                continue;
            }
            $url = trim((string) $g->url);
            if ($url !== '') {
                $nspUrls[$g->id] = $this->cdnBase() . ltrim($url, '/');
            }
        }
        $hasNsp = $this->headBatch($nspUrls, $concurrency, $timeout, 'nsp');

        // Candidatos a órfão (nem manifest nem NSP na 1ª passada).
        $candidates = [];
        foreach ($games as $g) {
            if (empty($hasManifest[$g->id]) && empty($hasNsp[$g->id])) {
                $candidates[$g->id] = $g;
            }
        }

        // RE-VERIFICAÇÃO: falha de HEAD sob carga (CDN throttle/timeout) gera
        // falso 404. Re-checa cada candidato 2x (serial, timeout maior) e só
        // mantém como órfão quem falha de novo — evita falso-positivo.
        $confirmedOrphan = [];
        if ($candidates !== []) {
            $this->newLine();
            $this->line('  Re-verificando ' . count($candidates) . ' candidatos a órfão...');
            foreach ($candidates as $id => $g) {
                $tid = strtoupper(trim((string) $g->titleid));
                $urls = array_filter([
                    preg_match('/^[0-9A-F]{16}$/', $tid) ? $this->cdnBase() . "games/{$tid}/base/manifest.json" : null,
                    trim((string) $g->url) !== '' ? $this->cdnBase() . ltrim((string) $g->url, '/') : null,
                ]);
                $exists = false;
                foreach ($urls as $u) {
                    for ($try = 0; $try < 2 && !$exists; $try++) {
                        $ch = curl_init($u);
                        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 15]);
                        curl_exec($ch);
                        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        curl_close($ch);
                        if ($code >= 200 && $code < 300) {
                            $exists = true;
                        }
                    }
                    if ($exists) {
                        break;
                    }
                }
                if (!$exists) {
                    $confirmedOrphan[$id] = $g;
                }
            }
        }

        // Categoriza
        $chunked = $nspOnly = 0;
        foreach ($games as $g) {
            if (!empty($hasManifest[$g->id])) {
                $chunked++;
            } elseif (!empty($hasNsp[$g->id])) {
                $nspOnly++;
            }
        }
        $orphanList = array_values($confirmedOrphan);
        $orphans = count($orphanList);

        $this->newLine();
        $this->info(sprintf('Chunkado (manifest no B2): %d', $chunked));
        $this->info(sprintf('NSP cheio no B2:           %d', $nspOnly));
        $this->warn(sprintf('ÓRFÃOS (nenhum arquivo):   %d', $orphans));

        if ($orphans > 0 && $this->option('list-orphans')) {
            $this->newLine();
            foreach ($orphanList as $g) {
                $this->line(sprintf('  %s  %s', $g->titleid, mb_substr((string) ($g->title ?: $g->filename), 0, 50)));
            }
        }

        if ($orphans > 0 && $this->option('deactivate-orphans')) {
            $ids = array_map(fn ($g) => $g->id, $orphanList);
            foreach (array_chunk($ids, 500) as $batch) {
                Game::whereIn('id', $batch)->update(['is_active' => 0]);
            }
            // Mass update do query builder nao dispara eventos de model -> invalida o catalogo aqui.
            \App\Services\Catalog\CatalogCacheVersion::bump();
            $this->warn("Desativados {$orphans} órfãos (is_active=0).");
        }

        return self::SUCCESS;
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }

    /**
     * HEAD concorrente. @param array<int,string> $urls (id=>url)
     * @return array<int,bool> id=>existe(2xx)
     */
    private function headBatch(array $urls, int $concurrency, int $timeout, string $label): array
    {
        $result = [];
        if ($urls === []) {
            return $result;
        }
        $bar = $this->output->createProgressBar(count($urls));
        $bar->setFormat("  {$label}: %current%/%max% [%bar%]");
        $bar->start();

        foreach (array_chunk($urls, $concurrency, true) as $batch) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($batch as $id => $url) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_NOBODY => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_CONNECTTIMEOUT => $timeout,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$id] = $ch;
            }
            $running = null;
            do {
                curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running > 0);

            foreach ($handles as $id => $ch) {
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $result[$id] = ($code >= 200 && $code < 300);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);
            $bar->advance(count($batch));
        }
        $bar->finish();
        $this->newLine();
        return $result;
    }
}
