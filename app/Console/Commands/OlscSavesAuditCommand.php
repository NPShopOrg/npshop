<?php

namespace App\Console\Commands;

use App\Models\Save;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Auditoria/reparo dos saves de cloud save NATIVO (NSO/olsc) — save_format='olsc_sek'.
 *
 * O caminho desses saves é frágil por natureza: o blob cifrado chega por RELAY do MITM
 * (online/server/olsc_save.js) a cada finish_upload do console, então dá pra ter linha sem blob
 * (relay falhou no meio), blob órfão no B2 (linha apagada), metadado incompleto (o console NÃO manda
 * game_name) e duplicata do mesmo archive. Este comando detecta e, com --fix, conserta o que é seguro.
 *
 *   php artisan npshop:olsc-saves-audit            # só relata
 *   php artisan npshop:olsc-saves-audit --fix      # conserta o seguro (nome/origem/archive_id, remove linha sem blob)
 *   php artisan npshop:olsc-saves-audit --user=4809
 */
class OlscSavesAuditCommand extends Command
{
    protected $signature = 'npshop:olsc-saves-audit
        {--fix : aplica os reparos seguros (default: só relata)}
        {--user= : limita a um user_id}
        {--prune-orphans : apaga blobs órfãos no B2 (sem linha correspondente)}';

    protected $description = 'Audita (e opcionalmente conserta) os saves de cloud save nativo NSO/olsc';

    private const FORMAT = 'olsc_sek';
    private const DISK = 'b2';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');
        $userId = $this->option('user') ? (int) $this->option('user') : null;

        $q = Save::where('save_format', self::FORMAT);
        if ($userId) {
            $q->where('user_id', $userId);
        }
        $rows = $q->orderBy('user_id')->orderBy('title_id')->get();

        $this->info(sprintf('Saves NSO/olsc: %d%s', $rows->count(), $userId ? " (user $userId)" : ''));
        if ($rows->isEmpty()) {
            return self::SUCCESS;
        }

        $stats = ['ok' => 0, 'no_blob' => 0, 'meta_fixed' => 0, 'size_mismatch' => 0, 'dupes' => 0];
        $seen = [];   // (user|title|index|archive) -> primeira linha, pra detectar duplicata

        foreach ($rows as $row) {
            $prov = is_array($row->provenance) ? $row->provenance : [];
            $arch = $prov['archive_id'] ?? null;
            if (!$arch && preg_match('#/(\d+)\.bin$#', (string) $row->path, $m)) {
                $arch = $m[1];
            }

            // 1) blob existe no B2?
            $exists = false;
            $remoteSize = null;
            try {
                $exists = $row->path && Storage::disk(self::DISK)->exists($row->path);
                if ($exists) {
                    $remoteSize = (int) Storage::disk(self::DISK)->size($row->path);
                }
            } catch (\Throwable $e) {
                $this->warn(sprintf('  [%s] erro checando B2: %s', $row->id, $e->getMessage()));
            }

            $label = sprintf('%s %s arch=%s', $row->title_id, $row->game_name ?: '(sem nome)', $arch ?: '-');

            if (!$exists) {
                $stats['no_blob']++;
                $this->error("  SEM BLOB: $label  path={$row->path}");
                if ($fix) {
                    $row->delete();   // linha sem blob é inútil pro restore
                    $this->line('    -> linha removida');
                }
                continue;
            }

            // 2) tamanho confere?
            if ($remoteSize !== null && (int) $row->size_bytes > 0 && $remoteSize !== (int) $row->size_bytes) {
                $stats['size_mismatch']++;
                $this->warn(sprintf('  TAMANHO difere: %s  db=%d b2=%d', $label, $row->size_bytes, $remoteSize));
                if ($fix) {
                    $row->size_bytes = $remoteSize;
                    $row->save();
                    $this->line('    -> size_bytes corrigido pelo B2');
                }
            }

            // 3) metadado incompleto (o console não manda game_name; origem alimenta o selo do site)
            $needs = [];
            if (!$row->game_name || $row->game_name === 'Unknown') {
                $needs['game_name'] = $this->resolveGameName((int) $row->user_id, (string) $row->title_id);
            }
            if ($row->backup_origin !== \App\Http\Controllers\OlscSaveController::ORIGIN) {
                $needs['backup_origin'] = \App\Http\Controllers\OlscSaveController::ORIGIN;
            }
            if (empty($prov['archive_id']) && $arch) {
                $prov['archive_id'] = $arch;
                $prov['source'] = $prov['source'] ?? 'nso_olsc';
                $needs['provenance'] = $prov;
            }
            if ($needs) {
                $stats['meta_fixed']++;
                $this->warn('  META incompleto: ' . $label . ' -> ' . implode(',', array_keys($needs)));
                if ($fix) {
                    $row->fill($needs)->save();
                    $this->line('    -> metadado preenchido');
                }
            }

            // 4) duplicata do mesmo archive no mesmo slot
            $key = $row->user_id . '|' . $row->title_id . '|' . (int) $row->save_data_index . '|' . ($arch ?: 'x');
            if (isset($seen[$key])) {
                $stats['dupes']++;
                $this->warn("  DUPLICATA: $label (já visto em {$seen[$key]})");
            } else {
                $seen[$key] = $row->id;
            }

            if (!$needs) {
                $stats['ok']++;
            }
        }

