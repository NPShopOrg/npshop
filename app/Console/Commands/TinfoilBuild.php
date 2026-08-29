<?php
// app/Console/Commands/TinfoilBuild.php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use App\Services\TinfoilEncryptor;

class TinfoilBuild extends Command
{
    protected $signature = 'tinfoil:build
        {--input=storage/app/index.json : Caminho do JSON de entrada}
        {--key=storage/app/public.key : Caminho da chave pública RSA-2048}
        {--output=tinfoil/index.tfl : Caminho RELATIVO no disk(public) para gravar}
        {--vm= : Caminho opcional de VM blob}
        {--zlib : Comprimir com zlib antes de criptografar}';

    protected $description = 'Gera o arquivo .tfl compatível com Tinfoil (RSA-OAEP-SHA256 + AES-128-ECB zero-padding)';

    public function handle(TinfoilEncryptor $svc)
    {
        $input  = base_path($this->option('input'));
        $key    = base_path($this->option('key'));
        $vm     = $this->option('vm') ? base_path($this->option('vm')) : null;
        $zlib   = (bool)$this->option('zlib');
        $outRel = $this->option('output'); // ex: tinfoil/index.tfl

        // Gera num arquivo temporário local
        $tmp = storage_path('app/tmp_tinfoil_' . uniqid() . '.tfl');

        $svc->buildTfl($input, $key, $tmp, $vm, $zlib);

        // Publica no disk('public')
        $data = file_get_contents($tmp);
        @unlink($tmp);

        Storage::disk('public')->put($outRel, $data);

        $this->info("OK: public/{$outRel} gerado.");
        return self::SUCCESS;
    }
}
