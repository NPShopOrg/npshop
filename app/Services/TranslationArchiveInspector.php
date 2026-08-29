<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\Process;
use ZipArchive;

class TranslationArchiveInspector
{
    private const MAX_ZIP_FILES = 5000;
    private const MAX_ARCHIVE_BYTES = 2_147_483_648; // 2 GB

    public function inspect(string $archivePath, ?string $expectedTitleId = null, bool $buildNormalizedArchives = true): array
    {
        $expectedTitleId = nps_normalize_titleid($expectedTitleId);

        if (!is_file($archivePath)) {
            return ['ok' => false, 'error' => 'invalid_archive'];
        }

        $archiveSize = (int) (@filesize($archivePath) ?: 0);
        if ($archiveSize > self::MAX_ARCHIVE_BYTES) {
            return [
                'ok' => false,
                'error' => 'archive_too_large',
            ];
        }

        $archiveType = $this->detectArchiveType($archivePath);

        if ($archiveType === null) {
            return ['ok' => false, 'error' => 'invalid_archive'];
        }

        if (!in_array($archiveType, $this->supportedArchiveTypes(), true)) {
            return [
                'ok' => false,
                'error' => 'unsupported_archive',
                'archive_type' => $archiveType,
            ];
        }

        if ($archiveType === 'zip') {
            return $this->inspectZipArchive($archivePath, $expectedTitleId, $buildNormalizedArchives);
        }

        return $this->inspectExtractableArchive($archivePath, $archiveType, $expectedTitleId, $buildNormalizedArchives);
    }

