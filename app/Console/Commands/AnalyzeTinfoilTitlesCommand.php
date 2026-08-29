<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\TinfoilTitleAnalyzer;
use Illuminate\Console\Command;

class AnalyzeTinfoilTitlesCommand extends Command
{
    protected $signature = 'tinfoil:analyze-titles
        {--title-id=* : Analisa um ou mais TitleIDs específicos}
        {--all : Analisa todos os jogos base Switch ativos}
        {--limit=0 : Limita a quantidade ao usar --all}';

    protected $description = 'Analisa páginas da Tinfoil para coletar patches, build IDs e cheats por versão.';

    public function handle(TinfoilTitleAnalyzer $analyzer): int
    {
        $titleIds = collect((array) $this->option('title-id'))
            ->map(fn ($value) => nps_normalize_titleid((string) $value))
            ->filter()
            ->values();

        if ((bool) $this->option('all')) {
            $limit = max(0, (int) $this->option('limit'));
            $query = Game::query()
                ->selectRaw('DISTINCT UPPER(TRIM(titleid)) as titleid')
                ->where('status', 'active')
                ->where(function ($builder) {
                    $builder->whereRaw('LOWER(COALESCE(console, "")) like ?', ['%switch%'])
                        ->orWhereNotNull('eshop_nsuid');
                })
                ->whereRaw("UPPER(TRIM(titleid)) REGEXP '^[0-9A-F]{16}$'")
                ->orderBy('titleid');

            if ($limit > 0) {
                $query->limit($limit);
            }

            $titleIds = $query->pluck('titleid')->values();
        }

        if ($titleIds->isEmpty()) {
            $this->warn('Nenhum TitleID selecionado. Use --title-id=... ou --all.');

            return self::INVALID;
        }

        $ok = 0;
        $err = 0;

        foreach ($titleIds as $titleId) {
            $this->line("Analisando {$titleId}...");
            $result = $analyzer->analyzeAndPersist((string) $titleId);

            if ($result['ok'] ?? false) {
                $ok++;
                $patchCount = (int) data_get($result, 'summary.patch_count', 0);
                $cheatCount = (int) data_get($result, 'summary.cheat_count', 0);
                $this->info("  OK: {$patchCount} patches, {$cheatCount} cheats.");
            } else {
                $err++;
                $this->error('  FALHA: ' . (string) ($result['message'] ?? $result['reason'] ?? 'desconhecida'));
            }
        }

        $this->newLine();
        $this->info("Análises concluídas com sucesso: {$ok}");
        $this->info("Análises com falha: {$err}");

        return $err > 0 ? self::FAILURE : self::SUCCESS;
    }
}
