<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Nintendo\Services\NstoolMetaService;
use App\Services\GameFileHandler;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\Dto\StorageFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class B2ExtractCnmtXmlCommand extends Command
{
    protected $signature = 'b2:extract-cnmt-xml
        {--path=games : Pasta raiz no B2 para varredura}
        {--user-id=15906 : Usuário para operações de provider}
        {--file= : Arquivo único .nsp (FullPath no B2)}
        {--limit=0 : Limite de arquivos NSP processados (0 = sem limite)}
        {--force=0 : 1 para sobrescrever .cnmt.xml existente}
        {--refresh-cache=0 : 1 para ignorar cache de resultado por arquivo}
        {--cache-ttl-hours=168 : TTL do cache de resultado (horas)}';

    protected $description = 'Extrai cnmt.xml de NSP via range e salva no B2 ao lado do arquivo';

    public function handle(): int
    {
        $provider = app(B2StorageProvider::class);
        $user = User::find((int) $this->option('user-id'));
        if (!$user) {
            $this->error('Usuário não encontrado.');
            return self::FAILURE;
        }

        $force = ((int) $this->option('force')) === 1;
        $refreshCache = ((int) $this->option('refresh-cache')) === 1;
        $cacheTtlHours = max(1, (int) $this->option('cache-ttl-hours'));
        $limit = max(0, (int) $this->option('limit'));

        $files = $this->resolveTargetFiles($provider);
        if ($files === []) {
            $this->warn('Nenhum arquivo NSP encontrado.');
            return self::SUCCESS;
        }

        $processed = 0;
        $saved = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($files as $fileId) {
            if ($limit > 0 && $processed >= $limit) {
                break;
            }
            $processed++;

            try {
                $targetXmlPath = $this->targetXmlPath($fileId);
                $targetMetaPath = $this->targetMetaPath($fileId);
                $cacheKey = $this->cacheKeyForFile($fileId);

                if (!$refreshCache) {
                    $cached = Cache::get($cacheKey);
                    if (is_array($cached) && ($cached['status'] ?? '') === 'ok' && !$force) {
                        $skipped++;
                        $this->line("[skip-cache] já processado com sucesso: {$fileId}");
                        continue;
                    }
                    if (is_array($cached) && ($cached['status'] ?? '') === 'missing' && !$force) {
                        $skipped++;
                        $this->line("[skip-cache] sem cnmt/xml na tentativa anterior: {$fileId}");
                        continue;
                    }
                }

                if (!$force && $provider->fileExists($user, $targetXmlPath)) {
                    // Ainda pode faltar meta.json mesmo com cnmt.xml já existente.
                    if (!$provider->fileExists($user, $targetMetaPath)) {
                        $metaPayload = $this->buildMetaPayload($provider, $user, $fileId, null, 'already_exists');
                        $metaJson = json_encode($metaPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        if (is_string($metaJson) && $metaJson !== '') {
                            $provider->uploadString($metaJson . "\n", $targetMetaPath);
                        }
                    }
                    Cache::put($cacheKey, ['status' => 'ok', 'at' => now()->toIso8601String(), 'source' => 'already_exists'], now()->addHours($cacheTtlHours));
                    $skipped++;
                    $this->line("[skip] já existe: {$targetXmlPath}");
                    continue;
                }

                $source = 'container_cnmt_xml';
                $xml = $this->extractCnmtXmlFromNsp($provider, $user, $fileId);
                if ($xml === null || $xml === '') {
                    $xml = $this->extractSyntheticCnmtXmlFromNstool($provider, $user, $fileId);
                    $source = $xml ? 'synthetic_from_nstool' : 'none';
                }
                if ($xml === null || $xml === '') {
                    Cache::put($cacheKey, ['status' => 'missing', 'at' => now()->toIso8601String(), 'source' => 'none'], now()->addHours($cacheTtlHours));
                    $skipped++;
                    $this->line("[skip] sem cnmt/xml: {$fileId}");
                    continue;
                }

                $ok = $provider->uploadString($xml, $targetXmlPath);
                if (!$ok) {
                    Cache::put($cacheKey, ['status' => 'error', 'at' => now()->toIso8601String(), 'source' => $source], now()->addHours($cacheTtlHours));
                    $errors++;
                    $this->error("[erro] falha upload: {$targetXmlPath}");
                    continue;
                }

                $metaPayload = $this->buildMetaPayload($provider, $user, $fileId, $xml, $source);
                $metaJson = json_encode($metaPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (is_string($metaJson) && $metaJson !== '') {
                    $provider->uploadString($metaJson . "\n", $targetMetaPath);
                }

                Cache::put($cacheKey, ['status' => 'ok', 'at' => now()->toIso8601String(), 'source' => $source], now()->addHours($cacheTtlHours));
                $saved++;
                $this->info("[ok] {$targetXmlPath} ({$source})");
            } catch (\Throwable $e) {
                Cache::put($this->cacheKeyForFile($fileId), ['status' => 'error', 'at' => now()->toIso8601String(), 'error' => $e->getMessage()], now()->addHours($cacheTtlHours));
                $errors++;
                $this->error("[erro] {$fileId} :: " . $e->getMessage());
            }
        }

        $this->newLine();
        $this->line("processados={$processed} salvos={$saved} skip={$skipped} erros={$errors}");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<string> */
    private function resolveTargetFiles(B2StorageProvider $provider): array
    {
        $single = trim((string) $this->option('file'));
        if ($single !== '') {
            return [ltrim($single, '/')];
        }

        $path = trim((string) $this->option('path'));
        $all = $provider->listFilesRecursive($path);

        $out = [];
        foreach ($all as $file) {
            $fullPath = ltrim(trim((string) ($file['FullPath'] ?? '')), '/');
            if ($fullPath === '') {
                continue;
            }
            if (!str_ends_with(strtolower($fullPath), '.nsp')) {
                continue;
            }
            $out[] = $fullPath;
        }

        sort($out);
        return $out;
    }

    private function targetXmlPath(string $nspPath): string
    {
        $dir = trim(dirname($nspPath), '/');
        $base = pathinfo($nspPath, PATHINFO_FILENAME);
        return ($dir === '.' || $dir === '') ? ($base . '.cnmt.xml') : ($dir . '/' . $base . '.cnmt.xml');
    }

    private function targetMetaPath(string $nspPath): string
    {
        $dir = trim(dirname($nspPath), '/');
        $base = pathinfo($nspPath, PATHINFO_FILENAME);
        return ($dir === '.' || $dir === '') ? ($base . '.meta.json') : ($dir . '/' . $base . '.meta.json');
    }

    private function cacheKeyForFile(string $fileId): string
    {
        return 'npshop:b2:cnmtxml:result:' . sha1(strtolower(trim($fileId)));
    }

    private function extractCnmtXmlFromNsp(B2StorageProvider $provider, User $user, string $fileId): ?string
    {
        $head = $provider->downloadRange($user, $fileId, 0, 1024 * 1024);
        if (substr($head, 0, 4) !== 'PFS0') {
            return null;
        }

        $hdr = $this->parsePfs0Header($head);
        if (!$hdr['complete']) {
            $need = (int) ($hdr['need_bytes'] ?? 0);
            if ($need <= 0 || $need > 8 * 1024 * 1024) {
                return null;
            }
            $head = $provider->downloadRange($user, $fileId, 0, $need);
            $hdr = $this->parsePfs0Header($head);
            if (!$hdr['complete']) {
                return null;
            }
        }

        $entries = $hdr['entries'];
        $headerSize = (int) $hdr['header_size'];
        foreach ($entries as $entry) {
            $name = strtolower((string) ($entry['name'] ?? ''));
            if (!str_ends_with($name, '.cnmt.xml')) {
                continue;
            }

            $ofs = (int) ($entry['ofs'] ?? 0);
            $size = (int) ($entry['size'] ?? 0);
            if ($size <= 0 || $size > 8 * 1024 * 1024) {
                return null;
            }

            $xml = $provider->downloadRange($user, $fileId, $headerSize + $ofs, $size);
            return $this->normalizeXml($xml);
        }

        return null;
    }

    /** @return array{complete:bool,need_bytes?:int,entries?:array<int,array{name:string,ofs:int,size:int}>,header_size?:int} */
    private function parsePfs0Header(string $buf): array
    {
        if (strlen($buf) < 0x10) {
            return ['complete' => false, 'need_bytes' => 0x1000];
        }
        if (substr($buf, 0, 4) !== 'PFS0') {
            return ['complete' => false, 'need_bytes' => 0];
        }

        $u32le = static fn(string $b): int => (int) (unpack('Vv', $b)['v'] ?? 0);
        $u64le = static function (string $b): int {
            $a = unpack('Vlo/Vhi', $b);
            $lo = (int) ($a['lo'] ?? 0);
            $hi = (int) ($a['hi'] ?? 0);
            return (int) (($hi << 32) | $lo);
        };

        $count = $u32le(substr($buf, 0x4, 4));
        $strSz = $u32le(substr($buf, 0x8, 4));
        if ($count <= 0 || $count > 100000) {
            return ['complete' => false, 'need_bytes' => 0];
        }

        $tblSz = $count * 0x18;
        $hdrSz = 0x10 + $tblSz + $strSz;
        if (strlen($buf) < $hdrSz) {
            return ['complete' => false, 'need_bytes' => $hdrSz];
        }

        $entries = [];
        $tbl = substr($buf, 0x10, $tblSz);
        $str = substr($buf, 0x10 + $tblSz, $strSz);

        for ($i = 0; $i < $count; $i++) {
            $off = $i * 0x18;
            $ofs = $u64le(substr($tbl, $off + 0x0, 8));
            $siz = $u64le(substr($tbl, $off + 0x8, 8));
            $sOf = $u32le(substr($tbl, $off + 0x10, 4));

            $nameEnd = strpos($str, "\0", $sOf);
            if ($nameEnd === false || $nameEnd < $sOf) {
                continue;
            }
            $name = substr($str, $sOf, $nameEnd - $sOf);
            $entries[] = ['name' => $name, 'ofs' => $ofs, 'size' => $siz];
        }

        return ['complete' => true, 'entries' => $entries, 'header_size' => $hdrSz];
    }

    private function normalizeXml(string $xml): string
    {
        $normalized = @iconv('UTF-8', 'UTF-8//IGNORE', $xml);
        $content = is_string($normalized) && $normalized !== '' ? $normalized : $xml;
        return trim($content);
    }

    private function extractSyntheticCnmtXmlFromNstool(B2StorageProvider $provider, User $user, string $fileId): ?string
    {
        $meta = $this->resolveTechnicalMetadata($provider, $user, $fileId);
        if (!is_array($meta)) {
            return null;
        }

        $titleId = strtoupper(trim((string) ($meta['self_titleid'] ?? '')));
        $baseTitleId = strtoupper(trim((string) ($meta['base_titleid'] ?? $titleId)));
        $version = max(0, (int) ($meta['version'] ?? 0));
        $type = strtolower(trim((string) ($meta['type'] ?? '')));
        if (!preg_match('/^[A-F0-9]{16}$/', $titleId)) {
            return null;
        }
        if (!preg_match('/^[A-F0-9]{16}$/', $baseTitleId)) {
            $baseTitleId = $titleId;
        }

        $contentMetaType = match ($type) {
            'base' => 'Application',
            'update' => 'Patch',
            'dlc' => 'AddOnContent',
            default => 'Unknown',
        };

        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<ContentMeta>
  <Type>{$contentMetaType}</Type>
  <Id>{$titleId}</Id>
  <TitleId>{$titleId}</TitleId>
  <ApplicationId>{$baseTitleId}</ApplicationId>
  <Version>{$version}</Version>
</ContentMeta>
XML;

        return $xml;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function resolveTechnicalMetadata(B2StorageProvider $provider, User $user, string $fileId): ?array
    {
        /** @var NstoolMetaService $nstool */
        $nstool = app(NstoolMetaService::class);
        $meta = $nstool->readFromProvider($provider, $user, $fileId);
        if (is_array($meta) && !empty($meta['self_titleid']) && !empty($meta['type'])) {
            return $meta;
        }

        /** @var GameFileHandler $handler */
        $handler = app(GameFileHandler::class);
        $name = basename($fileId);
        $size = 0;
        $metaFile = $provider->getFileMeta($user, $fileId);
        if ($metaFile) {
            $size = (int) ($metaFile->size ?? 0);
            $name = (string) ($metaFile->name ?? $name);
        }

        $storageFile = new StorageFile(
            id: $fileId,
            name: $name,
            size: $size,
            mimeType: 'application/octet-stream',
            parentId: dirname($fileId)
        );

        $meta = $handler->resolveMetadataPublic(
            provider: $provider,
            user: $user,
            file: $storageFile,
            fastScan: false,
            allowSyntheticFallback: true,
            enforceHeaderCheck: false
        );

        if (is_array($meta) && !empty($meta['self_titleid']) && !empty($meta['type'])) {
            return $meta;
        }

        return null;
    }

    /**
     * @return array<string,mixed>
     */
    private function buildMetaPayload(B2StorageProvider $provider, User $user, string $fileId, ?string $xml, string $source): array
    {
        $titleId = null;
        $baseTitleId = null;
        $version = 0;
        $contentMetaType = 'Unknown';
        $type = 'unknown';

        if (is_string($xml) && $xml !== '') {
            $parsed = $this->parseCnmtXmlMetadata($xml);
            $titleId = $parsed['title_id'] ?? null;
            $baseTitleId = $parsed['base_title_id'] ?? null;
            $version = (int) ($parsed['version'] ?? 0);
            $contentMetaType = (string) ($parsed['content_meta_type'] ?? 'Unknown');
            $type = (string) ($parsed['type'] ?? 'unknown');
        }

        if (!is_string($titleId) || !preg_match('/^[A-F0-9]{16}$/', $titleId)) {
            /** @var NstoolMetaService $nstool */
            $nstool = app(NstoolMetaService::class);
            $meta = $this->resolveTechnicalMetadata($provider, $user, $fileId);
            if (is_array($meta)) {
                $titleId = strtoupper(trim((string) ($meta['self_titleid'] ?? '')));
                $baseTitleId = strtoupper(trim((string) ($meta['base_titleid'] ?? '')));
                $version = max(0, (int) ($meta['version'] ?? $version));
                $type = strtolower(trim((string) ($meta['type'] ?? $type)));
                $contentMetaType = match ($type) {
                    'base' => 'Application',
                    'update' => 'Patch',
                    'dlc' => 'AddOnContent',
                    default => $contentMetaType,
                };
            }
        }

        $titleId = is_string($titleId) && preg_match('/^[A-F0-9]{16}$/', $titleId) ? $titleId : null;
        $baseTitleId = is_string($baseTitleId) && preg_match('/^[A-F0-9]{16}$/', $baseTitleId) ? $baseTitleId : $titleId;

        return [
            'schema_version' => 1,
            'source' => $source,
            'content_kind' => $type,
            'content_meta_type' => $contentMetaType,
            'title_id' => $titleId,
            'base_title_id' => $baseTitleId,
            'version_int' => $version,
            'generated_at' => now()->toIso8601String(),
            'file' => [
                'path' => $fileId,
                'name' => basename($fileId),
            ],
        ];
    }

    /**
     * @return array{title_id:?string,base_title_id:?string,version:int,content_meta_type:string,type:string}
     */
    private function parseCnmtXmlMetadata(string $xml): array
    {
        $normalized = @iconv('UTF-8', 'UTF-8//IGNORE', $xml);
        $content = is_string($normalized) && $normalized !== '' ? $normalized : $xml;

        $titleId = '';
        if (preg_match('/<\s*TitleId\s*>\s*([0-9A-Fa-f]{16})\s*<\/\s*TitleId\s*>/i', $content, $m) === 1) {
            $titleId = (string) ($m[1] ?? '');
        } elseif (preg_match('/<\s*Id\s*>\s*(?:0x)?([0-9A-Fa-f]{16})\s*<\/\s*Id\s*>/i', $content, $m) === 1) {
            $titleId = (string) ($m[1] ?? '');
        }
        $titleId = strtoupper(trim($titleId));
        if (!preg_match('/^[A-F0-9]{16}$/', $titleId)) {
            $titleId = '';
        }

        $baseTitleId = '';
        if (preg_match('/<\s*ApplicationId\s*>\s*([0-9A-Fa-f]{16})\s*<\/\s*ApplicationId\s*>/i', $content, $m) === 1) {
            $baseTitleId = strtoupper(trim((string) ($m[1] ?? '')));
        }

        $versionRaw = '0';
        if (preg_match('/<\s*(?:TitleVersion|Version)\s*>\s*(\d+)\s*<\/\s*(?:TitleVersion|Version)\s*>/i', $content, $m) === 1) {
            $versionRaw = (string) ($m[1] ?? '0');
        }
        $version = max(0, (int) $versionRaw);

        $contentMetaType = 'Unknown';
        if (preg_match('/<\s*(?:Type|ContentMetaType)\s*>\s*([A-Za-z]+)\s*<\/\s*(?:Type|ContentMetaType)\s*>/i', $content, $m) === 1) {
            $contentMetaType = (string) ($m[1] ?? 'Unknown');
        }
        if (!in_array($contentMetaType, ['Application', 'Patch', 'AddOnContent', 'Delta', 'Unknown'], true)) {
            $contentMetaType = ucfirst(strtolower($contentMetaType));
        }

        $type = match (strtolower($contentMetaType)) {
            'application' => 'base',
            'patch', 'delta' => 'update',
            'addoncontent' => 'dlc',
            default => 'unknown',
        };

        $titleId = preg_match('/^[A-F0-9]{16}$/', $titleId) ? $titleId : null;
        $baseTitleId = preg_match('/^[A-F0-9]{16}$/', $baseTitleId) ? $baseTitleId : $titleId;

        return [
            'title_id' => $titleId,
            'base_title_id' => $baseTitleId,
            'version' => $version,
            'content_meta_type' => $contentMetaType,
            'type' => $type,
        ];
    }
}
