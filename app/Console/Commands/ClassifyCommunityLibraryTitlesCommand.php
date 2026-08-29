<?php

namespace App\Console\Commands;

use App\Support\StorageProviderCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClassifyCommunityLibraryTitlesCommand extends Command
{
    protected $signature = 'games:classify-community-titles {--dry-run : Apenas mostra totais sem aplicar}';

    protected $description = 'Classifica títulos da biblioteca comunitária em Switch/Retro/Homebrew usando regra interna de TITLEID e metadados retro.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $communityProviders = StorageProviderCatalog::community();

        $base = DB::table('games')
            ->whereIn('storage_provider', $communityProviders)
            ->where('status', 'active');

        $total = (clone $base)->count();
        $this->info("Registros comunitários ativos: {$total}");

        if ($total === 0) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            $switchCount = (clone $base)
                ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) REGEXP '^0100[0-9A-F]{12}$'")
                ->count();
            $homebrewCount = (clone $base)
                ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) REGEXP '^05[0-9A-F]{14}$'")
                ->count();
            $otherCount = max(0, $total - $switchCount - $homebrewCount);

            $this->line("Switch nativo (0100...): {$switchCount}");
            $this->line("Homebrew (05...): {$homebrewCount}");
            $this->line("Retro/outros: {$otherCount}");

            return self::SUCCESS;
        }

        // 1) Usa retro metadata quando existir console_name.
        $retroUpdated = DB::update("
            UPDATE games g
            INNER JOIN retro_game_metadata rm
                ON UPPER(TRIM(rm.titleid)) = UPPER(TRIM(g.titleid))
            SET g.console = COALESCE(NULLIF(TRIM(rm.console_name), ''), 'Retro')
            WHERE g.storage_provider IN ('" . implode("','", array_map('addslashes', $communityProviders)) . "')
              AND g.status = 'active'
        ");

        // 2) Homebrew (prefixo 05...).
        $homebrewUpdated = (clone $base)
            ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) REGEXP '^05[0-9A-F]{14}$'")
            ->update(['console' => 'Homebrew']);

        // 3) Switch nativo.
        $switchUpdated = (clone $base)
            ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) REGEXP '^0100[0-9A-F]{12}$'")
            ->update(['console' => 'Switch']);

        // 4) Restante vira Retro.
        $retroFallbackUpdated = (clone $base)
            ->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) NOT REGEXP '^[0-9A-F]{16}$'")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(titleid, ''))) REGEXP '^(?!0100|05)[0-9A-F]{16}$'");
            })
            ->update(['console' => 'Retro']);

        $this->info("Classificação aplicada.");
        $this->line("Atualizados por retro metadata: {$retroUpdated}");
        $this->line("Atualizados como Homebrew: {$homebrewUpdated}");
        $this->line("Atualizados como Switch: {$switchUpdated}");
        $this->line("Atualizados como Retro fallback: {$retroFallbackUpdated}");

        return self::SUCCESS;
    }
}

