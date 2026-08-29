<?php

namespace App\Console\Commands;

use App\Services\GameUpdateSanitizerService;
use Illuminate\Console\Command;

class SanitizeGameUpdates extends Command
{
    protected $signature = 'games:sanitize-updates
        {--title-id=* : Sanitiza apenas os base_title_id informados}
        {--dry-run : Apenas simula, sem apagar banco/arquivo remoto}';

    protected $description = 'Mantém apenas os updates mais novos por jogo (bucket padrão e premium) e remove updates antigos, incluindo arquivo do Bunny.';

    public function handle(GameUpdateSanitizerService $sanitizer): int
    {
        $titleIds = collect((array) $this->option('title-id'))
            ->map(fn ($value) => strtoupper(trim((string) $value)))
            ->filter()
            ->values()
            ->all();

        $dryRun = (bool) $this->option('dry-run');
        $stats = $sanitizer->sanitize($titleIds, $dryRun);

        $this->info('Sanitize de game_updates concluído.');
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['titles_scanned', (int) ($stats['titles_scanned'] ?? 0)],
                ['rows_seen', (int) ($stats['rows_seen'] ?? 0)],
                ['rows_kept', (int) ($stats['rows_kept'] ?? 0)],
                ['rows_deleted', (int) ($stats['rows_deleted'] ?? 0)],
                ['rows_skipped_remote_delete_failed', (int) ($stats['rows_skipped_remote_delete_failed'] ?? 0)],
                ['remote_bunny_deleted', (int) ($stats['remote_bunny_deleted'] ?? 0)],
                ['remote_bunny_delete_skipped_shared_path', (int) ($stats['remote_bunny_delete_skipped_shared_path'] ?? 0)],
            ]
        );

        return self::SUCCESS;
    }
}

