<?php

namespace App\Services\Pipeline;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Ponto único que sabe marcar/desmarcar "conteúdo publicado precisa de reparo".
 *
 * De onde vem: o cliente que teve o upload recusado ("já existe / não
 * substituímos") JÁ decodificou o NSP e compara sua visão autoritativa com o que
 * o B2 publica (rights_id, nsp_size, version, content_ids, Σ chunks). Upload
 * cancelado vira auditoria de graça, com CPU emprestada do contribuidor.
 *
 * REGRAS:
 *  - Registrar, não confiar: relato de cliente é SUSPEITA. Nada é desativado
 *    aqui; quem decide é a fila humana ou o `npshop:validate-title`.
 *  - A marca NEUTRALIZA a regra de aceitação (ContribController::acceptanceRule
 *    e TitleRegistrar), que é justamente o que trava o conserto: o servidor não
 *    tem como saber que o install.json de v196608 está errado e recusa a
 *    republicação da mesma versão. Marcado = deixou de contar como publicado
 *    válido, então o próximo contribuidor com o jogo repara sozinho.
 *  - Sair da marca é responsabilidade de quem republica (clear()).
 */
class RepairMarker
{
    /** @return array{0:string,1:string} [tabela, coluna do title id] */
    public static function target(string $contentType): array
    {
        return match ($contentType) {
            'base'   => ['games', 'titleid'],
            'update' => ['game_updates', 'program_id'],
            'dlc'    => ['game_dlcs', 'program_id'],
            default  => throw new \InvalidArgumentException("content_type inválido: {$contentType}"),
        };
    }

    /** Conteúdo marcado deixa de bloquear republicação (regra de aceitação). */
    public function isMarked(string $titleId, string $contentType): bool
    {
        [$table, $col] = self::target($contentType);
        if (!Schema::hasColumn($table, 'needs_repair_at')) {
            return false;
        }

        return DB::table($table)
            ->whereRaw("UPPER(TRIM({$col})) = ?", [strtoupper($titleId)])
            ->whereNotNull('needs_repair_at')
            ->exists();
    }

    /**
     * Registra um achado e marca o conteúdo. Idempotente por (title_id, content_type).
     *
     * @param  array<string,mixed>  $finding
     * @return array{title_id:string,content_type:string,action:string,report_id?:int,reason?:string}
     */
    public function report(array $finding, ?int $userId): array
    {
        $tid      = strtoupper((string) $finding['title_id']);
        $type     = (string) $finding['content_type'];
        $problems = array_values(array_filter(array_map(
            fn ($p) => trim((string) $p),
            (array) ($finding['problems'] ?? [])
        )));
        $detectedBy = trim((string) ($finding['detected_by'] ?? '')) ?: null;
        $hosted     = is_array($finding['hosted'] ?? null) ? $finding['hosted'] : null;
        $displayName = trim((string) ($finding['display_name'] ?? '')) ?: null;
        $publisher   = trim((string) ($finding['publisher'] ?? '')) ?: null;

        [$table, $col] = self::target($type);
        $row = DB::table($table)
            ->whereRaw("UPPER(TRIM({$col})) = ?", [$tid])
            ->first(['id']);

        $reportId = $this->upsertReport($tid, $type, $problems, $hosted, $detectedBy, $userId, $displayName, $publisher);
        $action   = 'accepted';

        if (!$row) {
            // Relato sobre algo que o catálogo não conhece: fica só na fila humana.
            $action = 'unknown_title';
        } elseif (Schema::hasColumn($table, 'needs_repair_at')) {
            $already = DB::table($table)->where('id', $row->id)
                ->whereNotNull('needs_repair_at')->exists();
            if ($already) {
                $action = 'duplicate';
            } else {
                DB::table($table)->where('id', $row->id)->update([
                    'needs_repair_at' => now(),
                    'repair_reason'   => mb_substr(implode(' · ', $problems), 0, 500),
                    'updated_at'      => now(),
                ]);
            }
        }

        Log::warning('pipeline_report_repair', [
            'title_id'     => $tid,
            'content_type' => $type,
            'action'       => $action,
            'detected_by'  => $detectedBy,
            'user_id'      => $userId,
            'problems'     => $problems,
            'hosted'       => $hosted,
        ]);

        return array_filter([
            'title_id'     => $tid,
            'content_type' => $type,
            'action'       => $action,
            'report_id'    => $reportId,
        ], fn ($v) => $v !== null);
    }

    /**
     * Republicado/consertado: tira a marca e fecha o relato aberto.
     * Chamado por quem grava artefatos novos (TitleRegistrar / fluxo /api/contrib).
     */
    public function clear(string $titleId, string $contentType, string $resolution = 'republicado'): void
    {
        $tid = strtoupper($titleId);
        [$table, $col] = self::target($contentType);

        if (Schema::hasColumn($table, 'needs_repair_at')) {
            DB::table($table)
                ->whereRaw("UPPER(TRIM({$col})) = ?", [$tid])
                ->whereNotNull('needs_repair_at')
                ->update(['needs_repair_at' => null, 'repair_reason' => null, 'updated_at' => now()]);
        }

        if (!Schema::hasTable('repair_reports')) {
            return;
        }

        DB::table('repair_reports')
            ->where('title_id', $tid)->where('content_type', $contentType)
            ->whereIn('status', ['open', 'confirmed'])
            ->update([
                'status'      => 'repaired',
                'resolution'  => mb_substr($resolution, 0, 255),
                'resolved_at' => now(),
                'updated_at'  => now(),
            ]);
    }

    /**
     * Um relato ABERTO por (title_id, content_type): vários contribuidores com o
     * mesmo jogo relatam o mesmo problema — conta e segue.
     *
     * @param  list<string>  $problems
     * @param  array<string,mixed>|null  $hosted
     */
    private function upsertReport(
        string $tid,
        string $type,
        array $problems,
        ?array $hosted,
        ?string $detectedBy,
        ?int $userId,
        ?string $displayName = null,
        ?string $publisher = null
    ): ?int {
        if (!Schema::hasTable('repair_reports')) {
            return null;
        }

        $hasName = Schema::hasColumn('repair_reports', 'display_name');

        $open = DB::table('repair_reports')
            ->where('title_id', $tid)->where('content_type', $type)
            ->whereIn('status', ['open', 'confirmed'])
            ->orderByDesc('id')->first();

        if ($open) {
            // Mantém o texto da 1ª detecção e acrescenta só o que for novo.
            $lines = array_values(array_unique(array_merge(
                array_filter(explode("\n", (string) $open->problems)),
                $problems
            )));
            $update = [
                'problems'         => mb_substr(implode("\n", $lines), 0, 4000),
                'reports_count'    => (int) $open->reports_count + 1,
                'last_reported_at' => now(),
                'updated_at'       => now(),
            ];
            // Preenche nome/editora se ainda vazios (relato posterior pode trazê-los).
            if ($hasName) {
                if ($displayName !== null && trim((string) ($open->display_name ?? '')) === '') {
                    $update['display_name'] = mb_substr($displayName, 0, 255);
                }
                if ($publisher !== null && trim((string) ($open->publisher ?? '')) === '') {
                    $update['publisher'] = mb_substr($publisher, 0, 255);
                }
            }
            DB::table('repair_reports')->where('id', $open->id)->update($update);

            return (int) $open->id;
        }

        $insert = [
            'title_id'         => $tid,
            'content_type'     => $type,
            'problems'         => mb_substr(implode("\n", $problems), 0, 4000),
            'hosted'           => $hosted ? json_encode($hosted, JSON_UNESCAPED_SLASHES) : null,
            'detected_by'      => $detectedBy,
            'user_id'          => $userId,
            'reports_count'    => 1,
            'status'           => 'open',
            'last_reported_at' => now(),
            'created_at'       => now(),
            'updated_at'       => now(),
        ];
        if ($hasName) {
            $insert['display_name'] = $displayName !== null ? mb_substr($displayName, 0, 255) : null;
            $insert['publisher']    = $publisher !== null ? mb_substr($publisher, 0, 255) : null;
        }

        return (int) DB::table('repair_reports')->insertGetId($insert);
    }
}
