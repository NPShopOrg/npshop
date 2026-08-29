<?php

namespace App\Console\Commands;

use App\Services\TinfoilMetadataService;
use Illuminate\Console\Command;

class TinfoilRefreshTitle extends Command
{
    protected $signature = 'tinfoil:refresh-title {title} {--force}';
    protected $description = 'Scrape and cache Tinfoil metadata for a title.';

    public function __construct(private TinfoilMetadataService $metadataService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $title = strtoupper($this->argument('title'));
        if (!preg_match('/^01[0-9A-Z]{14}$/', $title)) {
            $this->error('TitleID must follow the 01xxxxxxxxxxxxxxxx pattern.');
            return Command::INVALID;
        }

        $this->info("Refreshing metadata for {$title}...");
        $resource = $this->metadataService->ensure($title, $this->option('force'));
        if (!$resource) {
            $this->error('Unable to fetch metadata.');
            return Command::FAILURE;
        }

        $this->info('Stored banner and icon in storage/public/tinfoil.');
        $this->info('Description and fields saved to tinfoil_resources table.');
        return Command::SUCCESS;
    }
}
