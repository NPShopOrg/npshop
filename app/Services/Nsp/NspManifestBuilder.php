<?php

namespace App\Services\Nsp;

use InvalidArgumentException;

class NspManifestBuilder
{
    private string $schema;
    private string $cdnBaseUrl;

    public function __construct(?string $schema = null, ?string $cdnBaseUrl = null)
    {
        $this->schema = trim($schema ?? (string) config('nsp-manifests.schema', 'nps-v1'));
        $this->cdnBaseUrl = rtrim($cdnBaseUrl ?? nps_cdn_base_url(), '/');
    }

    /**
     * @return array{titleid:string,content_type:string}
     */
    public function resolvePackage(string $nspKey): array
    {
        $key = $this->normalizeKey($nspKey);
        if (preg_match('#^games/([0-9a-f]{16})/(.+\.nsp)$#i', $key, $rootMatch) !== 1) {
            throw new InvalidArgumentException("Unsupported NSP storage path: {$key}");
        }

        $baseTitleId = strtoupper($rootMatch[1]);
        $relativePath = $rootMatch[2];

        if (preg_match('#^base/#i', $relativePath) === 1) {
            return ['titleid' => $baseTitleId, 'content_type' => 'base'];
        }

        if (preg_match('#^updates?/(.+)$#i', $relativePath, $match) === 1) {
            return [
                'titleid' => $this->lastTitleIdInPath($match[1], $baseTitleId),
                'content_type' => 'update',
            ];
        }

        if (preg_match('#^dlcs?/(.+)$#i', $relativePath, $match) === 1) {
            return [
                'titleid' => $this->lastTitleIdInPath($match[1], $baseTitleId),
                'content_type' => 'dlc',
            ];
        }

        // Legacy layout: games/{baseTitleId}/{package}.nsp. Infer the package
        // kind from the NSP filename while retaining the directory Title ID as
        // the base fallback (for names such as base.nsp).
        if (!str_contains($relativePath, '/')) {
            $selfTitleId = $this->lastTitleIdInPath($relativePath, $baseTitleId);
            $contentType = 'base';
            if ($selfTitleId !== $baseTitleId) {
                $contentType = str_ends_with($selfTitleId, '800') ? 'update' : 'dlc';
            }

            return ['titleid' => $selfTitleId, 'content_type' => $contentType];
        }

        throw new InvalidArgumentException("Unsupported NSP storage path: {$key}");
    }

    public function manifestKey(string $nspKey): string
    {
        $key = $this->normalizeKey($nspKey);
        if (!str_ends_with(strtolower($key), '.nsp')) {
            throw new InvalidArgumentException("Object is not an NSP: {$key}");
        }

        return substr($key, 0, -4) . '.manifest.json';
    }

    /**
     * @param list<array{basename:string,size:int,sha256:string,type:string,url?:string}> $ncas
     * @return array{schema:string,titleid:string,content_type:string,ncas:list<array<string,mixed>>}
     */
    public function build(string $nspKey, array $ncas, bool $allowMissingSha256 = false): array
    {
        if ($this->schema === '' || $this->cdnBaseUrl === '') {
            throw new InvalidArgumentException('Manifest schema and CDN base URL must be configured.');
        }

        $package = $this->resolvePackage($nspKey);
        $directory = trim(str_replace('\\', '/', dirname($this->normalizeKey($nspKey))), '/.');

        usort($ncas, function (array $left, array $right): int {
            $priority = $this->priorityForType($right['type']) <=> $this->priorityForType($left['type']);
            if ($priority !== 0) {
                return $priority;
            }

            $type = strcmp($left['type'], $right['type']);
            return $type !== 0 ? $type : strcmp($left['basename'], $right['basename']);
        });

        if ($ncas === []) {
            throw new InvalidArgumentException('Cannot build a manifest without NCAs.');
        }

        $counters = [];
        $entries = [];

        foreach ($ncas as $nca) {
            $type = $this->normalizeNcaType((string) ($nca['type'] ?? ''));
            $basename = basename((string) ($nca['basename'] ?? ''));
            $size = (int) ($nca['size'] ?? 0);
            $sha256 = strtolower(trim((string) ($nca['sha256'] ?? '')));

            if ($basename === '' || $basename !== (string) ($nca['basename'] ?? '')) {
                throw new InvalidArgumentException('Invalid NCA basename in manifest input.');
            }
            if ($size <= 0 || (!$allowMissingSha256 && preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1)) {
                throw new InvalidArgumentException("Invalid size or SHA-256 for NCA {$basename}.");
            }
            if ($allowMissingSha256 && $sha256 !== '' && preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1) {
                throw new InvalidArgumentException("Invalid SHA-256 for NCA {$basename}.");
            }

            $index = $counters[$type] ?? 0;
            $counters[$type] = $index + 1;
            $remoteKey = ($directory !== '' ? $directory . '/' : '') . $basename;

            $url = trim((string) ($nca['url'] ?? ''));
            if ($url === '') {
                $url = $this->cdnBaseUrl . '/' . $this->encodeKey($remoteKey);
            } elseif (filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException("Invalid URL for NCA {$basename}.");
            }

            $entries[] = [
                'file' => "{$type}_{$index}.nca",
                'size' => $size,
                'url' => $url,
                'type' => $type,
                'sha256' => $sha256,
                'priority' => $this->priorityForType($type),
            ];
        }

        return [
            'schema' => $this->schema,
            'titleid' => $package['titleid'],
            'content_type' => $package['content_type'],
            'ncas' => $entries,
        ];
    }

    public function normalizeNcaType(string $type): string
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]+/i', '_', trim($type)) ?? '');
        $normalized = trim($normalized, '_');

        return match ($normalized) {
            'program' => 'program',
            'meta' => 'meta',
            'control' => 'control',
            'manual' => 'manual',
            'data' => 'data',
            'publicdata', 'public_data' => 'public_data',
            'legalinformation', 'legal_information' => 'legal_information',
            'deltafragment', 'delta_fragment' => 'delta_fragment',
            default => 'unknown',
        };
    }

    public function priorityForType(string $type): int
    {
        return match ($this->normalizeNcaType($type)) {
            'program', 'data' => 2,
            'control', 'meta' => 1,
            default => 0,
        };
    }

    private function normalizeKey(string $key): string
    {
        $normalized = preg_replace('#/+#', '/', str_replace('\\', '/', trim($key))) ?? '';
        return ltrim($normalized, '/');
    }

    private function encodeKey(string $key): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    private function lastTitleIdInPath(string $path, string $fallback): string
    {
        preg_match_all('/[0-9a-f]{16}/i', $path, $matches);
        $titleIds = $matches[0] ?? [];

        return $titleIds !== [] ? strtoupper((string) end($titleIds)) : strtoupper($fallback);
    }
}
