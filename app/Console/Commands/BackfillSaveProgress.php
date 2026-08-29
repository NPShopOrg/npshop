<?php

namespace App\Console\Commands;

use App\Models\Save;
use App\Models\User;
use App\Services\SaveProgressManager;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackfillSaveProgress extends Command
{
    protected $signature = 'saves:backfill-progress
        {--user_id= : Processa apenas saves de um usuario}
        {--limit=0 : Limite maximo de saves para processar}
        {--refresh-insights : Reprocessa saves sem insights amigaveis}
        {--force : Reprocessa mesmo quando ja existe parse}
        {--dry-run : Nao grava no banco}';

    protected $description = 'Backfill de parsing/progresso para saves ja existentes';

    public function handle(
        SaveProgressManager $progressManager,
        GoogleDriveProvider $googleProvider,
        OneDriveProvider $oneDriveProvider
    ): int
    {
        $userId = $this->option('user_id');
        $limit = max(0, (int)$this->option('limit'));
        $force = (bool)$this->option('force');
        $refreshInsights = (bool)$this->option('refresh-insights');
        $dryRun = (bool)$this->option('dry-run');

        $query = Save::query()->orderByDesc('created_at');

        if (!empty($userId)) {
            $query->where('user_id', (int)$userId);
        }

        if (!$force) {
            $query->where(function ($q) use ($refreshInsights) {
                $q->whereNull('parsed_format')
                    ->orWhereNull('parsed_stats')
                    ->orWhereNull('progress_updated_at');

                if ($refreshInsights) {
                    $q->orWhere(function ($insightQuery) {
                        $insightQuery->whereNotNull('parsed_stats')
                            ->whereRaw("JSON_EXTRACT(parsed_stats, '$.npshop.insights.version') IS NULL");
                    });
                }
            });
        }

        $total = (clone $query)->count();
        if ($limit > 0) {
            $total = min($total, $limit);
        }

        if ($total <= 0) {
            $this->info('Nada para processar.');
            return self::SUCCESS;
        }

        $missingLocatorCount = (clone $query)
            ->where(function ($q) {
                $q->whereNull('gdrive_file_id')->orWhere('gdrive_file_id', '');
            })
            ->where(function ($q) {
                $q->whereNull('gdrive_path')->orWhere('gdrive_path', '');
            })
            ->where(function ($q) {
                $q->whereNull('path')->orWhere('path', '');
            })
            ->count();

        $this->line("sem_locators={$missingLocatorCount}");
        $this->info("Iniciando backfill de {$total} save(s)...");

        $processed = 0;
        $updated = 0;
        $missing = 0;
        $invalid = 0;
        $failed = 0;

        foreach ($query->cursor() as $save) {
            if ($limit > 0 && $processed >= $limit) {
                break;
            }

            $processed++;
            $this->line("[$processed/$total] Save {$save->id}");

            try {
                $owner = User::find($save->user_id);
                if (!$owner) {
                    $failed++;
                    $this->warn("  - owner ausente: user_id={$save->user_id}");
                    continue;
                }

                $source = null;
                $bytes = $this->loadSaveBytes($save, $owner, $googleProvider, $oneDriveProvider, $source);
                if (!is_string($bytes) || strlen($bytes) < 4) {
                    $missing++;
                    $this->warn("  - nao foi possivel baixar arquivo (reason={$source})");
                    continue;
                }

                $analysis = $progressManager->analyzeZip($bytes, basename((string)($save->path ?: $save->gdrive_path ?: 'save.zip')), [
                    'title_id' => $save->title_id,
                    'account_uid' => $save->slot_name,
                ]);

                if (empty($analysis['ok'])) {
                    $invalid++;
                    $this->warn("  - zip invalido (source={$source}, id={$save->id})");
                    continue;
                }

                if (!$dryRun) {
                    $save->fill([
                        'parsed_format' => $analysis['parsed_format'] ?? null,
                        'parsed_tools' => $analysis['parsed_tools'] ?? [],
                        'parsed_profiles' => $analysis['parsed_profiles'] ?? [],
                        'parsed_stats' => $analysis['parsed_stats'] ?? [],
                        'progress_percent' => $analysis['progress_percent'] ?? null,
                        'progress_updated_at' => now(),
                    ])->save();
                }

                $this->line("  - ok source={$source} progress=" . (($analysis['progress_percent'] ?? null) === null ? 'null' : $analysis['progress_percent']));
                $updated++;
            } catch (\Throwable $e) {
                $failed++;
                $this->error("  - erro: {$e->getMessage()}");
            }
        }

        $this->info('Backfill finalizado.');
        $this->line("processados={$processed}");
        $this->line("atualizados={$updated}");
        $this->line("missing={$missing}");
        $this->line("invalid={$invalid}");
        $this->line("failed={$failed}");

        return self::SUCCESS;
    }

    private function loadSaveBytes(
        Save $save,
        User $owner,
        GoogleDriveProvider $googleProvider,
        OneDriveProvider $oneDriveProvider,
        ?string &$source = null
    ): ?string {
        $provider = strtolower((string)($save->storage_provider ?: 'google'));
        $fileId = (string)($save->gdrive_file_id ?? '');
        $path = (string)($save->path ?? '');
        $gdrivePath = (string)($save->gdrive_path ?? '');

        if ($fileId === '' && $gdrivePath === '' && $path === '') {
            $source = 'missing_locators';
            return null;
        }

        // 1) Provider remoto preferencial
        if ($provider === 'onedrive' && $fileId !== '') {
            $source = 'onedrive';
            return $this->downloadAllByRange($oneDriveProvider, $owner, $fileId);
        }

        if ($provider === 'google' && $fileId !== '') {
            $source = 'google';
            return $this->downloadAllByRange($googleProvider, $owner, $fileId);
        }

        // 2) Fallback legados
        if ($fileId !== '') {
            $source = 'google_fallback';
            $bytes = $this->downloadAllByRange($googleProvider, $owner, $fileId);
            if (is_string($bytes) && $bytes !== '') {
                return $bytes;
            }

            $source = 'onedrive_fallback';
            $bytes = $this->downloadAllByRange($oneDriveProvider, $owner, $fileId);
            if (is_string($bytes) && $bytes !== '') {
                return $bytes;
            }
        }

        if ($gdrivePath !== '') {
            $source = 'google_disk_path';
            try {
                if (Storage::disk('google')->exists($gdrivePath)) {
                    return Storage::disk('google')->get($gdrivePath);
                }
            } catch (\Throwable $e) {
                $source = 'google_disk_error:' . $e->getMessage();
            }
        }

        // uploads antigos podem estar no disk "saves"
        if ($path !== '') {
            $source = 'saves_disk';
            try {
                if (Storage::disk('saves')->exists($path)) {
                    return Storage::disk('saves')->get($path);
                }
            } catch (\Throwable $e) {
                $source = 'saves_disk_error:' . $e->getMessage();
            }
        }

        if ($path !== '' && Storage::exists($path)) {
            $source = 'local';
            return Storage::get($path);
        }

        $source = 'not_found_on_any_source';
        return null;
    }

    private function downloadAllByRange(object $provider, User $owner, string $fileId): ?string
    {
        try {
            $meta = $provider->getFileMeta($owner, $fileId);
            if (!$meta) {
                return null;
            }

            $size = (int)($meta->size ?? 0);
            if ($size <= 0) {
                return null;
            }

            $chunkSize = 4 * 1024 * 1024; // 4MB
            $offset = 0;
            $out = '';

            while ($offset < $size) {
                $len = min($chunkSize, $size - $offset);
                $part = $provider->downloadRange($owner, $fileId, $offset, $len);
                if (!is_string($part) || $part === '') {
                    return null;
                }
                $out .= $part;
                $offset += strlen($part);
            }

            return strlen($out) === $size ? $out : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
