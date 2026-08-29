<?php

namespace App\Console\Commands;

use App\Services\NintendoEshopSyncService;
use Illuminate\Console\Command;

class EshopSync extends Command
{
    protected $signature = 'eshop:sync
        {--region=BR : Regiao Nintendo, ex: BR}
        {--limit=100 : Quantidade maxima de paginas a sincronizar}
        {--query= : Filtra jogos pelo titulo}
        {--refresh-linked : Atualiza somente titulos ja vinculados ao eShop}';
    protected $description = 'Sincroniza catalogo oficial do Nintendo eShop usando o sitemap publico da loja';

    public function __construct(
        protected NintendoEshopSyncService $syncService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $stats = $this->syncService->sync([
            'region' => (string) $this->option('region'),
            'limit' => (int) $this->option('limit'),
            'query' => (string) $this->option('query'),
            'refresh_linked' => (bool) $this->option('refresh-linked'),
        ]);

        $this->table(
            ['region', 'targets', 'processed', 'upserted', 'linked_games', 'skipped', 'failed'],
            [[
                $stats['region'],
                $stats['targets'],
                $stats['processed'],
                $stats['upserted'],
                $stats['linked_games'],
                $stats['skipped'],
                $stats['failed'],
            ]]
        );

        return ($stats['processed'] > 0 || $stats['targets'] === 0) ? self::SUCCESS : self::FAILURE;
    }
}
