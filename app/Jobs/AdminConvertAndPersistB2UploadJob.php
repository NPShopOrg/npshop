<?php

namespace App\Jobs;

use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\GameFileHandler;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\Dto\StorageFile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class AdminConvertAndPersistB2UploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 21600;

    public function __construct(
        public int $adminUserId,
        public string $sourceKey,
        public string $sourceFilename,
        public int $sourceSizeBytes,
        public bool $strictHeaderCheck = true
    ) {
        $this->onQueue('high');
    }

    public function handle(GameFileHandler $handler, B2StorageProvider $provider): void
    {
        $user = User::find($this->adminUserId);
        if (!$user) {
            throw new \RuntimeException('Admin user not found for conversion job.');
        }

        $tmpRoot = storage_path('app/tmp_admin_uploads/' . uniqid('conv_', true));
        $sourceLocal = $tmpRoot . '/source/' . basename($this->sourceFilename);

        try {
            @mkdir(dirname($sourceLocal), 0755, true);
            $this->downloadFromB2($this->sourceKey, $sourceLocal);

            $candidate = $this->resolvePrimaryPayload($sourceLocal, $tmpRoot);
            $uploadable = $this->prepareUploadableFile($candidate, $tmpRoot);

            $targetFilename = pathinfo($this->sourceFilename, PATHINFO_FILENAME) . '.nsp';
            $targetKey = preg_replace('/\.[^.]+$/', '.nsp', $this->sourceKey) ?: ($this->sourceKey . '.nsp');
            if ($targetKey === $this->sourceKey) {
                $targetKey .= '.nsp';
            }

            if (!$provider->uploadLocalFile($uploadable, $targetKey)) {
                throw new \RuntimeException('Failed uploading converted NSP to B2.');
            }

            $size = (int) (@filesize($uploadable) ?: 0);
            $file = new StorageFile(
                id: $targetKey,
                name: $targetFilename,
                size: $size,
                mimeType: 'application/octet-stream',
                parentId: trim(dirname($targetKey), '/.')
            );

            $persisted = $handler->processFile(
                provider: $provider,
                user: $user,
                file: $file,
                providerName: 'b2',
                folderId: $file->parentId,
                fastScan: false,
                enforceHeaderCheck: $this->strictHeaderCheck
            );

            // remove original uploaded payload after successful conversion+persist
            Storage::disk('b2')->delete($this->sourceKey);

            $this->audit('b2.multipart.convert.complete', 'completed', [
                'source_key' => $this->sourceKey,
                'target_key' => $targetKey,
                'persisted' => $persisted,
                'strict_header_check' => $this->strictHeaderCheck,
            ]);
        } catch (\Throwable $e) {
            $this->audit('b2.multipart.convert.complete', 'failed', [
                'source_key' => $this->sourceKey,
                'error' => $e->getMessage(),
            ]);
            Log::error('AdminConvertAndPersistB2UploadJob failed', [
                'source_key' => $this->sourceKey,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            $this->safeDeletePath($tmpRoot);
        }
    }

    private function downloadFromB2(string $key, string $targetPath): void
    {
        $stream = Storage::disk('b2')->readStream($key);
        if (!is_resource($stream)) {
            throw new \RuntimeException('Unable to read source object from B2.');
        }

        $out = @fopen($targetPath, 'wb');
        if (!is_resource($out)) {
            fclose($stream);
            throw new \RuntimeException('Unable to open local temp file for writing.');
        }

        try {
            stream_copy_to_stream($stream, $out);
        } finally {
            fclose($stream);
            fclose($out);
        }

        if (!is_file($targetPath) || (int) @filesize($targetPath) <= 0) {
            throw new \RuntimeException('Downloaded file is empty.');
        }
    }

    private function resolvePrimaryPayload(string $sourcePath, string $tmpRoot): string
    {
        $ext = strtolower((string) pathinfo($sourcePath, PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            return $sourcePath;
        }

        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('ZIP support is not available on server.');
        }

        $extractDir = $tmpRoot . '/zip_extract';
        @mkdir($extractDir, 0755, true);

        $zip = new \ZipArchive();
        if ($zip->open($sourcePath) !== true) {
            throw new \RuntimeException('Invalid ZIP file for conversion.');
        }

        if (!$zip->extractTo($extractDir)) {
            $zip->close();
            throw new \RuntimeException('Failed extracting ZIP content.');
        }
        $zip->close();

        $candidates = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($extractDir));
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $outExt = strtolower($f->getExtension());
            if (in_array($outExt, ['nsp', 'nsz', 'xci', 'xcz'], true)) {
                $candidates[] = $f->getPathname();
            }
        }

        if ($candidates === []) {
            throw new \RuntimeException('ZIP extracted but no valid payload found (.nsp/.nsz/.xci/.xcz).');
        }

        usort($candidates, static fn (string $a, string $b): int => ((int) @filesize($b)) <=> ((int) @filesize($a)));
        return $candidates[0];
    }

    private function prepareUploadableFile(string $sourcePath, string $tmpRoot): string
    {
        $ext = strtolower((string) pathinfo($sourcePath, PATHINFO_EXTENSION));
        if ($ext === 'nsp') {
            return $sourcePath;
        }

        if ($ext === 'xci') {
            return $this->convertXciToNsp($sourcePath, $tmpRoot);
        }

        if (!in_array($ext, ['nsz', 'xcz'], true)) {
            throw new \RuntimeException('Unsupported payload extension for conversion: ' . $ext);
        }

        $outputDir = $tmpRoot . '/decompressed';
        @mkdir($outputDir, 0755, true);

        $process = new Process(['nsz', '-D', '-o', $outputDir, $sourcePath]);
        $process->setTimeout(0);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException('Failed decompressing NSZ/XCZ: ' . trim($process->getErrorOutput() . ' ' . $process->getOutput()));
        }

        $candidates = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($outputDir));
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $outExt = strtolower($f->getExtension());
            if (in_array($outExt, ['nsp', 'xci'], true)) {
                $candidates[] = $f->getPathname();
            }
        }

        if ($candidates === []) {
            throw new \RuntimeException('NSZ/XCZ decompression produced no NSP/XCI file.');
        }

        usort($candidates, static fn (string $a, string $b): int => ((int) @filesize($b)) <=> ((int) @filesize($a)));
        $best = $candidates[0];
        $bestExt = strtolower((string) pathinfo($best, PATHINFO_EXTENSION));

        if ($bestExt === 'xci') {
            return $this->convertXciToNsp($best, $tmpRoot);
        }

        return $best;
    }

    private function convertXciToNsp(string $xciPath, string $tmpRoot): string
    {
        $workRoot = $tmpRoot . '/xci_to_nsp';
        $extractDir = $workRoot . '/extract';
        $outputDir = $workRoot . '/out';
        $targetNsp = $outputDir . '/' . pathinfo($xciPath, PATHINFO_FILENAME) . '.nsp';

        @mkdir($extractDir, 0755, true);
        @mkdir($outputDir, 0755, true);

        $extract = new Process(['nsz', '--extract', '-o', $extractDir, $xciPath]);
        $extract->setTimeout(0);
        $extract->run();
        if (!$extract->isSuccessful()) {
            throw new \RuntimeException('Failed extracting XCI: ' . trim($extract->getErrorOutput() . ' ' . $extract->getOutput()));
        }

        $create = new Process(['nsz', '--create', $targetNsp, $extractDir]);
        $create->setTimeout(0);
        $create->run();
        if (!$create->isSuccessful()) {
            throw new \RuntimeException('Failed creating NSP from XCI: ' . trim($create->getErrorOutput() . ' ' . $create->getOutput()));
        }

        if (!is_file($targetNsp) || (int) @filesize($targetNsp) <= 0) {
            throw new \RuntimeException('XCI->NSP conversion produced an invalid file.');
        }

        return $targetNsp;
    }

    private function safeDeletePath(?string $path): void
    {
        if (!$path) return;

        if (is_file($path)) {
            @unlink($path);
            return;
        }

        if (is_dir($path)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                if ($item->isDir()) {
                    @rmdir($item->getPathname());
                } else {
                    @unlink($item->getPathname());
                }
            }
            @rmdir($path);
        }
    }

    private function audit(string $action, string $summary, array $context = []): void
    {
        try {
            AdminActionLog::query()->create([
                'user_id' => $this->adminUserId,
                'action' => $action,
                'domain' => 'infra',
                'target' => (string) ($context['source_key'] ?? $this->sourceKey),
                'summary' => $summary,
                'context' => $context,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed writing conversion audit log', ['error' => $e->getMessage()]);
        }
    }
}
