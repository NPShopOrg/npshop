<?php

namespace App\Console\Commands;

use App\Services\Nsp\NspManifestBuilder;
use App\Services\Nsp\NspManifestGenerator;
use App\Services\Nsp\NspProxyManifestGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateNspManifestsCommand extends Command
{
    protected $signature = 'nsp:generate-manifests
        {--prefix=games : B2 prefix scanned recursively}
        {--titleid= : Restrict the scan to one 16-hex base Title ID}
        {--nsp= : Process one exact B2 NSP object key}
        {--only= : Restrict to base, update, or dlc}
        {--limit=0 : Maximum NSPs attempted (0 means all)}
        {--force : Regenerate existing manifests and replace conflicting NCA objects}
        {--materialize : Extract and upload physical NCAs with full SHA-256 instead of signed range-proxy URLs}
        {--dry-run : List work without downloading or uploading}
        {--keep-temp : Keep the per-NSP temporary directory after processing}
        {--stop-on-error : Stop after the first package failure}';

    protected $description = 'Publish nps-v1 manifests from B2 NSP headers, using signed NCA range-proxy URLs by default.';

    public function handle(
        NspManifestBuilder $builder,
        NspManifestGenerator $generator,
        NspProxyManifestGenerator $proxyGenerator
    ): int
    {
        ini_set('memory_limit', '512M');

        $titleId = strtoupper(trim((string) $this->option('titleid')));
        $exactNsp = ltrim(trim((string) $this->option('nsp')), '/');
        $only = strtolower(trim((string) $this->option('only')));
        $limit = max(0, (int) $this->option('limit'));
        $force = (bool) $this->option('force');
        $materialize = (bool) $this->option('materialize');
        $dryRun = (bool) $this->option('dry-run');
        $keepTemp = (bool) $this->option('keep-temp');
        $stopOnError = (bool) $this->option('stop-on-error');

        if ($titleId !== '' && preg_match('/^[0-9A-F]{16}$/', $titleId) !== 1) {
            $this->error('--titleid must contain exactly 16 hexadecimal characters.');
            return self::INVALID;
        }
        if ($only !== '' && !in_array($only, ['base', 'update', 'dlc'], true)) {
            $this->error('--only must be one of: base, update, dlc.');
            return self::INVALID;
        }
        if ($exactNsp !== '' && !str_ends_with(strtolower($exactNsp), '.nsp')) {
            $this->error('--nsp must point to an .nsp object.');
            return self::INVALID;
        }

        try {
            [$candidates, $knownObjects] = $this->discoverObjects($builder, $titleId, $exactNsp, $only);
        } catch (Throwable $e) {
            $this->error('Unable to discover B2 NSPs: ' . $e->getMessage());
            return self::FAILURE;
        }

        $stats = [
            'discovered' => count($candidates),
            'attempted' => 0,
            'generated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'ncas_uploaded' => 0,
            'ncas_reused' => 0,
        ];

        foreach ($candidates as $nspKey => $size) {
            if ($limit > 0 && $stats['attempted'] >= $limit) {
                break;
            }

            $manifestKey = $builder->manifestKey($nspKey);
            if (!$force && array_key_exists($manifestKey, $knownObjects)) {
                $stats['skipped']++;
                continue;
            }

            $stats['attempted']++;
            if ($dryRun) {
                $this->line("[dry-run] {$nspKey} -> {$manifestKey}");
                continue;
            }

            $this->info("Processing {$nspKey}");
            try {
                $progress = function (string $phase, string $target): void {
                        $labels = [
                            'read_header' => 'reading PFS0 header',
                            'download' => 'downloading NSP',
                            'extract' => 'extracting NCAs',
                            'upload_nca' => 'uploading NCA',
                            'upload_manifest' => 'uploading manifest',
                        ];
                        $this->line('  ' . ($labels[$phase] ?? $phase) . ': ' . $target);
                    };

                $result = $materialize
                    ? $generator->generate(
                        nspKey: $nspKey,
                        expectedSize: $size,
                        knownRemoteObjects: $knownObjects,
                        force: $force,
                        keepTemporaryFiles: $keepTemp,
                        progress: $progress
                    )
                    : $proxyGenerator->generate($nspKey, $progress);

                $stats['generated']++;
                $stats['ncas_uploaded'] += $result['uploaded_ncas'];
                $stats['ncas_reused'] += $result['reused_ncas'];
                $knownObjects[$result['manifest_key']] = 0;
                $this->info("  generated {$result['manifest_key']} ({$result['nca_count']} NCAs)");
            } catch (Throwable $e) {
                $stats['failed']++;
                $this->error("  failed: {$e->getMessage()}");
                if ($stopOnError) {
                    break;
                }
            }
        }

        $this->newLine();
        $this->info($dryRun ? 'NSP manifest dry-run finished.' : 'NSP manifest generation finished.');
        foreach ($stats as $name => $value) {
            $this->line(str_pad(ucwords(str_replace('_', ' ', $name)), 16) . ': ' . $value);
        }

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{0:array<string,int>,1:array<string,int>}
     */
    private function discoverObjects(
        NspManifestBuilder $builder,
        string $titleId,
        string $exactNsp,
        string $only
    ): array {
        $disk = Storage::disk('b2');
        if ($exactNsp !== '') {
            $package = $builder->resolvePackage($exactNsp);
            if ($only !== '' && $package['content_type'] !== $only) {
                return [[], []];
            }

            $known = [];
            try {
                $size = 0;
                $directory = trim(str_replace('\\', '/', dirname($exactNsp)), '/.');
                foreach ($disk->getDriver()->listContents($directory, false) as $attributes) {
                    if (!method_exists($attributes, 'isFile') || !$attributes->isFile() || !method_exists($attributes, 'path')) {
                        continue;
                    }

                    $path = ltrim(str_replace('\\', '/', (string) $attributes->path()), '/');
                    $objectSize = method_exists($attributes, 'fileSize')
                        ? max(0, (int) ($attributes->fileSize() ?? 0))
                        : 0;
                    $lowerPath = strtolower($path);

                    if ($path === $exactNsp) {
                        $size = $objectSize;
                    }
                    if (str_ends_with($lowerPath, '.nca') || str_ends_with($lowerPath, '.manifest.json')) {
                        $known[$path] = $objectSize;
                    }
                }
            } catch (Throwable) {
                $size = 0;
                try {
                    $size = max(0, (int) $disk->size($exactNsp));
                } catch (Throwable) {
                    // The download phase still validates that the object is non-empty.
                }
            }

            return [[$exactNsp => $size], $known];
        }

        $prefix = trim((string) $this->option('prefix'), '/');
        if ($titleId !== '') {
            $prefix = 'games/' . $titleId;
        }

        $candidates = [];
        $known = [];
        foreach ($disk->getDriver()->listContents($prefix, true) as $attributes) {
            if (!method_exists($attributes, 'isFile') || !$attributes->isFile() || !method_exists($attributes, 'path')) {
                continue;
            }

            $path = ltrim(str_replace('\\', '/', (string) $attributes->path()), '/');
            $lowerPath = strtolower($path);
            $size = method_exists($attributes, 'fileSize') ? max(0, (int) ($attributes->fileSize() ?? 0)) : 0;

            if (str_ends_with($lowerPath, '.nca') || str_ends_with($lowerPath, '.manifest.json')) {
                $known[$path] = $size;
                continue;
            }
            if (!str_ends_with($lowerPath, '.nsp')) {
                continue;
            }

            try {
                $package = $builder->resolvePackage($path);
            } catch (Throwable $e) {
                $this->warn("Skipping unsupported NSP path {$path}: {$e->getMessage()}");
                continue;
            }
            if ($only !== '' && $package['content_type'] !== $only) {
                continue;
            }

            $candidates[$path] = $size;
        }

        ksort($candidates, SORT_STRING);
        return [$candidates, $known];
    }
}
