<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class SystemEshopFetchNode extends Command
{
    protected $signature = 'system:eshop-fetch-node';
    public function handle()
    {
        $cmd = 'cd '.base_path('eshop').' && npm ci --no-audit --no-fund && npm run fetch';
        exec($cmd, $out, $code);
        if ($code !== 0) { $this->error('Node fetch falhou'); return self::FAILURE; }
        $this->info('Node fetch OK');
        return self::SUCCESS;
    }
}
