<?php

namespace App\Console\Commands;

use App\Services\Pipeline\RepairMarker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Fila humana dos relatos de reparo (POST /api/pipeline/report-repair).
 *
 * O relato é SUSPEITA vinda de cliente não-confiável — nada foi desativado. Aqui
 * o humano vê, confirma, descarta, ou (o caminho barato) conserta:
 *
 *   --fix  roda `npshop:audit-install-map --fix` só nos títulos relatados. Na
 *          maioria dos casos os CHUNKS estão certos e só o install.json (~6 KB)
 *          está errado: o audit relê o NSP dos próprios chunks publicados (uns
 *          poucos KB de Range requests), reextrai o mapa e republica o JSON.
 *          Zero upload, zero byte grande movido, nenhum contribuidor envolvido.
 *
 *   --validate  roda `npshop:validate-title` (caro: baixa tudo) pra confirmar
 *               integridade de ponta a ponta quando o --fix não resolveu.
 */
class NpshopRepairQueueCommand extends Command
{
    protected $signature = 'npshop:repair-queue
        {--status=open : open|confirmed|dismissed|repaired|all}
        {--limit=50    : Máximo de relatos listados/processados}
        {--fix         : Tenta consertar republicando o install.json a partir dos chunks}
        {--validate    : Roda npshop:validate-title nos títulos relatados (CARO)}
        {--confirm=    : Marca o relato ID como confirmado (fica marcado pra reparo)}
        {--dismiss=    : Marca o relato ID como falso positivo e TIRA a marca}';

    protected $description = 'Lista e resolve os relatos de conteúdo publicado que precisa de reparo.';

    public function handle(RepairMarker $marker): int
    {
        if ($id = (int) $this->option('confirm')) {
            return $this->resolveOne($id, 'confirmed', 'confirmado manualmente', $marker, false);
        }
        if ($id = (int) $this->option('dismiss')) {
            return $this->resolveOne($id, 'dismissed', 'falso positivo', $marker, true);
        }

        $status = (string) $this->option('status');
        $rows = DB::table('repair_reports')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('reports_count')->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        if ($rows->isEmpty()) {
            $this->info("Nenhum relato com status={$status}.");
            return self::SUCCESS;
        }

        $this->table(
            ['id', 'title_id', 'tipo', 'relatos', 'status', 'problemas'],
            $rows->map(fn ($r) => [
                $r->id, $r->title_id, $r->content_type, $r->reports_count, $r->status,
                str_replace("\n", ' · ', mb_strimwidth((string) $r->problems, 0, 90, '…')),
            ])->all()
        );

        $fix      = (bool) $this->option('fix');
        $validate = (bool) $this->option('validate');
        if (!$fix && !$validate) {
            $this->line('Use --fix (barato: republica install.json) ou --validate (caro: baixa tudo).');
            return self::SUCCESS;
        }

        foreach ($rows as $r) {
            $dirTid = $this->dirTitleId((string) $r->title_id, (string) $r->content_type);
            $this->newLine();
            $this->info("#{$r->id} {$r->title_id}/{$r->content_type} (dir {$dirTid})");

            if ($fix) {
                // Buffer próprio: preciso LER a saída do audit (não dá pra usar
                // Artisan::output() se a saída for direcionada pro console).
                $buffer = new BufferedOutput();
                Artisan::call('npshop:audit-install-map', [
                    '--type' => $r->content_type,
                    '--only' => $dirTid,
                    '--fix'  => true,
                ], $buffer);
                $out = $buffer->fetch();
                $this->line(rtrim($out));

                // O audit não devolve "consertei" estruturado; o resumo dele traz
                // `corrigidos=N`. Só fecha o relato se ELE republicou de fato.
                if ($this->fixedCount($out) > 0) {
                    $marker->clear((string) $r->title_id, (string) $r->content_type,
                        'install.json republicado pela VPS (audit-install-map)');
                    DB::table('repair_reports')->where('id', $r->id)->update([
                        'status' => 'repaired', 'resolution' => 'install.json republicado pela VPS',
                        'resolved_at' => now(), 'updated_at' => now(),
                    ]);
                    $this->info('  -> reparado; marca removida.');
                    continue;
                }
                $this->warn('  -> audit não achou divergência no install.json (defeito é em outro lugar).');
            }

            if ($validate) {
                Artisan::call('npshop:validate-title', [
                    '--titleid' => $dirTid,
                    '--type'    => $r->content_type,
                ], $this->output);
            }
        }

        return self::SUCCESS;
    }

    /**
     * O layout do CDN é games/<tid do DIRETÓRIO>/<tipo>/: em update o diretório é
     * o title id BASE, não o program id do patch (…800) que o relato traz.
     */
    private function dirTitleId(string $titleId, string $type): string
    {
        if ($type !== 'update') {
            return $titleId;
        }
        $base = DB::table('game_updates')
            ->whereRaw('UPPER(TRIM(program_id)) = ?', [$titleId])
            ->value('base_title_id');

        return strtoupper(trim((string) ($base ?: substr($titleId, 0, 13) . '000')));
    }

    private function fixedCount(string $output): int
    {
        return preg_match('/corrigidos=(\d+)/', $output, $m) ? (int) $m[1] : 0;
    }

    private function resolveOne(
        int $id,
        string $status,
        string $resolution,
        RepairMarker $marker,
        bool $unmark
    ): int {
        $r = DB::table('repair_reports')->find($id);
        if (!$r) {
            $this->error("Relato #{$id} não existe.");
            return self::FAILURE;
        }

        DB::table('repair_reports')->where('id', $id)->update([
            'status' => $status, 'resolution' => $resolution,
            'resolved_at' => now(), 'updated_at' => now(),
        ]);

        if ($unmark) {
            // Falso positivo: o conteúdo volta a ser "publicado válido" e a regra
            // de aceitação volta a proteger contra substituição.
            [$table, $col] = RepairMarker::target((string) $r->content_type);
            DB::table($table)
                ->whereRaw("UPPER(TRIM({$col})) = ?", [strtoupper((string) $r->title_id)])
                ->update(['needs_repair_at' => null, 'repair_reason' => null, 'updated_at' => now()]);
        }

        $this->info("Relato #{$id} ({$r->title_id}/{$r->content_type}) -> {$status}.");
        return self::SUCCESS;
    }
}
