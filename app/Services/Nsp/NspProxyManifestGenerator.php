<?php

namespace App\Services\Nsp;

use App\Models\TitledbEntry;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;

class NspProxyManifestGenerator
{
    /** @var array<string,array<string,mixed>> */
    private array $titleDbNcaCache = [];

    public function __construct(
        private readonly NspManifestBuilder $builder,
        private readonly B2StorageProvider $b2Provider
    ) {
    }

    /**
     * Generates a manifest after reading only the PFS0 header from the NSP.
     * NCA bodies stay inside the NSP and are exposed by signed range-proxy URLs.
     *
     * @return array{manifest_key:string,nca_count:int,uploaded_ncas:int,reused_ncas:int}
     */
    public function generate(string $nspKey, ?callable $progress = null): array
    {
        $package = $this->builder->resolvePackage($nspKey);
        $this->notify($progress, 'read_header', $nspKey);
        $ncas = $this->readNspEntries($nspKey);
        $this->applyContentTypes($ncas, $package['titleid']);

        $manifestNcas = [];
        foreach ($ncas as $nca) {
            $manifestNcas[] = [
                'basename' => $nca['name'],
                'size' => $nca['size'],
                'sha256' => '',
                'type' => $nca['type'],
                'url' => URL::signedRoute('nsp-nca.proxy', [
                    'contentId' => $nca['content_id'],
                    'source' => $this->base64UrlEncode($nspKey),
                    'offset' => $nca['offset'],
                    'size' => $nca['size'],
                ]),
            ];
        }

        $manifest = $this->builder->build($nspKey, $manifestNcas, true);
        $json = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ) . "\n";
        $manifestKey = $this->builder->manifestKey($nspKey);

        $this->notify($progress, 'upload_manifest', $manifestKey);
        if (!$this->b2Provider->uploadString($json, $manifestKey)) {
            throw new RuntimeException("Failed to upload manifest: {$manifestKey}");
        }

