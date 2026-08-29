<?php

namespace App\Console\Commands;

use App\Jobs\ImportTranslationJob;
use App\Models\Translation;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Console\Command;

class ImportB2Translations extends Command
{
    protected $signature = 'translations:import-b2 {--limit=50} {--user=4809}';
    protected $description = 'Dispatch translation imports from B2 /translations/downloads';

    public function __construct(
        private B2StorageProvider $b2
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $remotePaths = ['npshop/site/translations', 'site/translations', 'translations/downloads'];
        $limit = (int)$this->option('limit');
        $ownerUserId = (int)$this->option('user');

        $this->info("📦 Listing B2 files (recursive)...");
        $files = [];
        foreach ($remotePaths as $path) {
            $listed = $this->b2->listFilesRecursive($path);
            if (is_array($listed) && $listed !== []) {
                $files = array_merge($files, $listed);
            }
        }

        if (empty($files)) {
            $this->warn('Nenhum arquivo encontrado.');
            return self::SUCCESS;
        }

        $allZipFiles = collect($files)
            ->filter(fn($f) => str_ends_with(strtolower((string)($f['ObjectName'] ?? '')), '.zip'))
            ->unique(fn($f) => (string)($f['FullPath'] ?? ''))
            ->values();

        $importedArchiveNames = $this->fetchImportedArchiveNames();

        $importedLookup = array_fill_keys($importedArchiveNames, true);

        $pendingZipFiles = $allZipFiles
            ->reject(function ($file) use ($importedLookup) {
                $fileName = mb_strtolower(trim((string)($file['ObjectName'] ?? '')));
                return $fileName !== '' && isset($importedLookup[$fileName]);
            })
            ->values();

        $filesToDispatch = $limit > 0
            ? $pendingZipFiles->take($limit)->values()
            : $pendingZipFiles;

        $alreadyImportedCount = $allZipFiles->count() - $pendingZipFiles->count();

        $this->info("ZIPs encontrados: {$allZipFiles->count()}");
        $this->line("Já importados: {$alreadyImportedCount}");
        $this->line("Pendentes: {$pendingZipFiles->count()}");
        $this->line("Selecionados para esta execução: {$filesToDispatch->count()}");

        $dispatched = 0;
        $skipped = $alreadyImportedCount;

        foreach ($filesToDispatch as $file) {
            $fileName = $file['ObjectName'] ?? null;
            $remoteFilePath = $file['FullPath'] ?? null;

            if (!$fileName || !$remoteFilePath) {
                continue;
            }

            ImportTranslationJob::dispatch($fileName, $remoteFilePath, $ownerUserId)
                ->onQueue('default');

            $this->line("📤 Enfileirado: {$fileName}");
            $dispatched++;
        }

        $this->info("📊 Dispatch concluído");
        $this->line("✔ Enfileirados: {$dispatched}");
        $this->line("⏭️ Ignorados: {$skipped}");

        return self::SUCCESS;
    }

    private function fetchImportedArchiveNames(): array
    {
        return Translation::query()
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
    }
}
