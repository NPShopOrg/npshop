<?php

namespace App\Http\Controllers;

use App\Services\Storage\B2StorageProvider;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NimNcaController extends Controller
{
    // Manifesto: title_id -> [ content_id -> [b2_path, offset, size] ]
    // Gerado por: php artisan nim:generate-manifest <title_id>
    private static function loadManifest(string $titleId): ?array
    {
        $path = storage_path("nim_manifests/{$titleId}.json");
        if (!file_exists($path)) return null;
        return json_decode(file_get_contents($path), true);
    }

    public function contentMap(string $titleId): \Illuminate\Http\Response
    {
        $titleId = strtolower($titleId);
        $path    = storage_path("nim_manifests/nim_content_map_{$titleId}.json");

        if (!file_exists($path)) {
            return response('Content map not found', 404);
        }

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'application/json',
        ]);
    }

    // Gera um manifesto "nps-v1" para o downloader paralelo do sysmodule
    // (nps_runner, modo download-only) a partir do content_map já existente do
    // NIM MITM. O content_map traz, por content_id: { url, sha256, size }, mais
    // um "_meta" mapeando title_id -> content_id do meta NCA. O sha256 do NCA
    // program pode vir vazio (não computado) — o sysmodule, em modo lenient,
    // valida por tamanho quando não há hash.
    public function npsManifest(string $titleId): \Illuminate\Http\Response
    {
        $titleId = strtolower($titleId);
        $path    = storage_path("nim_manifests/nim_content_map_{$titleId}.json");

        if (!file_exists($path)) {
            return response('Content map not found', 404);
        }

        $map = json_decode(file_get_contents($path), true);
        if (!is_array($map)) {
            return response('Invalid content map', 500);
        }

        $metaCid = '';
        if (isset($map['_meta']) && is_array($map['_meta'])) {
            $metaCid = strtolower((string) ($map['_meta'][$titleId] ?? reset($map['_meta'])));
        }

        // Coleta as entradas de NCA (ignora chaves de controle como "_meta").
        $entries = [];
        foreach ($map as $cid => $entry) {
            if ($cid === '_meta' || !is_array($entry)) continue;
            if (!isset($entry['url'], $entry['size'])) continue;
            $entries[strtolower($cid)] = $entry;
        }

        if (empty($entries)) {
            return response('No NCAs in content map', 404);
        }

        // Maior NCA (excluindo o meta) = program.
        $programCid = '';
        $programSize = -1;
        foreach ($entries as $cid => $entry) {
            if ($cid === $metaCid) continue;
            if ((int) $entry['size'] > $programSize) {
                $programSize = (int) $entry['size'];
                $programCid  = $cid;
            }
        }

        $ncas = [];
        foreach ($entries as $cid => $entry) {
            if ($cid === $metaCid) {
                $type = 'meta';     $prio = 0;
            } elseif ($cid === $programCid) {
                $type = 'program';  $prio = 2;
            } else {
                $type = 'control';  $prio = 1;
            }

            $ncas[] = [
                'file'     => "{$type}_{$cid}.nca",
                'type'     => $type,
                'size'     => (int) $entry['size'],
                'priority' => $prio,
                'sha256'   => (string) ($entry['sha256'] ?? ''),
                'url'      => (string) $entry['url'],
            ];
        }

        // Ordena por prioridade (meta -> control -> program) só por clareza.
        usort($ncas, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        $manifest = [
            'schema'       => 'nps-v1',
            'titleid'      => $titleId,
            'content_type' => 'application/x-nx-nca-set',
            'ncas'         => $ncas,
        ];

        return response(json_encode($manifest, JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json',
        ]);
    }

    public function stream(Request $request, string $titleId, string $contentId): StreamedResponse|\Illuminate\Http\Response
    {
        $titleId   = strtolower($titleId);
        $contentId = strtolower($contentId);

        $manifest = self::loadManifest($titleId);
        if (!$manifest || !isset($manifest[$contentId])) {
            return response('NCA not found', 404);
        }

        $entry   = $manifest[$contentId];
        $b2Path  = $entry['b2_path'];
        $offset  = (int) $entry['offset'];
        $size    = (int) $entry['size'];
        $sha256  = $entry['sha256'] ?? '';

        // Suporte a Range request do NIM
        $rangeStart = $offset;
        $rangeEnd   = $offset + $size - 1;

        if ($request->hasHeader('Range')) {
            preg_match('/bytes=(\d+)-(\d*)/', $request->header('Range'), $m);
            $clientStart = (int) ($m[1] ?? 0);
            $clientEnd   = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : ($offset + $size - 1);
            $rangeStart  = $offset + $clientStart;
            $rangeEnd    = min($offset + $clientEnd, $offset + $size - 1);
        }

        $rangeStart    = max(0, $rangeStart);
        $rangeEnd      = max($rangeStart, $rangeEnd);
        $contentLength = $rangeEnd - $rangeStart + 1;
        $isPartial     = $request->hasHeader('Range');
        $statusCode    = $isPartial ? 206 : 200;

        $localPath = storage_path('nim_local/' . $b2Path);
        $serveLocal = file_exists($localPath);

        return response()->stream(function () use ($serveLocal, $localPath, $b2Path, $rangeStart, $rangeEnd) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            if ($serveLocal) {
                $fh = fopen($localPath, 'rb');
                fseek($fh, $rangeStart);
                $remaining = $rangeEnd - $rangeStart + 1;
                while ($remaining > 0 && !feof($fh)) {
                    if (connection_aborted()) break;
                    $chunk = fread($fh, min(65536, $remaining));
                    if ($chunk === false) break;
                    echo $chunk;
                    flush();
                    $remaining -= strlen($chunk);
                }
                fclose($fh);
                return;
            }

            $b2  = app(B2StorageProvider::class);
            $url = $b2->generateCdnUrl($b2Path, 3600);

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_HTTPHEADER     => ["Range: bytes={$rangeStart}-{$rangeEnd}"],
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_BUFFERSIZE     => 65536,
                CURLOPT_TIMEOUT        => 300,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_WRITEFUNCTION  => static function ($ch, string $data): int {
                    if (connection_aborted()) {
                        return -1;
                    }
                    echo $data;
                    flush();
                    return strlen($data);
                },
            ]);

            $ok       = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }, $statusCode, [
            'Content-Type'            => 'application/octet-stream',
            'Content-Length'          => (string) $contentLength,
            'Accept-Ranges'           => 'bytes',
            'Cache-Control'           => 'no-store',
            'X-Nintendo-Content-Hash' => $sha256,
            'X-Nintendo-Content-ID'   => $contentId,
        ]);
    }
}