        return [
            'manifest_key' => $manifestKey,
            'nca_count' => count($ncas),
            'uploaded_ncas' => 0,
            'reused_ncas' => 0,
        ];
    }

    /**
     * @return list<array{content_id:string,name:string,offset:int,size:int,type:string}>
     */
    public function parsePfs0Header(string $data): array
    {
        if (strlen($data) < 16 || substr($data, 0, 4) !== 'PFS0') {
            throw new RuntimeException('Invalid PFS0 header magic.');
        }

        $fileCount = (int) $this->unpackUint32(substr($data, 4, 4));
        $stringTableSize = (int) $this->unpackUint32(substr($data, 8, 4));
        if ($fileCount <= 0 || $fileCount > 100000 || $stringTableSize < 0 || $stringTableSize > 16 * 1024 * 1024) {
            throw new RuntimeException('Invalid PFS0 file count or string table size.');
        }

        $stringTableOffset = 16 + ($fileCount * 24);
        $headerSize = $stringTableOffset + $stringTableSize;
        if (strlen($data) < $headerSize) {
            throw new RuntimeException("Incomplete PFS0 header: need {$headerSize} bytes, received " . strlen($data) . '.');
        }

        $entries = [];
        for ($index = 0; $index < $fileCount; $index++) {
            $entryOffset = 16 + ($index * 24);
            $dataOffset = $this->unpackUint64(substr($data, $entryOffset, 8));
            $size = $this->unpackUint64(substr($data, $entryOffset + 8, 8));
            $nameOffset = (int) $this->unpackUint32(substr($data, $entryOffset + 16, 4));
            if ($nameOffset < 0 || $nameOffset >= $stringTableSize) {
                throw new RuntimeException('Invalid PFS0 filename offset.');
            }

            $nameStart = $stringTableOffset + $nameOffset;
            $nameEnd = strpos($data, "\0", $nameStart);
            if ($nameEnd === false || $nameEnd >= $headerSize) {
                throw new RuntimeException('Invalid PFS0 filename terminator.');
            }

            $name = substr($data, $nameStart, $nameEnd - $nameStart);
            if (preg_match('/^([0-9a-f]{32})(?:\.cnmt)?\.nca$/i', $name, $match) !== 1) {
                continue;
            }
            if ($size <= 0 || $dataOffset < 0) {
                throw new RuntimeException("Invalid PFS0 NCA range for {$name}.");
            }

            $entries[] = [
                'content_id' => strtolower($match[1]),
                'name' => $name,
                'offset' => $headerSize + $dataOffset,
                'size' => $size,
                'type' => str_ends_with(strtolower($name), '.cnmt.nca') ? 'meta' : 'unknown',
            ];
        }

        if ($entries === []) {
            throw new RuntimeException('No NCA entries were found in the PFS0 header.');
        }

        return $entries;
    }

    /**
     * @return list<array{content_id:string,name:string,offset:int,size:int,type:string}>
     */
    private function readNspEntries(string $nspKey): array
    {
        $initial = $this->downloadRange($nspKey, 0, 16);
        if (substr($initial, 0, 4) !== 'PFS0') {
            throw new RuntimeException("B2 object is not a PFS0 NSP: {$nspKey}");
        }

        $fileCount = (int) $this->unpackUint32(substr($initial, 4, 4));
        $stringTableSize = (int) $this->unpackUint32(substr($initial, 8, 4));
        $headerSize = 16 + ($fileCount * 24) + $stringTableSize;
        if ($fileCount <= 0 || $fileCount > 100000 || $headerSize < 16 || $headerSize > 32 * 1024 * 1024) {
            throw new RuntimeException("Unreasonable PFS0 header size for {$nspKey}.");
        }

        return $this->parsePfs0Header($this->downloadRange($nspKey, 0, $headerSize));
    }

    private function downloadRange(string $nspKey, int $start, int $length): string
    {
        $end = $start + $length - 1;
        $response = Http::timeout(60)
            ->connectTimeout(15)
            ->withHeaders([
                'Range' => "bytes={$start}-{$end}",
                'Accept-Encoding' => 'identity',
            ])
            ->get($this->b2Provider->generateCdnUrl($nspKey));

        if (!in_array($response->status(), [200, 206], true)) {
            throw new RuntimeException("B2 range request failed with HTTP {$response->status()} for {$nspKey}.");
        }

        $body = $response->body();
        if (strlen($body) < $length) {
            throw new RuntimeException("Short B2 range response for {$nspKey}: expected {$length}, got " . strlen($body) . '.');
        }

        return substr($body, 0, $length);
    }

    /**
     * @param list<array{content_id:string,name:string,offset:int,size:int,type:string}> $entries
     */
    private function applyContentTypes(array &$entries, string $titleId): void
    {
        $index = $this->titleDbNcas($titleId);
        $largestUnknownIndex = null;
        $largestUnknownSize = -1;

        foreach ($entries as $position => &$entry) {
            $metadata = $index[$entry['content_id']] ?? null;
            if (is_array($metadata) && is_numeric($metadata['contentType'] ?? null)) {
                $entry['type'] = $this->contentTypeName((int) $metadata['contentType']);
            }

            if ($entry['type'] === 'unknown' && $entry['size'] > $largestUnknownSize) {
                $largestUnknownSize = $entry['size'];
                $largestUnknownIndex = $position;
            }
        }
        unset($entry);

        // Homebrew and titles absent from TitleDB still get a useful manifest:
        // CNMT is identified by filename, the largest remaining NCA is program,
        // and small remaining entries are treated as control.
        if ($largestUnknownIndex !== null) {
            $entries[$largestUnknownIndex]['type'] = 'program';
        }
        foreach ($entries as &$entry) {
            if ($entry['type'] === 'unknown') {
                $entry['type'] = 'control';
            }
        }
        unset($entry);
    }

    /** @return array<string,mixed> */
    private function titleDbNcas(string $titleId): array
    {
        $key = strtolower($titleId);
        if (array_key_exists($key, $this->titleDbNcaCache)) {
            return $this->titleDbNcaCache[$key];
        }

        try {
            $entry = TitledbEntry::query()
                ->whereRaw('LOWER(titleid) = ?', [$key])
                ->first(['ncas']);
            $ncas = is_array($entry?->ncas) ? $entry->ncas : [];
        } catch (Throwable) {
            $ncas = [];
        }

        return $this->titleDbNcaCache[$key] = array_change_key_case($ncas, CASE_LOWER);
    }

    private function contentTypeName(int $contentType): string
    {
        return match ($contentType) {
            0 => 'program',
            1 => 'meta',
            2 => 'control',
            3 => 'manual',
            4 => 'data',
            5 => 'public_data',
            6 => 'delta_fragment',
            default => 'unknown',
        };
    }

    private function unpackUint32(string $bytes): int
    {
        return (int) (unpack('Vvalue', $bytes)['value'] ?? 0);
    }

    private function unpackUint64(string $bytes): int
    {
        $parts = unpack('Vlow/Vhigh', $bytes);
        $low = (int) ($parts['low'] ?? 0);
        $high = (int) ($parts['high'] ?? 0);
        if ($high > 0x7FFFFFFF) {
            throw new RuntimeException('PFS0 offset exceeds signed 64-bit range.');
        }

        return ($high << 32) | $low;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function notify(?callable $progress, string $phase, string $target): void
    {
        if ($progress !== null) {
            $progress($phase, $target);
        }
    }
}
