<?php

namespace App\Jobs;

use App\Jobs\Concerns\JobProgress;
use App\Models\Translation;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DispatchB2TranslationImportsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, JobProgress;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(
        public string $jobId,
        public int $userId,
        public int $ownerUserId = 4809,
        public int $limit = 0
    ) {
        $this->onQueue('default');
    }

    public function handle(B2StorageProvider $b2): void
    {
        $this->initProgress($this->jobId, 0, 'running', $this->userId);
        $this->updateProgress($this->jobId, [
            'title' => 'Importação de traduções B2',
            'operation' => 'translations_import_b2',
            'logs' => ['Iniciando listagem em npshop/site/translations, site/translations e translations/downloads...'],
            'current' => 'Listando arquivos remotos',
            'heartbeat_at' => now()->toIso8601String(),
            'skip' => 0,
        ]);

        try {
            $files = [];
            foreach (['npshop/site/translations', 'site/translations', 'translations/downloads'] as $path) {
                $listed = $b2->listFilesRecursive($path);
                if (is_array($listed) && $listed !== []) {
                    $files = array_merge($files, $listed);
                }
            }
            $allZipFiles = collect($files)
                ->filter(fn($f) => str_ends_with(strtolower((string)($f['ObjectName'] ?? '')), '.zip'))
                ->unique(fn($f) => (string)($f['FullPath'] ?? ''))
                ->values();

            $importedArchiveNames = Translation::query()
                ->select('metadata')
                ->get()
                ->map(function ($translation) {
                    $metadata = is_array($translation->metadata) ? $translation->metadata : [];
                    return mb_strtolower(trim((string)($metadata['source_archive_name'] ?? '')));
                })
                ->filter(fn(string $name) => $name !== '')
                ->unique()
                ->values()
                ->all();

            $importedLookup = array_fill_keys($importedArchiveNames, true);

            $pendingZipFiles = $allZipFiles
                ->reject(function ($file) use ($importedLookup) {
                    $fileName = mb_strtolower(trim((string)($file['ObjectName'] ?? '')));
                    return $fileName !== '' && isset($importedLookup[$fileName]);
                })
                ->values();

            $filesToDispatch = $this->limit > 0
                ? $pendingZipFiles->take($this->limit)->values()
                : $pendingZipFiles;

            $alreadyImportedCount = $allZipFiles->count() - $pendingZipFiles->count();
            $totalToDispatch = $filesToDispatch->count();

            $logs = [
                "ZIPs encontrados: {$allZipFiles->count()}",
                "Já importados: {$alreadyImportedCount}",
                "Pendentes: {$pendingZipFiles->count()}",
                "Selecionados: {$totalToDispatch}",
            ];

            $this->updateProgress($this->jobId, [
                'total' => $totalToDispatch,
                'processed' => 0,
                'ok' => 0,
                'err' => 0,
                'skip' => $alreadyImportedCount,
                'logs' => $logs,
                'current' => $totalToDispatch > 0 ? 'Enfileirando jobs de importação' : 'Nenhum arquivo pendente',
                'heartbeat_at' => now()->toIso8601String(),
            ]);

            $processed = 0;
            $ok = 0;
            $err = 0;
            $rollingLogs = $logs;

            foreach ($filesToDispatch as $file) {
                $fileName = (string)($file['ObjectName'] ?? '');
                $remoteFilePath = (string)($file['FullPath'] ?? '');

                if ($fileName === '' || $remoteFilePath === '') {
                    $processed++;
                    $err++;
                    $rollingLogs[] = 'Ignorado item sem nome/caminho válido.';
                } else {
                    ImportTranslationJob::dispatch($fileName, $remoteFilePath, $this->ownerUserId)
                        ->onQueue('default');
                    $processed++;
                    $ok++;
                    $rollingLogs[] = "Enfileirado: {$fileName}";
                }

                $rollingLogs = array_slice($rollingLogs, -20);
                $this->updateProgress($this->jobId, [
                    'processed' => $processed,
                    'ok' => $ok,
                    'err' => $err,
                    'logs' => $rollingLogs,
                    'current' => $fileName !== '' ? $fileName : 'Item inválido',
                    'heartbeat_at' => now()->toIso8601String(),
                ]);
            }

            $rollingLogs[] = 'Dispatch concluído.';
            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'err' => $err,
                'skip' => $alreadyImportedCount,
                'current' => 'Concluído',
                'logs' => array_slice($rollingLogs, -20),
                'result' => [
                    'enqueued' => $ok,
                    'ignored' => $alreadyImportedCount,
                ],
            ]);
        } catch (\Throwable $e) {
            $this->failProgress($this->jobId, $e);
            throw $e;
        }
    }
}

