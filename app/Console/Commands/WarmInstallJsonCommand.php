<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Pré-aquece o cache do install.json (install_manifest) de TODOS os itens chunkados.
 *
 * Por quê: o ticket embute o install.json inline via GameController::fetchV3InstallJson,
 * que faz um fetch B2 AO VIVO no momento do ticket. Sob carga (workers de chunk
 * martelando o B2) esse fetch estoura → install_manifest vazio → o NRO cai no
 * caminho LEGADO (NSP cru) → mas o NSP cru já foi DELETADO (migração de chunk) →
 * "BufferDataRange failed (offset=0 size=16)" / "não baixa" / "sumiu da biblioteca".
 *
 * Como o install.json é IMUTÁVEL, pré-populamos o cache (mesma chave/TTL que o
 * ticket lê) para que o ticket NUNCA precise do fetch ao vivo. Idempotente; roda
 * em shards. Chave: v3:install_json:<lower(canonTid)>:<type> (ver fetchV3InstallJson).
 */
class WarmInstallJsonCommand extends Command
{
    protected $signature = 'nps:warm-install-json
        {type=all : base|update|dlc|all}
        {--shards=1 : total de workers paralelos (CRC32 do titleid canônico)}
        {--shard=0 : índice deste worker, 0-based}
        {--ttl-days=30 : validade do cache em dias}
        {--force : re-busca e reescreve mesmo se já em cache}';

    protected $description = 'Pré-aquece o cache do install.json dos chunkados (elimina o fetch B2 ao vivo no ticket)';

    private const CHUNK_BASE = 'https://f005.backblazeb2.com/file/npshop';

    public function handle(): int
    {
        $type = strtolower((string) $this->argument('type'));
        $types = $type === 'all' ? ['base', 'update', 'dlc'] : [$type];
        foreach ($types as $t) {
            $this->warmType($t);
        }
        return self::SUCCESS;
    }

    private function warmType(string $type): void
    {
        // (canonTid, ...) dos itens chunkados por tipo — canonTid = o mesmo que o
        // ticket usa: base/update = titleid BASE; dlc = program_id DO DLC.
        if ($type === 'base') {
            $ids = DB::table('games')->whereNotNull('chunked_at')->where('storage_provider', 'b2')
                ->pluck('titleid');
        } elseif ($type === 'update') {
            $ids = DB::table('games')->whereNotNull('update_chunked_at')->where('storage_provider', 'b2')
                ->pluck('titleid');
        } else { // dlc
            $ids = DB::table('game_dlcs')->whereNotNull('chunked_at')->where('storage_provider', 'b2')
                ->pluck('program_id');
        }

        $shards = max(1, (int) $this->option('shards'));
        $shard = max(0, (int) $this->option('shard'));
        $ttl = now()->addDays(max(1, (int) $this->option('ttl-days')));
        $force = (bool) $this->option('force');

        $canon = $ids->map(fn ($t) => strtoupper(trim((string) $t)))->filter()->unique()
            ->filter(fn ($t) => $shards === 1 || (crc32(strtolower($t)) % $shards) === $shard)
            ->values();

        $this->info("=== {$type} : {$canon->count()} itens (shard {$shard}/{$shards}) ===");
        $bar = $this->output->createProgressBar($canon->count());
        $bar->start();

        $warmed = 0; $skipped = 0; $failed = 0;
        foreach ($canon as $tid) {
            $key = "v3:install_json:" . strtolower($tid) . ":{$type}";
            if (!$force && Cache::has($key)) {
                $skipped++;
                $bar->advance();
                continue;
            }
            $url = self::CHUNK_BASE . "/games/{$tid}/{$type}/install.json";
            try {
                $resp = Http::timeout(15)->retry(4, 400, throw: false)->get($url);
                if ($resp->successful()) {
                    $j = $resp->json();
                    if (is_array($j) && !empty($j['contents']) && is_array($j['contents'])) {
                        Cache::put($key, $j, $ttl);
                        $warmed++;
                        $bar->advance();
                        continue;
                    }
                }
                $failed++;
            } catch (\Throwable) {
                $failed++;
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->line("  aquecidos: {$warmed} · já em cache: {$skipped} · falhas: {$failed}");
    }
}
