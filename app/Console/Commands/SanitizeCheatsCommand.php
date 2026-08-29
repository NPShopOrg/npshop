<?php

namespace App\Console\Commands;

use App\Models\Cheat;
use App\Services\CheatTextSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class SanitizeCheatsCommand extends Command
{
    protected $signature = 'switch-cheats:sanitize
        {--dry-run : Apenas exibe o que seria alterado}
        {--chunk=500 : Tamanho do chunk para varredura}
        {--skip-db-text : Nao sanitiza title/description/code_snippet no banco}
        {--skip-local-cleanup : Nao limpa txts locais legados/ruido}
        {--force-local : Reescreve arquivos locais mesmo quando ja existem}
        {--skip-local-sync : Nao reconstrui arquivos locais a partir do banco}';

    protected $description = 'Remove duplicidades em cheats e reconcilia arquivos locais por TitleID/BID.';

    public function __construct(private readonly CheatTextSanitizer $cheatTextSanitizer)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(100, (int) $this->option('chunk'));
        $skipDbText = (bool) $this->option('skip-db-text');
        $skipLocalCleanup = (bool) $this->option('skip-local-cleanup');
        $forceLocal = (bool) $this->option('force-local');
        $skipLocalSync = (bool) $this->option('skip-local-sync');

        $this->info('Iniciando saneamento de cheats...');
        if ($dryRun) {
            $this->warn('Modo dry-run ativo: nenhuma alteracao sera persistida.');
        }

        $groups = $this->buildDuplicateGroups($chunkSize);
        $duplicateGroups = collect($groups)->filter(fn (array $group) => !empty($group['drop_ids']))->values();
        $totalDropCandidates = (int) $duplicateGroups->sum(fn (array $group) => count($group['drop_ids']));

        $this->line(sprintf(
            'Duplicidades detectadas: %d grupos / %d registros candidatos a remocao.',
            $duplicateGroups->count(),
            $totalDropCandidates
        ));

        $stats = [
            'groups_processed' => 0,
            'cheats_deleted' => 0,
            'validations_moved' => 0,
            'validations_conflicts' => 0,
            'build_rows_moved' => 0,
            'build_rows_deleted' => 0,
        ];

        foreach ($duplicateGroups as $group) {
            $stats['groups_processed']++;
            $keeperId = (int) $group['keeper_id'];
            $dropIds = array_values(array_unique(array_map('intval', (array) $group['drop_ids'])));
            if ($dropIds === []) {
                continue;
            }

            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($keeperId, $dropIds, &$stats): void {
                $stats['validations_moved'] += $this->moveValidations($keeperId, $dropIds, $stats);
                $stats['build_rows_moved'] += $this->moveBuildRows($keeperId, $dropIds);
                $stats['build_rows_deleted'] += $this->dedupeBuildRows($keeperId);

                $deleted = Cheat::query()->whereIn('id', $dropIds)->delete();
                $stats['cheats_deleted'] += (int) $deleted;
            });
        }

        $textStats = [
            'rows_checked' => 0,
            'rows_updated' => 0,
            'rows_empty_after_sanitize' => 0,
        ];
        if (!$skipDbText) {
            $textStats = $this->sanitizeDatabaseTextRows($dryRun, $chunkSize);
        }

        $cleanupStats = [
            'cheat_files_checked' => 0,
            'cheat_files_written' => 0,
            'cheat_files_deleted' => 0,
            'title_files_checked' => 0,
            'title_files_written' => 0,
            'title_files_deleted' => 0,
        ];
        if (!$skipLocalCleanup) {
            $cleanupStats = $this->cleanupLegacyLocalTextFiles($dryRun);
        }

        $localStats = [
            'pairs' => 0,
            'written' => 0,
            'unchanged' => 0,
            'missing_payload' => 0,
        ];
        if (!$skipLocalSync) {
            $localStats = $this->rebuildLocalFiles($dryRun, $forceLocal);
        }

        $this->newLine();
        $this->info('Saneamento finalizado.');
        $this->line('Resumo:');
        $this->line(sprintf('- Grupos processados: %d', $stats['groups_processed']));
        $this->line(sprintf('- Cheats removidos: %d', $stats['cheats_deleted']));
        $this->line(sprintf('- Validacoes movidas: %d', $stats['validations_moved']));
        $this->line(sprintf('- Conflitos de validacao: %d', $stats['validations_conflicts']));
        $this->line(sprintf('- Build rows movidas: %d', $stats['build_rows_moved']));
        $this->line(sprintf('- Build rows duplicadas removidas: %d', $stats['build_rows_deleted']));
        if (!$skipDbText) {
            $this->line(sprintf('- Cheats DB avaliados p/ sanitizacao: %d', $textStats['rows_checked']));
            $this->line(sprintf('- Cheats DB atualizados por sanitizacao: %d', $textStats['rows_updated']));
            $this->line(sprintf('- Cheats DB vazios apos sanitizacao: %d', $textStats['rows_empty_after_sanitize']));
        }
        if (!$skipLocalCleanup) {
            $this->line(sprintf('- TXT cheats locais avaliados: %d', $cleanupStats['cheat_files_checked']));
            $this->line(sprintf('- TXT cheats locais regravados: %d', $cleanupStats['cheat_files_written']));
            $this->line(sprintf('- TXT cheats locais removidos: %d', $cleanupStats['cheat_files_deleted']));
            $this->line(sprintf('- TXT titulo legado avaliados: %d', $cleanupStats['title_files_checked']));
            $this->line(sprintf('- TXT titulo legado regravados: %d', $cleanupStats['title_files_written']));
            $this->line(sprintf('- TXT titulo legado removidos: %d', $cleanupStats['title_files_deleted']));
        }
        if (!$skipLocalSync) {
            $this->line(sprintf('- Pares TitleID/BID avaliados: %d', $localStats['pairs']));
            $this->line(sprintf('- Arquivos locais gravados: %d', $localStats['written']));
            $this->line(sprintf('- Arquivos locais inalterados: %d', $localStats['unchanged']));
            $this->line(sprintf('- Pares sem payload reconstruivel: %d', $localStats['missing_payload']));
        }

        return self::SUCCESS;
    }

    private function buildDuplicateGroups(int $chunkSize): array
    {
        $groups = [];

        Cheat::query()
            ->select(['id', 'titleid', 'pid', 'title', 'code_snippet'])
            ->orderBy('id')
            ->chunkById($chunkSize, function ($rows) use (&$groups): void {
                foreach ($rows as $row) {
                    $fingerprint = $this->fingerprintCheat(
                        (string) ($row->titleid ?? ''),
                        (string) ($row->pid ?? ''),
                        (string) ($row->title ?? ''),
                        (string) ($row->code_snippet ?? '')
                    );

                    if (!isset($groups[$fingerprint])) {
                        $groups[$fingerprint] = [
                            'keeper_id' => (int) $row->id,
                            'drop_ids' => [],
                        ];
                        continue;
                    }

                    $groups[$fingerprint]['drop_ids'][] = (int) $row->id;
                }
            });

        return $groups;
    }

    private function fingerprintCheat(string $titleId, string $pid, string $title, string $snippet): string
    {
        $normalizedTitleId = strtoupper(trim($titleId));
        $normalizedPid = strtoupper(trim($pid));
        $normalizedTitle = mb_strtolower(trim($title), 'UTF-8');
        $normalizedSnippet = trim(str_replace("\r\n", "\n", str_replace("\r", "\n", $snippet)));

        return hash('sha256', implode('|', [
            $normalizedTitleId,
            $normalizedPid,
            $normalizedTitle,
            $normalizedSnippet,
        ]));
    }

    private function moveValidations(int $keeperId, array $dropIds, array &$stats): int
    {
        $moved = 0;
        $rows = DB::table('cheat_validations')
            ->whereIn('cheat_id', $dropIds)
            ->orderByDesc('updated_at')
            ->get(['id', 'cheat_id', 'user_id', 'result', 'notes', 'created_at', 'updated_at']);

        foreach ($rows as $row) {
            $existing = DB::table('cheat_validations')
                ->where('cheat_id', $keeperId)
                ->where('user_id', $row->user_id)
                ->first(['id', 'updated_at']);

            if ($existing) {
                $stats['validations_conflicts']++;
                $incomingUpdatedAt = strtotime((string) ($row->updated_at ?? '')) ?: 0;
                $existingUpdatedAt = strtotime((string) ($existing->updated_at ?? '')) ?: 0;
                if ($incomingUpdatedAt > $existingUpdatedAt) {
                    DB::table('cheat_validations')
                        ->where('id', $existing->id)
                        ->update([
                            'result' => $row->result,
                            'notes' => $row->notes,
                            'updated_at' => $row->updated_at ?? now(),
                        ]);
                }
                continue;
            }

            DB::table('cheat_validations')
                ->where('id', $row->id)
                ->update(['cheat_id' => $keeperId]);
            $moved++;
        }

        return $moved;
    }

    private function moveBuildRows(int $keeperId, array $dropIds): int
    {
        return (int) DB::table('cheat_builds')
            ->whereIn('cheat_id', $dropIds)
            ->update([
                'cheat_id' => $keeperId,
                'updated_at' => now(),
            ]);
    }

    private function dedupeBuildRows(int $keeperId): int
    {
        $rows = DB::table('cheat_builds')
            ->where('cheat_id', $keeperId)
            ->orderBy('id')
            ->get(['id', 'module_build_id', 'build_label', 'compatibility_notes']);

        $seen = [];
        $deleteIds = [];
        foreach ($rows as $row) {
            $signature = implode('|', [
                (string) ($row->module_build_id ?? 'null'),
                trim((string) ($row->build_label ?? '')),
                trim((string) ($row->compatibility_notes ?? '')),
            ]);

            if (isset($seen[$signature])) {
                $deleteIds[] = (int) $row->id;
                continue;
            }

            $seen[$signature] = true;
        }

        if ($deleteIds === []) {
            return 0;
        }

        return (int) DB::table('cheat_builds')->whereIn('id', $deleteIds)->delete();
    }

    private function sanitizeDatabaseTextRows(bool $dryRun, int $chunkSize): array
    {
        $stats = [
            'rows_checked' => 0,
            'rows_updated' => 0,
            'rows_empty_after_sanitize' => 0,
        ];

        Cheat::query()
            ->select(['id', 'title', 'description', 'code_snippet'])
            ->orderBy('id')
            ->chunkById($chunkSize, function ($rows) use (&$stats, $dryRun): void {
                foreach ($rows as $row) {
                    $stats['rows_checked']++;

                    $rawCode = (string) ($row->code_snippet ?? '');
                    $sanitizedPayload = $this->cheatTextSanitizer->sanitizeCheatText($rawCode, true);
                    $sanitizedCode = trim((string) ($sanitizedPayload['text'] ?? ''));
                    if ($sanitizedCode === '') {
                        $stats['rows_empty_after_sanitize']++;
                        continue;
                    }

                    $sanitizedCode .= "\n";
                    $sanitizedTitle = $this->cheatTextSanitizer->sanitizeSectionTitle((string) ($row->title ?? ''), true);
                    if ($sanitizedTitle === '') {
                        $sanitizedTitle = 'Cheat importado';
                    }
                    $sanitizedDescription = $this->cheatTextSanitizer->sanitizeDescription($row->description);

                    $currentDescription = $row->description !== null ? (string) $row->description : null;
                    $hasChanges = $sanitizedCode !== (string) ($row->code_snippet ?? '')
                        || $sanitizedTitle !== (string) ($row->title ?? '')
                        || $sanitizedDescription !== $currentDescription;

                    if (!$hasChanges) {
                        continue;
                    }

                    $stats['rows_updated']++;
                    if ($dryRun) {
                        continue;
                    }

                    Cheat::query()
                        ->where('id', $row->id)
                        ->update([
                            'title' => $sanitizedTitle,
                            'description' => $sanitizedDescription,
                            'code_snippet' => $sanitizedCode,
                            'updated_at' => now(),
                        ]);
                }
            });

        return $stats;
    }

    private function cleanupLegacyLocalTextFiles(bool $dryRun): array
    {
        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '' || !is_dir($basePath)) {
            return [
                'cheat_files_checked' => 0,
                'cheat_files_written' => 0,
                'cheat_files_deleted' => 0,
                'title_files_checked' => 0,
                'title_files_written' => 0,
                'title_files_deleted' => 0,
            ];
        }

        $stats = [
            'cheat_files_checked' => 0,
            'cheat_files_written' => 0,
            'cheat_files_deleted' => 0,
            'title_files_checked' => 0,
            'title_files_written' => 0,
            'title_files_deleted' => 0,
        ];

        foreach (glob(rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . '01*') ?: [] as $titleDir) {
            if (!is_dir($titleDir)) {
                continue;
            }

            $cheatsDir = $titleDir . DIRECTORY_SEPARATOR . 'cheats';
            if (is_dir($cheatsDir)) {
                foreach (glob($cheatsDir . DIRECTORY_SEPARATOR . '*.txt') ?: [] as $cheatFile) {
                    $stats['cheat_files_checked']++;
                    $raw = (string) File::get($cheatFile);
                    $sanitized = trim((string) (($this->cheatTextSanitizer->sanitizeCheatText($raw, true))['text'] ?? ''));

                    if ($sanitized === '') {
                        $stats['cheat_files_deleted']++;
                        if (!$dryRun) {
                            File::delete($cheatFile);
                        }
                        continue;
                    }

                    $target = $sanitized . "\n";
                    if ($target === $raw) {
                        continue;
                    }

                    $stats['cheat_files_written']++;
                    if (!$dryRun) {
                        File::put($cheatFile, $target);
                    }
                }
            }

            foreach (glob($titleDir . DIRECTORY_SEPARATOR . '*.txt') ?: [] as $titleFile) {
                $stats['title_files_checked']++;
                $basename = (string) pathinfo($titleFile, PATHINFO_FILENAME);
                $safeLabel = $this->cheatTextSanitizer->sanitizeTitleFileLabel($basename);

                if ($safeLabel === '') {
                    $stats['title_files_deleted']++;
                    if (!$dryRun) {
                        File::delete($titleFile);
                    }
                    continue;
                }

                $targetPath = $titleDir . DIRECTORY_SEPARATOR . $safeLabel . '.txt';
                $targetContent = $safeLabel . "\n";
                $needsWrite = !File::exists($targetPath) || ((string) File::get($targetPath)) !== $targetContent;
                $samePath = realpath($targetPath) === realpath($titleFile);

                if ($needsWrite) {
                    $stats['title_files_written']++;
                    if (!$dryRun) {
                        File::put($targetPath, $targetContent);
                    }
                }

                if (!$samePath) {
                    $stats['title_files_deleted']++;
                    if (!$dryRun) {
                        File::delete($titleFile);
                    }
                }
            }
        }

        return $stats;
    }

    private function rebuildLocalFiles(bool $dryRun, bool $forceLocal): array
    {
        $basePath = trim((string) config('switch-cheats.local_contents_path', ''));
        if ($basePath === '') {
            $this->warn('SWITCH_CHEATS_LOCAL_CONTENTS_PATH vazio; pulando sincronizacao local.');
            return [
                'pairs' => 0,
                'written' => 0,
                'unchanged' => 0,
                'missing_payload' => 0,
            ];
        }

        $pairs = Cheat::query()
            ->selectRaw('UPPER(TRIM(titleid)) as titleid, UPPER(TRIM(pid)) as pid')
            ->where('is_active', true)
            ->where('visibility', 'public')
            ->whereNotNull('titleid')
            ->whereNotNull('pid')
            ->whereRaw('TRIM(titleid) <> ""')
            ->whereRaw('TRIM(pid) <> ""')
            ->groupBy('titleid', 'pid')
            ->orderBy('titleid')
            ->orderBy('pid')
            ->get();

        $stats = [
            'pairs' => 0,
            'written' => 0,
            'unchanged' => 0,
            'missing_payload' => 0,
        ];

        foreach ($pairs as $pair) {
            $titleId = strtoupper(trim((string) ($pair->titleid ?? '')));
            $buildId = $this->normalizeBuildId((string) ($pair->pid ?? ''));
            if ($titleId === '' || $buildId === null) {
                continue;
            }
            $stats['pairs']++;

            $payload = $this->buildPayloadFromDatabase($titleId, $buildId);
            if ($payload === null) {
                $stats['missing_payload']++;
                continue;
            }

            $path = rtrim($basePath, '\\/') . DIRECTORY_SEPARATOR . $titleId . DIRECTORY_SEPARATOR . 'cheats' . DIRECTORY_SEPARATOR . $buildId . '.txt';
            $target = trim($payload) . "\n";
            $b2Path = $this->contentsB2Path($titleId, $buildId);
            $current = null;
            if ($b2Path !== null) {
                try {
                    if (Storage::disk('b2')->exists($b2Path)) {
                        $current = (string) Storage::disk('b2')->get($b2Path);
                    }
                } catch (\Throwable) {
                    $current = null;
                }
            }

            if ($current === null && File::exists($path) && !$forceLocal) {
                $current = (string) File::get($path);
            }

            if ($current === $target) {
                $stats['unchanged']++;
                continue;
            }

            if ($dryRun) {
                $stats['written']++;
                continue;
            }

            if ($b2Path !== null) {
                Storage::disk('b2')->put($b2Path, $target);
            }
            if ((bool) config('switch-cheats.persist_local_cache', false)) {
                File::ensureDirectoryExists(dirname($path));
                File::put($path, $target);
            }
            $stats['written']++;
        }

        return $stats;
    }

    private function contentsB2Path(string $titleId, string $buildId): ?string
    {
        $prefix = trim((string) config('switch-cheats.contents_b2_prefix', ''), '/');
        if ($prefix === '') {
            return null;
        }

        return $prefix . '/' . $titleId . '/cheats/' . $buildId . '.txt';
    }

    private function buildPayloadFromDatabase(string $titleId, string $buildId): ?string
    {
        $rows = Cheat::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->where('is_active', true)
            ->where('visibility', 'public')
            ->whereNotNull('code_snippet')
            ->orderBy('id')
            ->get(['title', 'pid', 'code_snippet']);

        if ($rows->isEmpty()) {
            return null;
        }

        $chunks = [];
        foreach ($rows as $row) {
            if ($this->normalizeBuildId((string) ($row->pid ?? '')) !== $buildId) {
                continue;
            }

            $snippet = trim((string) ($row->code_snippet ?? ''));
            if ($snippet === '') {
                continue;
            }

            $chunks[] = $this->normalizeSnippetWithTitle($snippet, (string) ($row->title ?? 'Cheat'));
        }

        if ($chunks === []) {
            return null;
        }

        return implode("\n\n", array_values(array_unique($chunks))) . "\n";
    }

    private function normalizeSnippetWithTitle(string $snippet, string $title): string
    {
        $normalized = str_replace("\r\n", "\n", str_replace("\r", "\n", $snippet));
        $lines = preg_split('/\n/', $normalized) ?: [];
        $firstNonEmpty = null;
        foreach ($lines as $line) {
            $candidate = trim((string) $line);
            if ($candidate !== '') {
                $firstNonEmpty = $candidate;
                break;
            }
        }

        if ($firstNonEmpty !== null && str_starts_with($firstNonEmpty, '[') && str_ends_with($firstNonEmpty, ']')) {
            return trim($normalized);
        }

        $safeTitle = $this->cheatTextSanitizer->sanitizeSectionTitle($title, true);
        if ($safeTitle === '') {
            $safeTitle = 'Cheat';
        }
        return '[' . $safeTitle . "]\n" . trim($normalized);
    }

    private function normalizeBuildId(string $buildId): ?string
    {
        $raw = strtoupper(trim($buildId));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
