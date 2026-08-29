<?php

namespace App\Http\Controllers;

use App\Services\Storage\B2StorageProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NspNcaProxyController extends Controller
{
    public function stream(Request $request, string $contentId): StreamedResponse|Response
    {
        $source = $this->base64UrlDecode((string) $request->query('source', ''));
        $offset = filter_var($request->query('offset'), FILTER_VALIDATE_INT);
        $size = filter_var($request->query('size'), FILTER_VALIDATE_INT);

        if (
            $source === null
            || preg_match('#^games/[0-9a-f]{16}/.+\.nsp$#i', $source) !== 1
            || preg_match('/^[0-9a-f]{32}$/i', $contentId) !== 1
            || $offset === false
            || $size === false
            || $offset < 0
            || $size <= 0
        ) {
            return response('Invalid signed NCA range', 422);
        }

        $clientStart = 0;
        $clientEnd = $size - 1;
        $rangeHeader = trim((string) $request->header('Range', ''));
        $partial = $rangeHeader !== '';
        if ($partial) {
            if (preg_match('/^bytes=(\d+)-(\d*)$/', $rangeHeader, $match) !== 1) {
                return response('Unsupported Range header', 416);
            }
            $clientStart = (int) $match[1];
            $clientEnd = $match[2] !== '' ? (int) $match[2] : ($size - 1);
            if ($clientStart >= $size || $clientEnd < $clientStart) {
                return response('Range not satisfiable', 416, ['Content-Range' => "bytes */{$size}"]);
            }
            $clientEnd = min($clientEnd, $size - 1);
        }

        $absoluteStart = $offset + $clientStart;
        $absoluteEnd = $offset + $clientEnd;
        $contentLength = $clientEnd - $clientStart + 1;
        $url = app(B2StorageProvider::class)->generateCdnUrl($source);

        $headers = [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) $contentLength,
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'public, max-age=86400',
            'X-Nintendo-Content-ID' => strtolower($contentId),
        ];
        if ($partial) {
            $headers['Content-Range'] = "bytes {$clientStart}-{$clientEnd}/{$size}";
        }

        return response()->stream(function () use ($url, $absoluteStart, $absoluteEnd): void {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_HTTPHEADER => [
                    "Range: bytes={$absoluteStart}-{$absoluteEnd}",
                    'Accept-Encoding: identity',
                ],
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 0,
                CURLOPT_BUFFERSIZE => 1024 * 1024,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk): int {
                    if (connection_aborted()) {
                        return -1;
                    }
                    echo $chunk;
                    flush();
                    return strlen($chunk);
                },
            ]);
            curl_exec($curl);
            curl_close($curl);
        }, $partial ? 206 : 200, $headers);
    }

    private function base64UrlDecode(string $value): ?string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
            return null;
        }

        $padding = (4 - (strlen($value) % 4)) % 4;
        $decoded = base64_decode(strtr($value . str_repeat('=', $padding), '-_', '+/'), true);

        return $decoded === false ? null : ltrim(str_replace('\\', '/', $decoded), '/');
    }
}
