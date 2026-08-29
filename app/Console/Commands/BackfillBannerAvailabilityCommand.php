<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Popula games.has_banner verificando (HEAD) se o objeto site/images/{titleid}.jpg
 * existe de fato no B2/CDN. O banner largo falta em ~metade dos títulos; com esse
 * flag o resolvedor e o accessor do model devolvem o ícone direto (que existe em
 * ~100%), sem imagem quebrada — inclusive em background-image CSS.
 *
 * Idempotente e self-healing: como o caminho é derivável do titleid, rodar de novo
 * corrige quem passou a ter (ou perdeu) banner. Agende semanalmente.
 */
class BackfillBannerAvailabilityCommand extends Command
{
    protected $signature = 'nps:backfill-banner-availability
        {--only-unknown : Só verifica títulos com has_banner ainda NULL}
        {--chunk=400 : Títulos por lote}
        {--concurrency=30 : Requisições HEAD simultâneas}
        {--timeout=8 : Timeout por requisição (s)}
        {--dry-run : Não grava, só conta}';

    protected $description = 'Verifica no CDN quais banners de jogo existem e grava games.has_banner';

    public function handle(): int
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $concurrency = max(1, min(64, (int) $this->option('concurrency')));
        $timeout = max(2, (int) $this->option('timeout'));
        $onlyUnknown = (bool) $this->option('only-unknown');
        $dry = (bool) $this->option('dry-run');

        $base = DB::table('games')
            ->where('status', 'active')
            ->whereNotNull('titleid')
            ->where('titleid', '!=', '')
            ->when($onlyUnknown, fn ($q) => $q->whereNull('has_banner'));

        $total = (clone $base)->count();
        if ($total === 0) {
            $this->info('Nada a verificar.');
            return self::SUCCESS;
        }

        $this->info("Verificando banners de {$total} títulos (concorrência {$concurrency})" . ($dry ? ' [dry-run]' : ''));
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $exists = 0;
        $missing = 0;
        $updated = 0;

        // Percorre por id crescente para paginação estável mesmo com updates.
        $lastId = 0;
        while (true) {
            $rows = (clone $base)
                ->where('games.id', '>', $lastId)
                ->orderBy('games.id')
                ->limit($chunk)
                ->get(['id', 'titleid']);

            if ($rows->isEmpty()) {
                break;
            }
            $lastId = (int) $rows->last()->id;

            // Dedup por titleid dentro do lote (várias linhas podem compartilhar titleid).
            $byTid = [];
            foreach ($rows as $r) {
                $tid = strtoupper(trim((string) $r->titleid));
                if ($tid !== '') {
                    $byTid[$tid] = true;
                }
            }
            $tids = array_keys($byTid);

            $results = $this->headCheckMany($tids, $concurrency, $timeout);

            $presentTids = [];
            $absentTids = [];
            foreach ($results as $tid => $ok) {
                if ($ok) {
                    $presentTids[] = $tid;
                    $exists++;
                } else {
                    $absentTids[] = $tid;
                    $missing++;
                }
            }

            if (!$dry) {
                foreach (array_chunk($presentTids, 500) as $c) {
                    $updated += DB::table('games')->whereIn('titleid', $c)->update(['has_banner' => true]);
                }
                foreach (array_chunk($absentTids, 500) as $c) {
                    $updated += DB::table('games')->whereIn('titleid', $c)->update(['has_banner' => false]);
                }
            }

            $bar->advance($rows->count());
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Banners existentes: {$exists} | ausentes: {$missing} | linhas atualizadas: {$updated}");

        return self::SUCCESS;
    }

    /**
     * HEAD-check concorrente (curl_multi). Retorna [TITLEID => bool existe].
     *
     * @param  array<int,string>  $tids
     * @return array<string,bool>
     */
    private function headCheckMany(array $tids, int $concurrency, int $timeout): array
    {
        $out = [];
        foreach (array_chunk($tids, $concurrency) as $batch) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($batch as $tid) {
                $url = nps_b2_signed_url("site/images/{$tid}.jpg");
                if ($url === null) {
                    $out[$tid] = false;
                    continue;
                }
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_NOBODY => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_CONNECTTIMEOUT => $timeout,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$tid] = $ch;
            }

            $running = null;
            do {
                curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running > 0);

            foreach ($handles as $tid => $ch) {
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $out[$tid] = ($code >= 200 && $code < 400);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);
        }

        return $out;
    }
}