    private function inspectZipArchive(string $archivePath, ?string $expectedTitleId, bool $buildNormalizedArchives): array
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            return ['ok' => false, 'error' => 'invalid_zip'];
        }

        try {
            if ($zip->numFiles <= 0) {
                return ['ok' => false, 'error' => 'empty_zip'];
            }

            if ($zip->numFiles > self::MAX_ZIP_FILES) {
                return ['ok' => false, 'error' => 'too_many_files'];
            }

            $inspection = $this->inspectZipEntries($zip, $expectedTitleId);
            if (!($inspection['ok'] ?? false)) {
                return $inspection + ['archive_type' => 'zip'];
            }

            $workspace = null;
            if ($buildNormalizedArchives) {
                $workspace = storage_path('app/tmp/translation-inspector-' . (string) Str::uuid());
                File::ensureDirectoryExists($workspace);
            }

            try {
                $packages = collect($inspection['packages'] ?? [])
                    ->values()
                    ->map(function (array $package, int $index) use ($zip, $workspace, $buildNormalizedArchives) {
                        $normalizedArchivePath = null;

                        if ($buildNormalizedArchives && $workspace !== null) {
                            $normalizedArchivePath = $workspace . '/normalized-' . strtolower((string) $package['title_id']) . '-' . $index . '.zip';
                            $this->createNormalizedArchiveFromZip(
                                $zip,
                                (string) $package['source_root_relative'],
                                (string) $package['title_id'],
                                $normalizedArchivePath
                            );
                        }

                        return $package + array_filter([
                                'archive_type' => 'zip',
                                'normalized_archive_path' => $normalizedArchivePath,
                            ], static fn ($value) => $value !== null);
                    })
                    ->all();

                $primaryPackage = $packages[0] ?? null;

                return $inspection + [
                        'archive_type' => 'zip',
                        'packages' => $packages,
                        'normalized_archive_path' => $primaryPackage['normalized_archive_path'] ?? null,
                        'title_id' => $primaryPackage['title_id'] ?? ($inspection['title_id'] ?? null),
                        'roots' => $inspection['roots'] ?? ($primaryPackage ? ['atmosphere/contents/' . $primaryPackage['title_id']] : []),
                        'sample_files' => $primaryPackage['sample_files'] ?? ($inspection['sample_files'] ?? []),
                        'source_root_relative' => $primaryPackage['source_root_relative'] ?? ($inspection['source_root_relative'] ?? null),
                        'source_root_type' => $primaryPackage['source_root_type'] ?? ($inspection['source_root_type'] ?? null),
                        'cleanup_path' => $workspace,
                    ];
            } catch (\Throwable $e) {
                if ($workspace) {
                    File::deleteDirectory($workspace);
                }

                return [
                    'ok' => false,
                    'error' => 'archive_processing_failed',
                    'archive_type' => 'zip',
                    'message' => $e->getMessage(),
                ];
            }
        } finally {
            $zip->close();
        }
    }

    private function inspectExtractableArchive(string $archivePath, string $archiveType, ?string $expectedTitleId, bool $buildNormalizedArchives): array
    {
        $workspace = storage_path('app/tmp/translation-inspector-' . (string) Str::uuid());
        $extractPath = $workspace . '/source';
        File::ensureDirectoryExists($extractPath);

        try {
            $extraction = $this->extractArchive($archivePath, $archiveType, $extractPath);
            if (!($extraction['ok'] ?? false)) {
                return $extraction + ['archive_type' => $archiveType];
            }

            $inspection = $this->inspectExtractedDirectory($extractPath, $expectedTitleId);
            if (!($inspection['ok'] ?? false)) {
                return $inspection + ['archive_type' => $archiveType];
            }

            $packages = collect($inspection['packages'] ?? [])
                ->values()
                ->map(function (array $package, int $index) use ($archiveType, $buildNormalizedArchives, $workspace) {
                    $normalizedArchivePath = null;

                    if ($buildNormalizedArchives) {
                        $normalizedArchivePath = $workspace . '/normalized-' . strtolower((string) $package['title_id']) . '-' . $index . '.zip';
                        $this->createNormalizedArchive(
                            (string) $package['source_root_path'],
                            (string) $package['title_id'],
                            $normalizedArchivePath
                        );
                    }

                    return $package + array_filter([
                            'archive_type' => $archiveType,
                            'normalized_archive_path' => $normalizedArchivePath,
                        ], static fn ($value) => $value !== null);
                })
                ->all();

            $primaryPackage = $packages[0] ?? null;

            return $inspection + [
                    'archive_type' => $archiveType,
                    'packages' => $packages,
                    'normalized_archive_path' => $primaryPackage['normalized_archive_path'] ?? null,
                    'title_id' => $primaryPackage['title_id'] ?? ($inspection['title_id'] ?? null),
                    'roots' => $inspection['roots'] ?? ($primaryPackage ? ['atmosphere/contents/' . $primaryPackage['title_id']] : []),
                    'sample_files' => $primaryPackage['sample_files'] ?? ($inspection['sample_files'] ?? []),
                    'source_root_relative' => $primaryPackage['source_root_relative'] ?? ($inspection['source_root_relative'] ?? null),
                    'source_root_path' => $primaryPackage['source_root_path'] ?? ($inspection['source_root_path'] ?? null),
                    'source_root_type' => $primaryPackage['source_root_type'] ?? ($inspection['source_root_type'] ?? null),
                    'cleanup_path' => $workspace,
                ];
        } catch (\Throwable $e) {
            File::deleteDirectory($workspace);

            return [
                'ok' => false,
                'error' => 'archive_processing_failed',
                'archive_type' => $archiveType,
                'message' => $e->getMessage(),
            ];
        }
    }

    private function inspectZipEntries(ZipArchive $zip, ?string $expectedTitleId): array
    {
        $files = [];
        $candidates = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = isset($stat['name']) ? (string) $stat['name'] : '';

            $relativePath = str_replace('\\', '/', ltrim($name, '/'));
            if ($relativePath === '' || str_ends_with($relativePath, '/')) {
                continue;
            }

            $files[] = $relativePath;
            $segments = array_values(array_filter(explode('/', $relativePath), 'strlen'));
            $count = count($segments);

            for ($index = 0; $index < $count; $index++) {
                $titleId = nps_normalize_titleid($segments[$index] ?? null);
                if ($titleId === null) {
                    continue;
                }

                $prefix = array_slice($segments, 0, $index);
                $rootType = $this->detectRootType($prefix);
                if ($rootType === null) {
                    continue;
                }

                $sourceRootRelative = implode('/', array_slice($segments, 0, $index + 1));

                $candidates[$titleId][$sourceRootRelative] = [
                    'title_id' => $titleId,
                    'source_root_relative' => $sourceRootRelative,
                    'source_root_path' => null,
                    'root_type' => $rootType,
                ];
            }
        }

        return $this->finalizeInspectionFromCandidates($files, $candidates, $expectedTitleId);
    }

    private function inspectExtractedDirectory(string $extractPath, ?string $expectedTitleId): array
    {
        $files = [];
        $candidates = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($extractPath, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $entry */
        foreach ($iterator as $entry) {
            if (!$entry->isFile()) {
                continue;
            }

            $absolutePath = $entry->getPathname();
            $relativePath = str_replace('\\', '/', ltrim(substr($absolutePath, strlen($extractPath)), DIRECTORY_SEPARATOR));
            if ($relativePath === '') {
                continue;
            }

            $files[] = $relativePath;
            $segments = array_values(array_filter(explode('/', $relativePath), 'strlen'));
            $count = count($segments);

            for ($index = 0; $index < $count; $index++) {
                $titleId = nps_normalize_titleid($segments[$index] ?? null);
                if ($titleId === null) {
                    continue;
                }

                $prefix = array_slice($segments, 0, $index);
                $rootType = $this->detectRootType($prefix);
                if ($rootType === null) {
                    continue;
                }

                $sourceRootRelative = implode('/', array_slice($segments, 0, $index + 1));
                $candidates[$titleId][$sourceRootRelative] = [
                    'title_id' => $titleId,
                    'source_root_relative' => $sourceRootRelative,
                    'source_root_path' => $extractPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sourceRootRelative),
                    'root_type' => $rootType,
                ];
            }
        }

        return $this->finalizeInspectionFromCandidates($files, $candidates, $expectedTitleId);
    }

    private function finalizeInspectionFromCandidates(array $files, array $candidates, ?string $expectedTitleId): array
    {
        $entryCount = count($files);
        if ($entryCount === 0) {
            return ['ok' => false, 'error' => 'empty_zip'];
        }

        if ($candidates === []) {
            return ['ok' => false, 'error' => 'missing_atmosphere_contents'];
        }

        $titleIds = array_values(array_keys($candidates));
        sort($titleIds);
        sort($files);

        if ($expectedTitleId !== null) {
            if (!isset($candidates[$expectedTitleId])) {
                return [
                    'ok' => false,
                    'error' => 'title_id_mismatch',
                    'expected_title_id' => $expectedTitleId,
                    'detected_title_id' => $titleIds[0] ?? null,
                    'title_ids' => $titleIds,
                ];
            }

            $candidates = [
                $expectedTitleId => $candidates[$expectedTitleId],
            ];
            $titleIds = [$expectedTitleId];
        }

        $packages = collect($titleIds)
            ->map(function (string $titleId) use ($candidates, $files, $entryCount) {
                $selectedCandidate = collect($candidates[$titleId])
                    ->sortBy([
                        fn (array $candidate) => match ($candidate['root_type']) {
                            'atmosphere_contents' => 0,
                            'contents' => 1,
                            'titleid_only' => 2,
                            default => 3,
                        },
                        fn (array $candidate) => strlen((string) $candidate['source_root_relative']),
                    ])
                    ->first();

                return [
                    'title_id' => $titleId,
                    'entry_count' => $entryCount,
                    'roots' => ['atmosphere/contents/' . $titleId],
                    'sample_files' => $this->sampleFilesForRoot($files, (string) $selectedCandidate['source_root_relative']),
                    'source_root_relative' => $selectedCandidate['source_root_relative'],
                    'source_root_path' => $selectedCandidate['source_root_path'],
                    'source_root_type' => $selectedCandidate['root_type'],
                    'slug' => Str::slug($titleId),
                ];
            })
            ->values()
            ->all();

        $primaryPackage = $packages[0];
        $autoImport = count($packages) > 1;

        return [
            'ok' => true,
            'title_id' => $primaryPackage['title_id'],
            'title_ids' => $titleIds,
            'entry_count' => $entryCount,
            'roots' => collect($packages)->flatMap(fn (array $package) => $package['roots'])->unique()->values()->all(),
            'sample_files' => $primaryPackage['sample_files'],
            'source_root_relative' => $primaryPackage['source_root_relative'],
            'source_root_path' => $primaryPackage['source_root_path'],
            'source_root_type' => $primaryPackage['source_root_type'],
            'slug' => $primaryPackage['slug'],
            'packages' => $packages,
            'auto_import' => $autoImport,
        ];
    }

    private function detectArchiveType(string $archivePath): ?string
    {
        $extensionType = match (strtolower(pathinfo($archivePath, PATHINFO_EXTENSION))) {
            'rar' => 'rar',
            '7z' => '7z',
            'tar' => 'tar',
            'tgz', 'gz' => 'tar.gz',
            'tbz2', 'bz2' => 'tar.bz2',
            'txz', 'xz' => 'tar.xz',
            'zip' => 'zip',
            default => null,
        };

        if ($extensionType !== null && $extensionType !== 'zip') {
            return $extensionType;
        }

        $zip = new ZipArchive();
        if ($zip->open($archivePath) === true) {
            $zip->close();
            return 'zip';
        }

        foreach ([
                     ['file', '--brief', '--mime-type', $archivePath],
                     ['file', '--brief', $archivePath],
                 ] as $command) {
            $process = new Process($command);
            $process->setTimeout(10);
            $process->run();

            if (!$process->isSuccessful()) {
                continue;
            }

            $output = strtolower(trim($process->getOutput()));
            if ($output === '') {
                continue;
            }

            if (str_contains($output, 'rar')) {
                return 'rar';
            }

            if (str_contains($output, 'zip')) {
                return 'zip';
            }

            if (str_contains($output, '7-zip')) {
                return '7z';
            }

            if (str_contains($output, 'tar archive')) {
                return 'tar';
            }

            if (str_contains($output, 'gzip compressed')) {
                return 'tar.gz';
            }

            if (str_contains($output, 'bzip2 compressed')) {
                return 'tar.bz2';
            }

            if (str_contains($output, 'xz compressed')) {
                return 'tar.xz';
            }
        }

        return $extensionType;
    }

    private function extractArchive(string $archivePath, string $archiveType, string $extractPath): array
    {
        return match ($archiveType) {
            'zip' => $this->extractZip($archivePath, $extractPath),
            'rar' => $this->extractRar($archivePath, $extractPath),
            '7z' => $this->extract7z($archivePath, $extractPath),
            'tar', 'tar.gz', 'tar.bz2', 'tar.xz' => $this->extractTarArchive($archivePath, $extractPath),
            default => ['ok' => false, 'error' => 'unsupported_archive'],
        };
    }

    private function extractZip(string $archivePath, string $extractPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            return ['ok' => false, 'error' => 'invalid_zip'];
        }

        if ($zip->numFiles === 0) {
            $zip->close();
            return ['ok' => false, 'error' => 'empty_zip'];
        }

        if ($zip->numFiles > self::MAX_ZIP_FILES) {
            $zip->close();
            return ['ok' => false, 'error' => 'too_many_files'];
        }

        if (!$zip->extractTo($extractPath)) {
            $zip->close();
            return ['ok' => false, 'error' => 'archive_extract_failed'];
        }

        $zip->close();

        return ['ok' => true];
    }

    private function extractRar(string $archivePath, string $extractPath): array
    {
        $binary = $this->resolveCommandBinary(['unrar', 'rar']);
        if ($binary === null) {
            return ['ok' => false, 'error' => 'missing_extractor', 'archive_type' => 'rar'];
        }

        $process = new Process([$binary, 'x', '-o+', $archivePath, $extractPath . DIRECTORY_SEPARATOR]);
        $process->setTimeout(180);
        $process->run();

        if (!$process->isSuccessful()) {
            return [
                'ok' => false,
                'error' => 'archive_extract_failed',
                'message' => trim($process->getErrorOutput()) ?: trim($process->getOutput()),
            ];
        }

        return ['ok' => true];
    }

    private function extract7z(string $archivePath, string $extractPath): array
    {
        $binary = $this->resolveCommandBinary(['7z', '7zz', '7za']);
        if ($binary === null) {
            return ['ok' => false, 'error' => 'missing_extractor', 'archive_type' => '7z'];
        }

        $process = new Process([$binary, 'x', '-y', '-o' . $extractPath, $archivePath]);
        $process->setTimeout(180);
        $process->run();

        if (!$process->isSuccessful()) {
            return [
                'ok' => false,
                'error' => 'archive_extract_failed',
                'message' => trim($process->getErrorOutput()) ?: trim($process->getOutput()),
            ];
        }

        return ['ok' => true];
    }

    private function extractTarArchive(string $archivePath, string $extractPath): array
    {
        $process = new Process(['tar', '-xf', $archivePath, '-C', $extractPath]);
        $process->setTimeout(180);
        $process->run();

        if (!$process->isSuccessful()) {
            return [
                'ok' => false,
                'error' => 'archive_extract_failed',
                'message' => trim($process->getErrorOutput()) ?: trim($process->getOutput()),
            ];
        }

        return ['ok' => true];
    }

    private function detectRootType(array $prefixSegments): ?string
    {
        $prefixSegments = array_values(array_map(
            static fn (string $segment) => strtolower($segment),
            $prefixSegments
        ));

        $count = count($prefixSegments);

        if (
            $count >= 2 &&
            $prefixSegments[$count - 2] === 'atmosphere' &&
            $prefixSegments[$count - 1] === 'contents'
        ) {
            return 'atmosphere_contents';
        }

        if ($count >= 1 && $prefixSegments[$count - 1] === 'contents') {
            return 'contents';
        }

        if ($count === 0) {
            return 'titleid_only';
        }

        return null;
    }

    private function sampleFilesForRoot(array $files, string $root): array
    {
        $prefix = trim($root, '/');

        return array_values(array_slice(array_filter($files, function (string $file) use ($prefix) {
            return $file === $prefix || str_starts_with($file, $prefix . '/');
        }), 0, 8));
    }

    private function createNormalizedArchive(string $sourceRootPath, string $titleId, string $targetArchivePath): void
    {
        $zip = new ZipArchive();
        $opened = $zip->open($targetArchivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($opened !== true) {
            throw new \RuntimeException('Falha ao criar ZIP normalizado.');
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($sourceRootPath, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            /** @var SplFileInfo $entry */
            foreach ($iterator as $entry) {
                if (!$entry->isFile()) {
                    continue;
                }

                $absolutePath = $entry->getPathname();
                $relativePath = str_replace('\\', '/', ltrim(substr($absolutePath, strlen($sourceRootPath)), DIRECTORY_SEPARATOR));
                if ($relativePath === '') {
                    continue;
                }

                $targetPath = 'atmosphere/contents/' . $titleId . '/' . $relativePath;
                if (!$zip->addFile($absolutePath, $targetPath)) {
                    throw new \RuntimeException('Falha ao adicionar arquivo ao ZIP normalizado: ' . $relativePath);
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function createNormalizedArchiveFromZip(
        ZipArchive $sourceZip,
        string $sourceRootRelative,
        string $titleId,
        string $targetArchivePath
    ): void {
        File::ensureDirectoryExists(dirname($targetArchivePath));

        $destinationZip = new ZipArchive();
        $opened = $destinationZip->open($targetArchivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($opened !== true) {
            throw new \RuntimeException('Falha ao criar ZIP normalizado.');
        }

        $rootPrefix = trim(str_replace('\\', '/', $sourceRootRelative), '/');
        $rootPrefixWithSlash = $rootPrefix === '' ? '' : $rootPrefix . '/';
        $tmpFiles = [];

        try {
            for ($i = 0; $i < $sourceZip->numFiles; $i++) {
                $stat = $sourceZip->statIndex($i);
                $entryName = isset($stat['name']) ? str_replace('\\', '/', ltrim((string) $stat['name'], '/')) : '';

                if ($entryName === '' || str_ends_with($entryName, '/')) {
                    continue;
                }

                if ($rootPrefix !== '' && !str_starts_with($entryName, $rootPrefixWithSlash) && $entryName !== $rootPrefix) {
                    continue;
                }

                $relativeInsideRoot = $rootPrefix === ''
                    ? $entryName
                    : ltrim(substr($entryName, strlen($rootPrefixWithSlash)), '/');

                if ($relativeInsideRoot === '') {
                    continue;
                }

                $targetPath = 'atmosphere/contents/' . $titleId . '/' . $relativeInsideRoot;
                $stream = $sourceZip->getStream($entryName);

                if ($stream === false) {
                    throw new \RuntimeException('Falha ao abrir stream do ZIP de origem: ' . $entryName);
                }

                $tmpFile = tempnam(sys_get_temp_dir(), 'nps_tr_');
                if ($tmpFile === false) {
                    fclose($stream);
                    throw new \RuntimeException('Falha ao criar arquivo temporário.');
                }

                $tmpHandle = fopen($tmpFile, 'wb');
                if ($tmpHandle === false) {
                    fclose($stream);
                    @unlink($tmpFile);
                    throw new \RuntimeException('Falha ao abrir arquivo temporário para escrita.');
                }

                try {
                    stream_copy_to_stream($stream, $tmpHandle);
                } finally {
                    fclose($tmpHandle);
                    fclose($stream);
                }

                if (!$destinationZip->addFile($tmpFile, $targetPath)) {
                    @unlink($tmpFile);
                    throw new \RuntimeException('Falha ao adicionar arquivo ao ZIP normalizado: ' . $targetPath);
                }

                // ZipArchive only reads source files on close; keep temp files until then.
                $tmpFiles[] = $tmpFile;
            }
        } finally {
            $destinationZip->close();
            foreach ($tmpFiles as $tmpFile) {
                @unlink($tmpFile);
            }
        }
    }

    private function supportedArchiveTypes(): array
    {
        return ['zip', 'rar', '7z', 'tar', 'tar.gz', 'tar.bz2', 'tar.xz'];
    }

    private function resolveCommandBinary(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            $process = new Process(['which', $candidate]);
            $process->setTimeout(5);
            $process->run();

            if ($process->isSuccessful()) {
                $binary = trim($process->getOutput());
                if ($binary !== '') {
                    return $binary;
                }
            }
        }

        return null;
    }
}
