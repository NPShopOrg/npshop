<?php

namespace App\Console\Commands;

use App\Services\CatalogIntegrity\CatalogIntegrityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Roda as checagens de integridade do catálogo (fontes truncadas/corrompidas,
 * chunk incompleto, temporários vazados) e cacheia o resultado pra área admin.
 * Agendado; loga um resumo quando encontra problema.
 */
class CatalogIntegrityCheckCommand extends Command
{
    protected $signature = 'nps:catalog-integrity {--json : Saída JSON}';

    protected $description = 'Verifica integridade do catálogo x B2 (fontes, chunk, temporários) e cacheia.';

    public function handle(CatalogIntegrityService $svc): int
    {
        $r = $svc->summary(fresh: true);

        if ($this->option('json')) {
            $this->line((string) json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        }

        $src = $r['source'];
        $this->info(sprintf('Integridade do catálogo — %d problema(s)', $r['issue_count']));
        $this->line(sprintf('  Temp leaks:    %d stale (%.1f MB) de %d dir(s) (%.1f MB total, resto = ativos)',
            $r['temp_leaks']['stale_count'], $r['temp_leaks']['stale_mb'],
            count($r['temp_leaks']['dirs']), $r['temp_leaks']['total_mb']));
        $this->line(sprintf('  Chunk preso:   %d torrent(s)', count($r['stuck_chunk'])));
        $this->line(sprintf('  Fontes: truncadas=%d nao-PFS0=%d orfas=%d (checadas=%d)',
            $src['truncated_count'], $src['not_pfs0_count'], $src['orphan_count'], $src['checked']));
        $this->line(sprintf('  Imagens quebradas: %d de %d recentes verificados',
            $r['images']['broken_count'], $r['images']['checked']));
        if (isset($r['chunk'])) {
            $c = $r['chunk'];
            $this->line(sprintf('  Chunk: base %d%% (%d/%d) · update %d%% (%d/%d) · dlc %d%% (%d/%d) · geral %d%%',
                $c['base']['percent'], $c['base']['done'], $c['base']['total'],
                $c['update']['percent'], $c['update']['done'], $c['update']['total'],
                $c['dlc']['percent'], $c['dlc']['done'], $c['dlc']['total'],
                $c['overall']['percent']));
        }

        if ($r['issue_count'] > 0) {
            Log::warning('catalog_integrity_issues', [
                'issue_count'   => $r['issue_count'],
                'temp_mb'       => $r['temp_leaks']['total_mb'],
                'stuck_chunk'   => count($r['stuck_chunk']),
                'truncated'     => $src['truncated_count'],
                'not_pfs0'      => $src['not_pfs0_count'],
                'orphan'        => $src['orphan_count'],
            ]);
        }

        return self::SUCCESS;
    }
}
