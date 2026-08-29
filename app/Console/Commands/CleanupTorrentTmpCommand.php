<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CleanupTorrentTmpCommand extends Command
{
    protected $signature = 'torrent:cleanup-tmp
        {--hours=6 : Remove diretorios mais antigos que N horas}
        {--path= : Caminho base dos temporarios (default: storage/app/tmp_torrents)}
        {--pattern=torrent_* : Glob dos diretorios a remover (ex.: conv_* p/ tmp_admin_uploads)}
        {--dry-run : Apenas mostra o que seria removido}';

    protected $description = 'Remove diretorios temporarios antigos de processamento de torrents.';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $dryRun = (bool) $this->option('dry-run');
        $root = trim((string) $this->option('path'));
        $root = $root !== '' ? $root : storage_path('app/tmp_torrents');

        if (!is_dir($root)) {
            $this->warn("Diretorio inexistente: {$root}");
            return self::SUCCESS;
        }

        $threshold = now()->subHours($hours)->getTimestamp();
        $removed = 0;
        $failed = 0;

        $pattern = trim((string) $this->option('pattern')) ?: 'torrent_*';
        foreach (glob(rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $pattern) ?: [] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            $mtime = @filemtime($dir);
            if ($mtime === false || $mtime >= $threshold) {
                continue;
            }

            if ($dryRun) {
                $this->line("[dry-run] {$dir}");
                continue;
            }

            if (File::deleteDirectory($dir)) {
                $removed++;
            } else {
                $failed++;
                $this->warn("Falha ao remover: {$dir}");
            }
        }

        $this->info("Limpeza concluida. removidos={$removed} falhas={$failed} horas={$hours}");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

