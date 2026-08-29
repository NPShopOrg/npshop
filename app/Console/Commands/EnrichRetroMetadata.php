<?php

namespace App\Console\Commands;

use App\Jobs\EnrichRetroMetadataJob;
use App\Services\Retro\RetroMetadataEnricher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EnrichRetroMetadata extends Command
{
    protected $signature = 'forwarders:enrich-metadata
        {--titleid= : Processa apenas um titleid}
        {--limit=500 : Limite de registros em lote}
        {--queue : Enfileira jobs ao inves de processar inline}
        {--from-library : Considera apenas titleids presentes na tabela games}
        {--only-missing : Processa apenas titleids sem metadata local}';

    protected $description = 'Enriquece metadados de jogos retro com persistencia local.';

    public function handle(RetroMetadataEnricher $enricher): int
    {
        $titleid = strtoupper(trim((string) $this->option('titleid')));
        $limit = max(1, (int) $this->option('limit'));
        $queue = (bool) $this->option('queue');
        $fromLibrary = (bool) $this->option('from-library');
        $onlyMissing = (bool) $this->option('only-missing');

        if ($titleid !== '') {
            if ($queue) {
                EnrichRetroMetadataJob::dispatch($titleid);
                $this->info("Job enfileirado para {$titleid}");
                return self::SUCCESS;
            }
            $res = $enricher->enrichByTitleId($titleid);
            $this->line(json_encode($res, JSON_UNESCAPED_UNICODE));
            return ($res['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
        }

        if ($fromLibrary) {
            $q = DB::table('games as g')
                ->join('forwarders as f', 'f.id', '=', 'g.titleid')
                ->selectRaw('DISTINCT f.id as id')
                ->orderBy('f.id');
        } else {
            $q = DB::table('forwarders')
                ->select('id')
                ->whereRaw("UPPER(id) LIKE '05%'")
                ->orderBy('id');
        }

        if ($onlyMissing) {
            if ($fromLibrary) {
                $q->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 'f.id');
            } else {
                $q->leftJoin('retro_game_metadata as rm', 'rm.titleid', '=', 'forwarders.id');
            }
            $q->whereNull('rm.titleid');
        }

        $rows = $q->limit($limit)->get();
        if ($rows->isEmpty()) {
            $this->warn('Nada para processar.');
            return self::SUCCESS;
        }

        $ok = 0;
        $fail = 0;
        $queued = 0;

        foreach ($rows as $row) {
            $id = strtoupper((string) $row->id);
            if ($queue) {
                EnrichRetroMetadataJob::dispatch($id);
                $queued++;
                continue;
            }

            $res = $enricher->enrichByTitleId($id);
            if ($res['ok'] ?? false) {
                $ok++;
            } else {
                $fail++;
            }
        }

        if ($queue) {
            $this->info("Jobs enfileirados: {$queued}");
        } else {
            $this->info("Concluido. OK={$ok} FAIL={$fail}");
        }

        return self::SUCCESS;
    }
}
