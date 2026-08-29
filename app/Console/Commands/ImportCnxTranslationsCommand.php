<?php

namespace App\Console\Commands;

use App\Services\CnxTranslationImporter;
use Illuminate\Console\Command;

class ImportCnxTranslationsCommand extends Command
{
    protected $signature = 'translations:import-cnx
        {--title-id= : Importa apenas um TitleID}
        {--limit=0 : Limita a quantidade de traducoes processadas}
        {--refresh : Reprocessa entradas ja importadas}
        {--timeout=90 : Timeout HTTP em segundos}';

    protected $description = 'Importa traducoes do feed do CNX-Updater para o modulo local de translations.';

    public function __construct(
        private CnxTranslationImporter $importer,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $result = $this->importer->import([
            'title_id' => (string) $this->option('title-id'),
            'limit' => (int) $this->option('limit'),
            'refresh' => (bool) $this->option('refresh'),
            'timeout' => (int) $this->option('timeout'),
        ]);

        if (!($result['ok'] ?? false)) {
            $this->error(match ($result['error'] ?? null) {
                'missing_system_user' => 'Nao foi encontrado usuario para created_by.',
                default => 'Falha ao iniciar importacao das traducoes CNX.',
            });

            return self::FAILURE;
        }

        $summary = $result['summary'] ?? [];
        $this->info('Feed: ' . (string) ($summary['feed_url'] ?? CnxTranslationImporter::DEFAULT_FEED_URL));
        $this->info('Processadas: ' . (int) ($summary['processed'] ?? 0));
        $this->info('Criadas: ' . (int) ($summary['created'] ?? 0));
        $this->info('Atualizadas: ' . (int) ($summary['updated'] ?? 0));
        $this->info('Ignoradas: ' . (int) ($summary['skipped'] ?? 0));
        $this->info('Falhas: ' . (int) ($summary['failed'] ?? 0));
        $this->info('Publicas: ' . (int) ($summary['public'] ?? 0));
        $this->info('Privadas pendentes: ' . (int) ($summary['private'] ?? 0));

        foreach (($result['items'] ?? []) as $item) {
            $line = sprintf(
                '[%s] %s (%s)',
                strtoupper((string) ($item['status'] ?? 'unknown')),
                (string) ($item['title'] ?? 'Sem titulo'),
                (string) ($item['title_id'] ?? 'sem-titleid')
            );

            if (!empty($item['reason'])) {
                $line .= ' - ' . (string) $item['reason'];
            } elseif (isset($item['known_builds'])) {
                $line .= ' - builds conhecidos: ' . (int) $item['known_builds'];
            }

            $this->line($line);
        }

        return self::SUCCESS;
    }
}
