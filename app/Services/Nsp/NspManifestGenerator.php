<?php

namespace App\Services\Nsp;

use App\Services\Storage\B2StorageProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

class NspManifestGenerator
{
    public function __construct(
        private readonly NspManifestBuilder $builder,
        private readonly B2StorageProvider $b2Provider
    ) {
    }

    /**
     * @param array<string,int> $knownRemoteObjects
     * @return array{manifest_key:string,nca_count:int,uploaded_ncas:int,reused_ncas:int}
     */
    public function generate(
        string $nspKey,
        int $expectedSize = 0,
        array $knownRemoteObjects = [],
        bool $force = false,
        bool $keepTemporaryFiles = false,
        ?callable $progress = null
    ): array {
        $this->builder->resolvePackage($nspKey);
        $temporaryRoot = rtrim((string) config('nsp-manifests.temporary_directory'), '/');
        $this->ensureDirectory($temporaryRoot);
        $this->assertDependencies();
        $this->assertFreeSpace($temporaryRoot, $expectedSize);

        $workspace = $temporaryRoot . '/' . bin2hex(random_bytes(12));
        $sourcePath = $workspace . '/source.nsp';
        $extractDirectory = $workspace . '/ncas';
        $uploadedNcas = 0;
        $reusedNcas = 0;

        $this->ensureDirectory($extractDirectory);

        try {
            $this->notify($progress, 'download', $nspKey);
            $this->downloadObject($nspKey, $sourcePath, $expectedSize);

            $this->notify($progress, 'extract', $nspKey);
            $headerKeysPath = $this->prepareHactoolKeyFiles($workspace);
            $this->extractNcas($sourcePath, $extractDirectory, $workspace . '/empty.keys');
            $ncas = $this->inspectNcas($extractDirectory, $headerKeysPath);

            $directory = trim(str_replace('\\', '/', dirname($nspKey)), '/.');
            foreach ($ncas as $nca) {
                $remoteKey = ($directory !== '' ? $directory . '/' : '') . $nca['basename'];
                $knownSize = (int) ($knownRemoteObjects[$remoteKey] ?? 0);

                if ($knownSize === $nca['size']) {
                    $reusedNcas++;
                    continue;
                }
                if ($knownSize > 0 && !$force) {
                    throw new RuntimeException(
                        "Remote NCA has an unexpected size; use --force to replace it: {$remoteKey}"
                    );
                }

                $this->notify($progress, 'upload_nca', $remoteKey);
                if (!$this->b2Provider->uploadLocalFile($nca['path'], $remoteKey)) {
                    throw new RuntimeException("Failed to upload NCA: {$remoteKey}");
                }
                $uploadedNcas++;
            }

            $manifest = $this->builder->build($nspKey, array_map(
                static fn (array $nca): array => [
                    'basename' => $nca['basename'],
                    'size' => $nca['size'],
                    'sha256' => $nca['sha256'],
                    'type' => $nca['type'],
                ],
                $ncas
            ));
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
                'uploaded_ncas' => $uploadedNcas,
                'reused_ncas' => $reusedNcas,
            ];
        } finally {
            if (!$keepTemporaryFiles) {
                File::deleteDirectory($workspace);
            }
        }
    }

    private function assertDependencies(): void
    {
        $hactool = (string) config('nsp-manifests.hactool_binary');
        $keysPath = (string) config('nsp-manifests.keys_path');

        if ($hactool === '' || !is_file($hactool) || !is_executable($hactool)) {
            throw new RuntimeException("hactool is not executable: {$hactool}");
        }
        if ($keysPath === '' || !is_file($keysPath) || !is_readable($keysPath)) {
            throw new RuntimeException("Nintendo keys file is not readable: {$keysPath}");
        }
    }

    private function assertFreeSpace(string $temporaryRoot, int $nspSize): void
    {
        $freeBytes = disk_free_space($temporaryRoot);
        if ($freeBytes === false) {
            return;
        }

        $reserve = max(0, (int) config('nsp-manifests.free_space_reserve_bytes', 0));
        $required = max(0, $nspSize) * 2 + $reserve;
        if ($freeBytes < $required) {
            throw new RuntimeException(
                'Insufficient temporary disk space: required ' . $required . ', available ' . (int) $freeBytes . ' bytes.'
            );
        }
    }

    private function downloadObject(string $remoteKey, string $localPath, int $expectedSize): void
    {
        $input = Storage::disk('b2')->readStream($remoteKey);
        if (!is_resource($input)) {
            throw new RuntimeException("Unable to open B2 object: {$remoteKey}");
        }

        $output = @fopen($localPath, 'wb');
        if (!is_resource($output)) {
            fclose($input);
            throw new RuntimeException("Unable to create temporary NSP: {$localPath}");
        }

        try {
            $copied = stream_copy_to_stream($input, $output);
            if ($copied === false) {
                throw new RuntimeException("Failed while downloading B2 object: {$remoteKey}");
            }
        } finally {
            fclose($input);
            fclose($output);
        }

        clearstatcache(true, $localPath);
        $actualSize = (int) (@filesize($localPath) ?: 0);
        if ($actualSize <= 0 || ($expectedSize > 0 && $actualSize !== $expectedSize)) {
            throw new RuntimeException(
                "Downloaded NSP size mismatch for {$remoteKey}: expected {$expectedSize}, got {$actualSize}."
            );
        }
    }

    private function prepareHactoolKeyFiles(string $workspace): string
    {
        $emptyKeysPath = $workspace . '/empty.keys';
        if (file_put_contents($emptyKeysPath, '') === false) {
            throw new RuntimeException('Unable to prepare the empty hactool key file.');
        }

        $keysContents = file_get_contents((string) config('nsp-manifests.keys_path'));
        if ($keysContents === false || preg_match('/^\s*header_key\s*=\s*([0-9a-f]{64})\s*$/im', $keysContents, $match) !== 1) {
            throw new RuntimeException('A valid 64-hex header_key was not found in the Nintendo keys file.');
        }

        $headerKeysPath = $workspace . '/header.keys';
        if (file_put_contents($headerKeysPath, 'header_key = ' . strtolower($match[1]) . "\n") === false) {
            throw new RuntimeException('Unable to prepare the hactool header key file.');
        }
        @chmod($headerKeysPath, 0600);

        return $headerKeysPath;
    }

    private function extractNcas(string $sourcePath, string $outputDirectory, string $emptyKeysPath): void
    {
        $process = new Process([
            (string) config('nsp-manifests.hactool_binary'),
            '-k',
            $emptyKeysPath,
            '-t',
            'pfs0',
            "--outdir={$outputDirectory}",
            $sourcePath,
        ]);
        $process->setTimeout(null);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException('hactool failed to extract NSP: ' . $this->processError($process));
        }
    }

    /**
     * @return list<array{path:string,basename:string,size:int,sha256:string,type:string}>
     */
    private function inspectNcas(string $directory, string $headerKeysPath): array
    {
        $paths = glob($directory . '/*.{nca,NCA}', GLOB_BRACE) ?: [];
        sort($paths, SORT_STRING);
        if ($paths === []) {
            throw new RuntimeException('The NSP did not contain any NCA files.');
        }

        $ncas = [];
        foreach ($paths as $path) {
            if (!is_file($path) || is_link($path)) {
                continue;
            }

            $process = new Process([
                (string) config('nsp-manifests.hactool_binary'),
                '-k',
                $headerKeysPath,
                '-t',
                'nca',
                $path,
            ]);
            $process->setTimeout(null);
            $process->run();
            $output = $process->getOutput() . "\n" . $process->getErrorOutput();

            if (preg_match('/^Content Type:\s*([^\r\n]+)$/mi', $output, $match) !== 1) {
                throw new RuntimeException(
                    'Unable to determine NCA content type for ' . basename($path) . ': ' . $this->processError($process)
                );
            }

            $size = (int) (@filesize($path) ?: 0);
            $sha256 = hash_file('sha256', $path);
            if ($size <= 0 || $sha256 === false) {
                throw new RuntimeException('Unable to hash extracted NCA: ' . basename($path));
            }

            $ncas[] = [
                'path' => $path,
                'basename' => basename($path),
                'size' => $size,
                'sha256' => strtolower($sha256),
                'type' => $this->builder->normalizeNcaType($match[1]),
            ];
        }

        if ($ncas === []) {
            throw new RuntimeException('No regular NCA files were extracted from the NSP.');
        }

        return $ncas;
    }

    private function processError(Process $process): string
    {
        $message = trim($process->getErrorOutput() . "\n" . $process->getOutput());
        if ($message === '') {
            $message = 'exit code ' . ($process->getExitCode() ?? -1);
        }

        return mb_substr($message, 0, 1000);
    }

    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0750, true) && !is_dir($path)) {
            throw new RuntimeException("Unable to create directory: {$path}");
        }
    }

    private function notify(?callable $progress, string $phase, string $target): void
    {
        if ($progress !== null) {
            $progress($phase, $target);
        }
    }
}
