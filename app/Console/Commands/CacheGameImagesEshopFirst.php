<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class CacheGameImagesEshopFirst extends Command
{
    protected $signature = 'games:cache-images-eshop-first
        {--only-missing : Só tenta quando AINDA não existe arquivo local válido}
        {--force : Rebaixa e sobrescreve mesmo que já exista no disco}
        {--onlyStored : Usa a TABELA games como origem (titleid/banner/image) em vez de gamedata}
        {--saves-only : Usa a TABELA saves como origem (titleid/banner/image) em vez de gamedata}
        {--titleid= : Processa apenas este TITLEID (ex: 0100ABCD12345678)}';

    protected $description = 'Cacheia banner/icone priorizando eShop (eshop_titles) e depois gamedata/tinfoil.';

    public function handle(): int
    {
        $args = [
            '--prefer-eshop' => true,
        ];

        if ((bool) $this->option('only-missing')) {
            $args['--only-missing'] = true;
        }
        if ((bool) $this->option('force')) {
            $args['--force'] = true;
        }
        if ((bool) $this->option('onlyStored')) {
            $args['--onlyStored'] = true;
        }
        if ((bool) $this->option('saves-only')) {
            $args['--saves-only'] = true;
        }

        $titleid = strtoupper(trim((string) ($this->option('titleid') ?? '')));
        if ($titleid !== '') {
            $args['--titleid'] = $titleid;
        }

        $exitCode = Artisan::call('games:cache-images', $args);
        $this->output->write(Artisan::output());

        return $exitCode === 0 ? self::SUCCESS : self::FAILURE;
    }
}
