<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameUpdate;
use App\Models\GameDlc;
use App\Nintendo\Services\NspSnifferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FileProcessingService
{
    private const ALLOWED_EXTS = ['nsp', 'nsz', 'xci', 'xcz'];

    /* =========================================================
     | API PÚBLICA
     ========================================================= */

    /**
     * Processa um arquivo de qualquer provider (Google / OneDrive / futuro).
     */
    public function process(
        string   $provider,
        array    $file,
        string   $folderId,
        int      $userId,
        callable $rangeFetcher
    ): void
    {
        $fileName = $file['name'];
        $fileId = $file['id'];
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($ext, self::ALLOWED_EXTS, true)) {
            return;
        }

        // ===== 1. Sniff (se possível)
        [$sniff] = $this->sniff($fileId, $ext, $rangeFetcher);

        // ===== 2. Fallback por nome
        $metaName = $this->parseFromFilename($fileName);

        // ===== 3. Consolidação de metadados
        $meta = $this->mergeMeta($sniff, $metaName);

        // ===== 4. Decide tipo
        [$type, $subtype] = $this->decideType(
            $meta['titleid'],
            $meta['version'],
            $fileName,
            $meta['type_from_cnmt']
        );

        // ===== 5. Persistência
        $this->persist(
            provider: $provider,
            file: $file,
            folderId: $folderId,
            userId: $userId,
            meta: $meta,
            type: $type,
            subtype: $subtype
        );
    }

    /* =========================================================
     | SNIFF
     ========================================================= */

    private function sniff(string $fileId, string $ext, callable $fetcher): array
    {
        try {
            $sniffer = new NspSnifferService(
                new class($fetcher) {
                    public function __construct(private $fetcher)
                    {
                    }

                    public function fetchRange($id, $start, $len)
                    {
                        return ($this->fetcher)($id, $start, $len);
                    }
                }
            );

            $m = $sniffer->peek($fileId);
            if (!$m) return [[]];

            return [[
                'titleid' => $m->titleId ?? null,
                'base_application' => $m->applicationId ?? null,
                'version' => $m->version ?? null,
                'type_from_cnmt' => match ($m->metaType) {
                    'application' => 'base',
                    'patch' => 'update',
                    'addoncontent' => 'dlc',
                    default => null
                },
                'dlc_program_id' => $m->metaType === 'addoncontent'
                    ? ($m->titleId ?? null)
                    : null
            ]];
        } catch (\Throwable $e) {
            Log::debug('Sniff falhou', ['msg' => $e->getMessage()]);
            return [[]];
        }
    }

    /* =========================================================
     | PARSE POR NOME
     ========================================================= */

    private function parseFromFilename(string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $base = pathinfo($name, PATHINFO_FILENAME);

        preg_match_all('/\b([0-9A-F]{16})\b/i', $base, $all);
        $ids = array_map('strtoupper', $all[1] ?? []);

        $pick = null;
        foreach ($ids as $tid) {
            $s = substr($tid, -3);
            if ($s === '800') {
                $pick = $tid;
                break;
            }
        }
        if (!$pick) foreach ($ids as $tid) {
            $s = substr($tid, -3);
            if ($s !== '000' && $s !== '800') {
                $pick = $tid;
                break;
            }
        }
        if (!$pick && $ids) $pick = $ids[0];

        $version = null;
        if (preg_match('/\[v(\d+)\]/i', $base, $m)) {
            $version = (int)$m[1];
        }

        $pretty = preg_replace('/(\[[^\]]+\]|\([^)]+\))/', ' ', $base);
        $pretty = preg_replace('/\s+/', ' ', $pretty);
        $pretty = trim($pretty, " .-_");

        return [
            'ext' => $ext,
            'titleid' => $pick,
            'version' => $version,
            'pretty' => $pretty,
            'raw_name' => $name,
            'base_application' => $pick
                ? substr($pick, 0, 13) . '000'
                : null,
            'type_from_cnmt' => null,
            'dlc_program_id' => null,
        ];
    }

    /* =========================================================
     | CONSOLIDAÇÃO
     ========================================================= */

    private function mergeMeta(array $sniff, array $name): array
    {
        return [
            'titleid' => $sniff['titleid'] ?? $name['titleid'],
            'base_application' => $sniff['base_application'] ?? $name['base_application'],
            'version' => $sniff['version'] ?? $name['version'],
            'pretty' => $name['pretty'],
            'type_from_cnmt' => $sniff['type_from_cnmt'] ?? null,
            'dlc_program_id' => $sniff['dlc_program_id'] ?? null,
        ];
    }

    /* =========================================================
     | DECISÃO DE TIPO
     ========================================================= */

    private function resolvePackageType(
        ?string $typeFromCnmt,
        ?string $selfTid,
        ?string $baseAppId,
        string $filename
    ): array {
        // 1️⃣ CNMT é autoridade máxima
        if ($typeFromCnmt) {
            return match (strtolower($typeFromCnmt)) {
                'base', 'application' => ['base', null],
                'update', 'patch', 'delta' => ['update', null],
                'dlc', 'addoncontent', 'aoc' => ['dlc', null],
                default => [null, null],
            };
        }

        // 2️⃣ Fallback: heurística por TitleID
        if ($selfTid && preg_match('/^[0-9A-F]{16}$/i', $selfTid)) {
            $suffix = strtoupper(substr($selfTid, -3));

            if ($suffix === '000') return ['base', null];
            if ($suffix === '800') return ['update', null];

            return ['dlc', null];
        }

        // 3️⃣ Último fallback: filename
        if (preg_match('/\b([0-9A-F]{16})\b/i', $filename, $m)) {
            $suffix = strtoupper(substr($m[1], -3));
            if ($suffix === '000') return ['base', null];
            if ($suffix === '800') return ['update', null];
            return ['dlc', null];
        }

        return [null, null];
    }

    private function looksLikeExtraDlc(string $name): bool
    {
        $n = strtolower($name);
        foreach ([
                     'season pass', 'bundle', 'dlc', 'expansion', 'pack',
                     'soundtrack', 'ost', 'bonus', 'extras'
                 ] as $k) {
            if (str_contains($n, $k)) return true;
        }
        return false;
    }

    /* =========================================================
     | PERSISTÊNCIA (DB)
     ========================================================= */

    private function persist(
        string  $provider,
        array   $file,
        string  $folderId,
        int     $userId,
        array   $meta,
        string  $type,
        ?string $subtype
    ): void
    {
        DB::transaction(function () use (
            $provider, $file, $folderId, $userId, $meta, $type, $subtype
        ) {
            $payload = [
                'url' => $file['id'],
                'filename' => $file['name'],
                'titleid' => $meta['titleid'],
                'title' => $meta['pretty'] ?: $file['name'],
                'fileSize' => $file['size'] ?? null,
                'folder' => $folderId,
                'type' => $type,
                'subtype' => $subtype,
                'version' => $meta['version'],
                'mime' => $file['mime'] ?? null,
                'md5Checksum' => $file['md5'] ?? null,
                'user_id' => $userId,
                'storage_provider' => $provider,
                'console' => 'Switch',
                'shared' => 1,
            ];

            // ===== BASE
            if ($type === 'base') {
                Game::updateOrCreate(
                    ['user_id' => $userId, 'url' => $file['id']],
                    $payload
                );
                return;
            }

            // ===== UPDATE / DLC
            $base = Game::firstOrCreate(
                [
                    'user_id' => $userId,
                    'titleid' => $meta['base_application'],
                    'type' => 'base'
                ],
                $payload
            );

            if ($type === 'update') {
                GameUpdate::updateOrCreate(
                    ['game_id' => $base->id, 'version_int' => (int)$meta['version']],
                    [
                        'program_id' => $meta['titleid'],
                        'filename' => $file['name'],
                        'url' => $file['id'],
                        'fileSize' => (string) ((int)($file['size'] ?? 0)),
                        'md5Checksum' => $file['md5'] ?? null,
                        'version' => '[v' . (int)$meta['version'] . ']',
                    ]
                );
            }

            if ($type === 'dlc') {
                GameDlc::updateOrCreate(
                    ['game_id' => $base->id, 'program_id' => $meta['dlc_program_id'] ?? $meta['titleid']],
                    [
                        'name' => $meta['pretty'],
                        'filename' => $file['name'],
                        'url' => $file['id'],
                        'fileSize' => (string) ((int)($file['size'] ?? 0)),
                        'md5Checksum' => $file['md5'] ?? null,
                    ]
                );
            }
        });
    }
}
