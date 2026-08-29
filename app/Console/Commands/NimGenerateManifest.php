<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class NimGenerateManifest extends Command
{
    protected $signature   = 'nim:generate-manifest {title_id}';
    protected $description = 'Gera manifesto NCA para NIM MITM a partir do NSP no B2';

    public function handle(): int
    {
        $titleId = strtoupper($this->argument('title_id'));
        $game    = Game::where('titleid', $titleId)->first();

        if (!$game) {
            $this->error("Jogo não encontrado: {$titleId}");
            return 1;
        }

        $b2      = app(B2StorageProvider::class);
        $b2Path  = (string) $game->url;
        $nspUrl  = $b2->generateCdnUrl($b2Path, 7200);

        $this->info("Baixando header PFS0 de {$b2Path}...");
        $resp = Http::withHeaders(['Range' => 'bytes=0-16383'])->get($nspUrl);
        if (!$resp->successful()) {
            $this->error('Falha ao baixar header: ' . $resp->status());
            return 1;
        }

        $data      = $resp->body();
        $numFiles  = unpack('V', substr($data, 4, 4))[1];
        $strSz     = unpack('V', substr($data, 8, 4))[1];
        $headerSz  = 16 + $numFiles * 24 + $strSz;
        $strOff    = 16 + $numFiles * 24;

        $ncas = [];
        for ($i = 0; $i < $numFiles; $i++) {
            $base    = 16 + $i * 24;
            $dataOff = unpack('P', substr($data, $base,     8))[1];
            $size    = unpack('P', substr($data, $base + 8, 8))[1];
            $nameOff = unpack('V', substr($data, $base + 16, 4))[1];
            $nameEnd = strpos($data, "\x00", $strOff + $nameOff);
            $name    = substr($data, $strOff + $nameOff, $nameEnd - ($strOff + $nameOff));

            if (!str_ends_with($name, '.nca')) continue;

            $cid    = (string) preg_replace('/\.(cnmt\.)?nca$/', '', $name);
            $absOff = $headerSz + $dataOff;
            $ncas[$cid] = ['offset' => $absOff, 'size' => $size, 'name' => $name];
        }

        $this->info('NCAs encontradas: ' . count($ncas));

        // Calcular SHA256 das NCAs pequenas (<= 100MB)
        $manifest = [];
        foreach ($ncas as $cid => $entry) {
            $sha256 = '';
            if ($entry['size'] <= 100 * 1024 * 1024) {
                $this->info("  SHA256 {$cid} ({$entry['size']} bytes)...");
                $freshUrl = $b2->generateCdnUrl($b2Path, 7200);
                $end      = $entry['offset'] + $entry['size'] - 1;
                $ncaResp  = Http::withHeaders(['Range' => "bytes={$entry['offset']}-{$end}"])->get($freshUrl);
                if ($ncaResp->successful()) {
                    $sha256 = hash('sha256', $ncaResp->body());
                }
            } else {
                $this->warn("  SHA256 pulado para {$cid} ({$entry['size']} bytes, muito grande)");
            }

            $manifest[$cid] = [
                'b2_path' => $b2Path,
                'offset'  => $entry['offset'],
                'size'    => $entry['size'],
                'sha256'  => $sha256,
            ];
        }

        $dir = storage_path('nim_manifests');
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $outPath = "{$dir}/" . strtolower($titleId) . '.json';
        file_put_contents($outPath, json_encode($manifest, JSON_PRETTY_PRINT));
        $this->info("Manifesto salvo em {$outPath}");

        // Gerar nim_content_map.json
        $baseUrl    = rtrim((string) config('app.url'), '/');
        $titleIdLower = strtolower($titleId);

        // Detectar CNMT (filename termina em .cnmt.nca → content_id é sem o .cnmt.nca)
        $cnmtContentId = null;
        foreach ($ncas as $cid => $entry) {
            if (str_ends_with($entry['name'], '.cnmt.nca')) {
                $cnmtContentId = $cid;
                break;
            }
        }

        // _meta: title_id → CNMT content_id (necessário para lookup do proxy NIM)
        $contentMap = [];
        if ($cnmtContentId) {
            $contentMap['_meta'] = [
                $titleIdLower => $cnmtContentId,
            ];
        }

        foreach ($manifest as $cid => $entry) {
            $contentMap[$cid] = [
                'url'    => "{$baseUrl}/api/nim-nca/{$titleIdLower}/{$cid}",
                'sha256' => $entry['sha256'],
                'size'   => $entry['size'],
            ];
        }

        $mapPath = storage_path('nim_manifests/nim_content_map_' . $titleIdLower . '.json');
        file_put_contents($mapPath, json_encode($contentMap, JSON_PRETTY_PRINT));
        $this->info("Content map salvo em {$mapPath}");
        if ($cnmtContentId) {
            $this->info("CNMT detectado: {$cnmtContentId}");
        } else {
            $this->warn('CNMT não detectado — _meta section omitida');
        }

        return 0;
    }
}
