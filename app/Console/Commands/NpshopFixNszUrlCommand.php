<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Corrige títulos chunkados cujo `url` no catálogo ainda aponta pro .nsz de origem.
 *
 * O ticket rejeita provider=b2 com package_format != nsp (GameController ~2643) —
 * o formato é inferido da EXTENSÃO do url. Título ingerido a partir de um .nsz
 * mantém esse url mesmo depois de chunkado, então o console recebe
 * `invalid_package_format` e o download nem começa, apesar dos chunks estarem
 * publicados e íntegros no CDN.
 *
 * O url também é a fonte de onde o ticket deriva o diretório dos chunks
 * (GameController::v3ChunkPaths), então apontá-lo pro caminho canônico
 * games/<TID>/<type>/<TID>.nsp conserta as duas coisas de uma vez.
 *
 * Só reescreve quando o manifest v3 existe de fato no destino — sem isso o título
 * passaria do erro de formato pra um 404 mais adiante, o que é pior de diagnosticar.
 */
class NpshopFixNszUrlCommand extends Command
{
    protected $signature = 'npshop:fix-nsz-url
        {--fix    : Aplica (sem isso, só lista)}
        {--type=all : base|update|dlc|all}';

    protected $description = 'Aponta o url de títulos chunkados que ainda referenciam .nsz para o caminho canônico dos chunks.';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');
        $type = strtolower((string) $this->option('type'));
        $types = $type === 'all' ? ['base', 'update', 'dlc'] : [$type];

        $fixed = 0;
        $skipped = 0;
        $pending = 0;

        foreach ($types as $t) {
            [$table, $tidCol, $dirCol] = match ($t) {
                'base'   => ['games', 'titleid', 'titleid'],
                'update' => ['game_updates', 'program_id', 'base_title_id'],
                'dlc'    => ['game_dlcs', 'program_id', 'program_id'],
            };

            $q = DB::table($table)->where('storage_provider', 'b2')->where('url', 'like', '%.nsz');
            if (Schema::hasColumn($table, 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            $rows = $q->get();

            $this->info(strtoupper($t) . ": {$rows->count()} com url .nsz");

            foreach ($rows as $r) {
                $tid = strtoupper(trim((string) $r->{$tidCol}));
                $dir = strtoupper(trim((string) $r->{$dirCol}));
                if (!preg_match('/^[0-9A-F]{16}$/', $tid) || !preg_match('/^[0-9A-F]{16}$/', $dir)) {
                    $skipped++;
                    continue;
                }

                // Só reescreve se os chunks existem mesmo — senão troca um erro por outro.
                $manifestUrl = $this->cdnBase() . "games/{$dir}/{$t}/manifest.json";
                try {
                    $ok = Http::timeout(15)->get($manifestUrl)->successful();
                } catch (\Throwable) {
                    $ok = false;
                }
                if (!$ok) {
                    $this->line("  <fg=yellow>pula</> {$tid} ({$t}) — sem manifest v3 em games/{$dir}/{$t}");
                    $skipped++;
                    continue;
                }

                $newUrl = "games/{$dir}/{$t}/{$tid}.nsp";
                $this->line("  {$tid} ({$t})");
                $this->line("     de : " . substr((string) $r->url, 0, 76));
                $this->line("     pra: {$newUrl}");

                if (!$fix) {
                    $pending++;
                    continue;
                }

                $upd = ['url' => $newUrl, 'updated_at' => now()];
                if (Schema::hasColumn($table, 'filename'))      $upd['filename'] = "{$tid}.nsp";
                if (Schema::hasColumn($table, 'drive_file_id')) $upd['drive_file_id'] = $newUrl;

                DB::table($table)->where('id', $r->id)->update($upd);
                $fixed++;
            }
        }

        if ($fix && $fixed > 0) {
            \App\Services\Catalog\CatalogCacheVersion::bump();
        }

        $this->newLine();
        $this->info($fix
            ? "corrigidos={$fixed}  pulados={$skipped}  (cache do catálogo bumpado)"
            : "a corrigir={$pending}  pulados={$skipped}  — rode com --fix");

        return self::SUCCESS;
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }
}