        if ($this->option('prune-orphans')) {
            $this->pruneOrphans($userId, $fix);
        }

        $this->newLine();
        $this->info(sprintf(
            'Resumo: ok=%d  sem_blob=%d  meta_corrigido=%d  size_difere=%d  duplicatas=%d%s',
            $stats['ok'], $stats['no_blob'], $stats['meta_fixed'], $stats['size_mismatch'], $stats['dupes'],
            $fix ? '  (reparos APLICADOS)' : '  (dry-run; use --fix)'
        ));

        return self::SUCCESS;
    }

    /** Blobs em saves/olsc/<user>/... sem linha no banco (relay subiu, DB falhou / linha apagada). */
    private function pruneOrphans(?int $userId, bool $fix): void
    {
        $prefix = 'saves/olsc/' . ($userId ? $userId . '/' : '');
        $this->newLine();
        $this->info("Órfãos em $prefix ...");
        try {
            $files = Storage::disk(self::DISK)->allFiles($prefix);
        } catch (\Throwable $e) {
            $this->warn('  não deu pra listar o B2: ' . $e->getMessage());
            return;
        }
        $known = Save::where('save_format', self::FORMAT)->pluck('path')->all();
        $known = array_flip($known);
        $n = 0;
        foreach ($files as $f) {
            if (str_ends_with($f, '.keypkg.json')) {
                continue; // acompanha o .bin
            }
            if (!isset($known[$f])) {
                $n++;
                $this->warn("  ÓRFÃO: $f");
                if ($fix) {
                    try {
                        Storage::disk(self::DISK)->delete($f);
                        $this->line('    -> removido do B2');
                    } catch (\Throwable $e) {
                        $this->error('    -> falhou: ' . $e->getMessage());
                    }
                }
            }
        }
        $this->info("  órfãos: $n");
    }

    /** Mesma cadeia do controller: histórico -> games.titleid -> titledb -> Unknown. */
    private function resolveGameName(int $userId, string $titleId): string
    {
        $name = (string) (Save::where('user_id', $userId)
            ->where('title_id', $titleId)
            ->whereNotNull('game_name')
            ->where('game_name', '!=', '')
            ->where('game_name', '!=', 'Unknown')
            ->orderByDesc('created_at')
            ->value('game_name') ?? '');
        if ($name !== '') {
            return $name;
        }
        try {
            $g = DB::table('games')->where('titleid', strtoupper($titleId))->first();
            if ($g && !empty($g->name)) {
                return (string) $g->name;
            }
        } catch (\Throwable $e) {
        }
        try {
            $t = DB::table('titledb_entries')->whereRaw('UPPER(title_id) = ?', [strtoupper($titleId)])->first();
            foreach (['name', 'title_name', 'nacp_name'] as $col) {
                if ($t && !empty($t->$col)) {
                    return (string) $t->$col;
                }
            }
        } catch (\Throwable $e) {
        }
        return 'Unknown';
    }
}
