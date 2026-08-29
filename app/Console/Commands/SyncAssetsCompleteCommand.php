<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class SyncAssetsCompleteCommand extends Command
{
    protected $signature = 'assets:sync-complete
        {--only-missing : Sincroniza apenas faltantes}
        {--force : Forca recache/sobrescrita}
        {--games-only : Executa apenas sync de games}
        {--forwarders-only : Executa apenas sync de forwarders}
        {--titleid=* : Restringe a titleids especificos}
        {--limit=0 : Limite de titleids no sync de forwarders}';

    protected $description = 'Orquestra sync completo de assets (games + forwarders), com modo only-missing';

    public function handle(): int
    {
        $onlyMissing = (bool) $this->option('only-missing');
        $force = (bool) $this->option('force');
        $gamesOnly = (bool) $this->option('games-only');
        $forwardersOnly = (bool) $this->option('forwarders-only');
        $titleIds = collect((array) $this->option('titleid'))
            ->map(fn ($v) => strtoupper(trim((string) $v)))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $limit = max(0, (int) $this->option('limit'));

        if ($gamesOnly && $forwardersOnly) {
            $this->error('Use apenas uma opcao entre --games-only e --forwarders-only.');
            return self::FAILURE;
        }

        if (!$forwardersOnly) {
            $this->info('1/2 Sync de assets de games...');
            if (count($titleIds) > 0) {
                foreach ($titleIds as $titleId) {
                    $args = ['--titleid' => $titleId, '--prefer-eshop' => true];
                    if ($onlyMissing) {
                        $args['--only-missing'] = true;
                    }
                    if ($force) {
                        $args['--force'] = true;
                    }
                    Artisan::call('games:cache-images', $args);
                    $this->line(trim(Artisan::output()));
                }
            } else {
                $args = ['--prefer-eshop' => true];
                if ($onlyMissing) {
                    $args['--only-missing'] = true;
                }
                if ($force) {
                    $args['--force'] = true;
                }
                Artisan::call('games:cache-images', $args);
                $this->line(trim(Artisan::output()));
            }
        }

        if (!$gamesOnly) {
            $this->info('2/2 Sync de icons de forwarders (MagicMonkei)...');
            $args = [];
            if ($onlyMissing) {
                $args['--only-missing'] = true;
            }
            if ($force) {
                $args['--force'] = true;
            }
            if ($limit > 0) {
                $args['--limit'] = $limit;
            }

            $forwarderTitleIds = array_values(array_filter(
                $titleIds,
                fn (string $v): bool => preg_match('/^05[0-9A-F]{14}$/', $v) === 1
            ));
            if (count($forwarderTitleIds) > 0) {
                $args['--titleid'] = $forwarderTitleIds;
            }

            Artisan::call('forwarders:sync-magic-icons', $args);
            $this->line(trim(Artisan::output()));
        }

        $this->info('Sync completo finalizado.');

        return self::SUCCESS;
    }
}
