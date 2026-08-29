<?php

namespace App\Services;

use App\Contracts\FileProviderInterface;
use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameShare;
use App\Models\GameUpdate;
use App\Models\User;
use App\Nintendo\Services\GenericProviderFetcher;
use App\Nintendo\Services\NspSnifferService;
use App\Services\Storage\Dto\StorageFile;
use App\Models\Forwarder;
use App\Models\GameData;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GameFileHandler
{
    private array $forwarderNameMap = [];

    public function __construct(
        // Constructor vazio por enquanto, dependencias removidas
    )
    {
    }

    public function processFile(
        FileProviderInterface $provider,
        User                  $user,
        StorageFile           $file,
        string                $providerName, // 'google' | 'onedrive'
        ?string               $folderId = null,
        bool                  $fastScan = false,
        bool                  $enforceHeaderCheck = false
    ): bool
    {

        // 1. Resolve Metadata (Sniffing or Filename)
        $meta = $this->resolveMetadata(
            $provider,
            $user,
            $file,
            $fastScan,
            strtolower($providerName) === 'bunny',
            $enforceHeaderCheck
        );

        // 2. Persist to Database
        return $this->persist($meta, $file, $user, $providerName, $folderId);
    }

    public function persistKnownMetadata(
        array $meta,
        StorageFile $file,
        User $user,
        string $providerName,
        ?string $folderId = null,
        bool $autoChunk = true
    ): bool {
        return $this->persist($meta, $file, $user, $providerName, $folderId, $autoChunk);
    }

    /**
     * O título resolvido está vazio ou é um titleid cru (o nome do arquivo era
     * só o hex)? Nesses casos vale parsear o nome real de dentro do NSP.
     */
    private function titleLooksLikeTitleId(string $title, string ...$tids): bool
    {
        $t = strtoupper(trim($title));
        if ($t === '') {
            return true;
        }
        $compact = (string) preg_replace('/\s+/', '', $t);
        if (preg_match('/^[0-9A-F]{16}$/', $compact)) {
            return true; // 16 hex = titleid, não um nome
        }
        foreach ($tids as $tid) {
            if ($compact === strtoupper(trim($tid))) {
                return true;
            }
        }
        return false;
    }

    public function normalizeGameTitle(string $filename): string
    {
        // Remove extensão
        $name = pathinfo($filename, PATHINFO_FILENAME);

        // Remove blocos [ ... ]
        $name = preg_replace('/\[[^\]]*\]/', ' ', $name);

        // Remove blocos ( ... )
        $name = preg_replace('/\([^\)]*\)/', ' ', $name);

        // Remove padrões comuns
        $patterns = [
            '/\bv\d+(?:\.\d+)*\b/i',
            '/_patched/i',
            '/\bnsw2u\.com\b/i',
            '/\busa\b/i',
            '/\beur\b/i',
            '/\bjpn\b/i',
            '/\bregion free\b/i',
        ];

        $name = preg_replace($patterns, ' ', $name);

        // Remove múltiplos espaços
        $name = preg_replace('/\s+/', ' ', $name);

        return trim($name);
    }

    public function resolveMetadataPublic(
        FileProviderInterface $provider,
        User $user,
        StorageFile $file,
        bool $fastScan = false,
        bool $allowSyntheticFallback = false,
        bool $enforceHeaderCheck = false
    ): array {
        return $this->resolveMetadata($provider, $user, $file, $fastScan, $allowSyntheticFallback, $enforceHeaderCheck);
    }

    private function resolveMetadata(
        FileProviderInterface $provider,
        User                  $user,
        StorageFile           $file,
        bool                  $fastScan = false,
        bool                  $allowSyntheticFallback = false,
        bool                  $enforceHeaderCheck = false
    ): array {

        $cacheMode = $enforceHeaderCheck ? 'strict' : 'normal';
        $cacheKey = "meta:v6:{$cacheMode}:{$file->id}:{$file->size}";
        if ($cached = cache()->get($cacheKey)) {
            return $cached;
        }

        // -------------------------------------------------
        // 1) FILENAME FIRST (ULTRA RÁPIDO)
        // -------------------------------------------------
        $filenameMeta = $this->resolveFromFilename($file->name);

        $tid = strtoupper((string)($filenameMeta['self_titleid'] ?? ''));

        $isForwarder = $tid && str_starts_with($tid, '05');

        // Se filename parece consistente → usa direto
        if (!$enforceHeaderCheck && $this->isValidMeta($filenameMeta)) {
            cache()->put($cacheKey, $filenameMeta, 86400);
            return $filenameMeta;
        }

        // Forwarders (05...) não devem depender de header check estrito:
        // muitos dumps não expõem metadados confiáveis no conteúdo.
        if ($isForwarder && $this->isValidMeta($filenameMeta)) {
            cache()->put($cacheKey, $filenameMeta, 86400);
            return $filenameMeta;
        }

        // -------------------------------------------------
        // 2) PFS0 / NSTOOL (somente se necessário)
        // -------------------------------------------------
        try {
            $nstool = app(\App\Nintendo\Services\NstoolMetaService::class);
            $meta = $nstool->readFromProvider($provider, $user, $file->id);

            if ($this->isValidMeta($meta)) {
                if ($enforceHeaderCheck && $this->isValidMeta($filenameMeta) && !$this->metaIdentityMatches($filenameMeta, $meta)) {
                    return $this->invalidMetaPayload($filenameMeta['console'] ?? 'Switch');
                }
                cache()->put($cacheKey, $meta, 86400);
                return $meta;
            }
        } catch (\Throwable $e) {
        }

        // -------------------------------------------------
        // 3) CNMT Sniffer fallback leve
        // -------------------------------------------------
        try {
            $fetcher = new GenericProviderFetcher($provider, $user);
            $sniffer = new NspSnifferService($fetcher);

            $m = $sniffer->peek($file->id);

            if ($m && $this->isLikelyCatalogTitleId((string)$m->titleId)) {

                $selfTid = strtoupper((string)$m->titleId);

                // Forwarder detectado → não confiar em CNMT
                if (str_starts_with($selfTid, '05')) {
                    return $filenameMeta;
                }

                $type = match ($m->metaType) {
                    'application' => 'base',
                    'patch', 'delta' => 'update',
                    'addoncontent' => 'dlc',
                    default => null,
                };

                if ($type) {
                    $baseTidRaw = strtoupper((string)($m->applicationId ?? ''));
                    $baseTid = $this->normalizeBaseTitleId($selfTid, $type, $baseTidRaw);

                    $meta = [
                        'type' => $type,
                        'self_titleid' => $selfTid,
                        'base_titleid' => $baseTid,
                        'version' => $m->version ?? null,
                        'source' => 'cnmt',
                        'console' => $filenameMeta['console'] ?? 'Switch',
                    ];

                    if ($this->isValidMeta($meta)) {
                        if ($enforceHeaderCheck && $this->isValidMeta($filenameMeta) && !$this->metaIdentityMatches($filenameMeta, $meta)) {
                            return $this->invalidMetaPayload($filenameMeta['console'] ?? 'Switch');
                        }
                        cache()->put($cacheKey, $meta, 86400);
                        return $meta;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        // -------------------------------------------------
        // 4) FILENAME fallback final
        // -------------------------------------------------
        if (!$enforceHeaderCheck && $this->isValidMeta($filenameMeta)) {
            cache()->put($cacheKey, $filenameMeta, 86400);
            return $filenameMeta;
        }

        // -------------------------------------------------
        // 5) FAIL SAFE (não grava lixo)
        // -------------------------------------------------
        return $this->invalidMetaPayload($filenameMeta['console'] ?? 'Switch');
    }

    private function metaIdentityMatches(array $filenameMeta, array $headerMeta): bool
    {
        $filenameType = strtolower((string) ($filenameMeta['type'] ?? ''));
        $headerType = strtolower((string) ($headerMeta['type'] ?? ''));
        if ($filenameType !== '' && $headerType !== '' && $filenameType !== $headerType) {
            return false;
        }

        $filenameSelf = strtoupper((string) ($filenameMeta['self_titleid'] ?? ''));
        $headerSelf = strtoupper((string) ($headerMeta['self_titleid'] ?? ''));
        if ($filenameSelf !== '' && $headerSelf !== '' && $filenameSelf !== $headerSelf) {
            return false;
        }

        $filenameBase = strtoupper((string) ($filenameMeta['base_titleid'] ?? ''));
        $headerBase = strtoupper((string) ($headerMeta['base_titleid'] ?? ''));
        if ($filenameBase !== '' && $headerBase !== '' && $filenameBase !== $headerBase) {
            return false;
        }

        return true;
    }

    private function invalidMetaPayload(?string $console = null): array
    {
        return [
            'type' => null,
            'self_titleid' => null,
            'base_titleid' => null,
            'version' => null,
            'source' => 'none',
            'console' => $console ?: 'Switch',
        ];
    }
    private function isValidMeta(?array $m): bool
    {
        if (!$m) return false;

        // TitleID obrigatório
        if (empty($m['self_titleid'])) return false;
        if (!$this->isLikelyCatalogTitleId((string)$m['self_titleid'])) return false;

        // Tipo obrigatório
        if (empty($m['type'])) return false;

        // Update/DLC precisam ter base coerente
        if (in_array($m['type'], ['update', 'dlc'])) {
            if (empty($m['base_titleid'])) return false;
            if (!$this->isLikelyCatalogTitleId((string)$m['base_titleid'])) return false;
        }

        // Version sanity
        if (isset($m['version']) && !is_numeric($m['version'])) {
            return false;
        }

        return true;
    }

    private function deriveBaseTid(string $tid): ?string
    {
        if (!$this->isLikelyCatalogTitleId($tid)) return null;

        $suffix = substr($tid, -3);

        if ($suffix === '000') {
            return $tid;
        }

        return substr($tid, 0, 13) . '000';
    }

    private function isValidRelation(string $baseTid, string $childTid, string $type): bool
    {
        if (!$this->isLikelyCatalogTitleId($baseTid)) return false;
        if (!$this->isLikelyCatalogTitleId($childTid)) return false;

        $prefixBase = substr($baseTid, 0, 13);
        $prefixChild = substr($childTid, 0, 13);

        if ($prefixBase !== $prefixChild) {
            return false; // NÃO pertence
        }

        $suffix = substr($childTid, -3);

        if ($type === 'update') {
            return $suffix === '800';
        }

        if ($type === 'dlc') {
            return $suffix !== '000' && $suffix !== '800';
        }

        return false;
    }

    private function validateGameLink(array $meta): bool
    {
        if (empty($meta['type'])) return false;
        if (empty($meta['self_titleid'])) return false;

        $source = strtolower((string)($meta['source'] ?? ''));
        $self = $meta['self_titleid'];
        $base = $meta['base_titleid'] ?? $this->deriveBaseTid($self);

        if (!$base) return false;

        // BASE
        if ($meta['type'] === 'base') {
            if (str_starts_with($self, '05')) {
                return true; // forwarders retro
            }
            return substr($self, -3) === '000';
        }

        // UPDATE / DLC
        if (!isset($meta['base_titleid'])) return false;

        // Metadados técnicos vindos do conteúdo do arquivo (CNMT/nstool) são
        // mais confiáveis do que heurística por nome e não devem ser bloqueados
        // por regras de sufixo/prefixo simplificadas.
        if (!$this->isLikelyCatalogTitleId($self) || !$this->isLikelyCatalogTitleId($base)) {
            return false;
        }

        if (in_array($source, ['cnmt', 'nstool'], true)) {
            return $this->isValidRelation($base, $self, $meta['type']);
        }

        if ($source === 'torrent') {
            return true;
        }

        return $this->isValidRelation($base, $self, $meta['type']);
    }

    private function isNewerUpdate(Game $baseGame, ?int $version): bool
    {
        if (!$version) return true;

        $latest = GameUpdate::where('game_id', $baseGame->id)
            ->max('version_int');

        if (!$latest) return true;

        return $version >= $latest;
    }

    public function resolveFromFilename(string $name): array
    {
        $tid = null;
        $version = null;
        $forwarderRow = null;

        // Tenta achar TitleID (16 hex chars) entre colchetes ou isolado
        $tid = $this->extractTitleIdFromFilename($name);

        // Fallback para forwarders cujo arquivo não traz TitleID explícido no nome.
        if (!$tid) {
            $forwarderRow = $this->findForwarderByFilename($name);
            if ($forwarderRow) {
                $tid = strtoupper((string)$forwarderRow->id);
            }
        }

        // Tenta achar versão [v123] ou (v123)
        if (preg_match('/[\[\(]v?(\d{1,10})[\]\)]/i', $name, $vMatches)) {
            $version = (int)$vMatches[1];
        } elseif (preg_match('/(?:^|[^A-Z0-9])V(\d{1,10})(?=[^0-9]|$)/i', $name, $vMatches)) {
            // Suporta padrões comuns como "v131072_0100....nsp" sem colchetes.
            $version = (int) $vMatches[1];
        }

        $type = 'base';
        $baseTid = null;
        $isForwarder = false;

        if ($tid) {
            $forwarderRow = $forwarderRow ?: Forwarder::find($tid);

            if ($forwarderRow || str_starts_with($tid, '05')) {
                $isForwarder = true;
                $type = 'base';
                $baseTid = $tid;
            } else {
                $suffix = substr($tid, -3);
                if ($suffix === '800') {
                    $type = 'update';
                    $baseTid = substr_replace($tid, '000', -3);
                } elseif ($suffix !== '000') {
                    $type = 'dlc';
                    $baseTid = substr_replace($tid, '000', -3);
                } else {
                    $type = 'base';
                    $baseTid = $tid;
                }
            }
        }

        // Detect Console from Filename Tags (e.g. [SNES], [GBA])
        $console = null;

        if ($isForwarder) {
            $fwd = $forwarderRow ?? Forwarder::find($tid);
            if ($fwd) {
                $console = $this->mapRetroConsole($fwd->console);
            } else {
                $console = 'Retro';
            }
        }

        if (!$console) {
            $console = $this->detectConsoleFromFilename($name);
        }

        if (!$console) {
            $console = 'Switch';
        }

        return [
            'type' => $type,
            'self_titleid' => $tid,
            'base_titleid' => $baseTid ?? ($type === 'base' ? $tid : null),
            'version' => $version,
            'source' => 'filename',
            'console' => $console,
        ];
    }

    private function findForwarderByFilename(string $filename): ?object
    {
        $key = $this->normalizeForwarderNameKey(pathinfo($filename, PATHINFO_FILENAME));
        if ($key === '') {
            return null;
        }

        if (empty($this->forwarderNameMap)) {
            $this->forwarderNameMap = cache()->remember('forwarders:name_map:v1', 3600, function () {
                $map = [];
                Forwarder::query()
                    ->select(['id', 'name', 'console'])
                    ->orderBy('id')
                    ->chunk(1000, function ($rows) use (&$map) {
                        foreach ($rows as $row) {
                            $norm = $this->normalizeForwarderNameKey((string)$row->name);
                            if ($norm !== '' && !isset($map[$norm])) {
                                $map[$norm] = [
                                    'id' => (string)$row->id,
                                    'name' => (string)$row->name,
                                    'console' => (string)$row->console,
                                ];
                            }
                        }
                    });

                return $map;
            });
        }

        $match = $this->forwarderNameMap[$key] ?? null;
        return $match ? (object)$match : null;
    }

    private function normalizeForwarderNameKey(string $value): string
    {
        $v = Str::lower($value);
        // remove tags [....] e (...) comuns em dumps
        $v = preg_replace('/\[[^\]]*\]/', ' ', $v) ?? $v;
        $v = preg_replace('/\([^\)]*\)/', ' ', $v) ?? $v;
        // remove lixo comum de versão/release
        $v = preg_replace('/\bv\d+\b/', ' ', $v) ?? $v;
        // mantém apenas alfanuméricos para matching estável
        $v = preg_replace('/[^a-z0-9]+/', ' ', $v) ?? $v;
        $v = trim(preg_replace('/\s+/', ' ', $v) ?? $v);
        return $v;
    }

    private function extractTitleIdFromFilename(string $name): ?string
    {
        $candidates = [];

        // Padrão explícito entre colchetes.
        if (preg_match_all('/\[([0-9A-Fa-f]{15,16})\]/', $name, $matches)) {
            foreach ($matches[1] as $rawCandidate) {
                $normalized = strtoupper((string)$rawCandidate);
                if (strlen($normalized) === 15) {
                    $normalized = '0' . $normalized;
                }
                $candidates[] = $normalized;
            }
        }

        // Fallback: token isolado no nome (evita capturar trecho de hash maior).
        if (preg_match_all('/(?<![0-9A-Fa-f])([0-9A-Fa-f]{15,16})(?![0-9A-Fa-f])/', $name, $matches)) {
            foreach ($matches[1] as $rawCandidate) {
                $normalized = strtoupper((string)$rawCandidate);
                if (strlen($normalized) === 15) {
                    $normalized = '0' . $normalized;
                }
                $candidates[] = $normalized;
            }
        }

        $candidates = array_values(array_unique(array_filter(
            $candidates,
            fn($candidate) => $this->isLikelySwitchTitleId((string)$candidate)
        )));

        if (empty($candidates)) {
            return null;
        }

        // Prioriza update > dlc > base para evitar pegar ID errado quando há múltiplos no nome.
        $score = function (string $tid): int {
            $suffix = substr($tid, -3);
            if ($suffix === '800') return 0;
            if ($suffix !== '000') return 1;
            return 2;
        };

        usort($candidates, fn(string $a, string $b) => $score($a) <=> $score($b));

        return $candidates[0] ?? null;
    }

    private function isLikelySwitchTitleId(string $titleId): bool
    {
        if (!preg_match('/^[A-F0-9]{16}$/', $titleId)) {
            return false;
        }

        // Prefixos esperados para TitleIDs de conteúdos do Switch e forwarders.
        return $this->isLikelyCatalogTitleId($titleId);
    }

    private function isLikelyCatalogTitleId(string $titleId): bool
    {
        if (!preg_match('/^[A-F0-9]{16}$/', $titleId)) {
            return false;
        }

        return str_starts_with($titleId, '01') || str_starts_with($titleId, '05');
    }

    private function normalizeBaseTitleId(string $selfTid, string $type, ?string $baseTid): ?string
    {
        $selfTid = strtoupper(trim($selfTid));
        $baseTid = strtoupper(trim((string)$baseTid));

        if ($type === 'base') {
            return $selfTid;
        }

        if ($this->isLikelyCatalogTitleId($baseTid) && $this->isValidRelation($baseTid, $selfTid, $type)) {
            return $baseTid;
        }

        return $this->deriveBaseTid($selfTid);
    }

    private function buildSyntheticBaseTitleId(string $fileId, string $filename): string
    {
        $hash = strtoupper(md5($fileId . '|' . $filename));
        return substr($hash, 0, 13) . '000';
    }

    private function mapRetroConsole(?string $code): string
    {
        if (!$code) return 'Retro';

        $map = [
            // Nintendo
            'nes' => 'NES',
            'snes' => 'SNES',
            'n64' => 'Nintendo 64',
            'gb' => 'Game Boy',
            'gbc' => 'Game Boy Color',
            'gba' => 'Game Boy Advance',
            'nds' => 'Nintendo DS',
            '3ds' => 'Nintendo 3DS',

            // Sony
            'psx' => 'PlayStation',
            'ps1' => 'PlayStation',
            'psp' => 'PlayStation Portable',
            'pspm' => 'PlayStation Mini',

            // Sega
            'sg' => 'SG-1000',
            'sms' => 'Master System',
            'megadrive' => 'Mega Drive',
            '32x' => 'Sega 32X',
            'sega 32x' => 'Sega 32X',
            'scd' => 'Sega CD',
            'sega cd' => 'Sega CD',
            'sdc' => 'Dreamcast',
            'saturn' => 'Sega Saturn',
            'sega dreamcast' => 'Dreamcast',
            'gg' => 'Game Gear',
            'sega game gear' => 'Game Gear',

            // Atari
            'a26' => 'Atari 2600',
            'a78' => 'Atari 7800',
            'jag' => 'Atari Jaguar',

            // Outros consoles / arcades
            'c64' => 'Commodore 64',
            'ngeo' => 'Neo Geo',
            'tg16' => 'TurboGrafx-16',

            // Genéricos
            'other' => 'Outros',
        ];

        $lowerCode = strtolower($code);

        // Se estiver no mapa, retorna o valor padronizado
        if (isset($map[$lowerCode])) {
            return $map[$lowerCode];
        }

        // Nome amigável legado salvo no banco.
        $legacyNamed = [
            'atari 7800' => 'Atari 7800',
            'commodore 64' => 'Commodore 64',
            'ps1' => 'PlayStation',
            'sega game gear' => 'Game Gear',
        ];
        if (isset($legacyNamed[$lowerCode])) {
            return $legacyNamed[$lowerCode];
        }

        // Fallback: se for um código curto conhecido, retorna em uppercase
        if (strlen($code) <= 5) {
            return strtoupper($code);
        }

        return 'Retro';
    }

    private function detectConsoleFromFilename(string $name): ?string
    {
        $map = [
            // Nintendo
            'NES' => 'NES',
            'SNES' => 'SNES',
            'N64' => 'Nintendo 64',
            'GB' => 'Game Boy',
            'GBC' => 'Game Boy Color',
            'GBA' => 'Game Boy Advance',
            'NDS' => 'Nintendo DS',
            '3DS' => 'Nintendo 3DS',

            // Sony
            'PSX' => 'PlayStation',
            'PS1' => 'PlayStation',
            'PSP' => 'PlayStation Portable',

            // Sega
            'SMS' => 'Master System',
            'MD' => 'Mega Drive',
            'MEGADRIVE' => 'Mega Drive',
            'GENESIS' => 'Mega Drive',
            'SATURN' => 'Sega Saturn',
            'DREAMCAST' => 'Dreamcast',
            'GG' => 'Game Gear',

            // Outros
            'NEOGEO' => 'Neo Geo',
            'C64' => 'Commodore 64',
            'TG16' => 'TurboGrafx-16',
        ];

        foreach ($map as $tag => $console) {
            if (preg_match('/[\[\(]' . preg_quote($tag, '/') . '[\]\)]/i', $name)) {
                return $console;
            }
        }

        return null;
    }

    /**
     * Existe conteúdo v3 (manifest+install) no B2 pra este título? Gate da política v3:
     * jogo sem v3 não é instalável pelo homebrew (DownloadManifest 404 -> 0xE2004404).
     */
    private function v3ContentExists(string $titleId): bool
    {
        $tid = strtoupper($titleId);
        try {
            return \Storage::disk('b2')->exists("games/{$tid}/base/manifest.json")
                && \Storage::disk('b2')->exists("games/{$tid}/base/install.json");
        } catch (\Throwable) {
            return false;
        }
    }

    private function persist(array $meta, StorageFile $file, User $user, string $providerName, ?string $folderId, bool $autoChunk = true): bool
    {
        if (!$this->validateGameLink($meta)) {
            Log::info('GameFileHandler skip: invalid game link', [
                'user_id' => $user->id,
                'filename' => $file->name,
                'provider' => $providerName,
                'meta' => $meta,
            ]);
            return false;
        }

        $type    = (string)($meta['type'] ?? '');
        $selfTid = strtoupper((string)($meta['self_titleid'] ?? ''));
        $baseTid = strtoupper((string)($meta['base_titleid'] ?? ''));
        $version = $meta['version'] ?? null;
        $console = (string)($meta['console'] ?? 'Switch');
        $normalizedProvider = strtolower(trim($providerName));
        $isPersonalProvider = in_array($normalizedProvider, ['google', 'onedrive'], true);

        // payload comum
        $basePayload = [
            'filename'         => (string)$file->name,
            'url'              => (string)$file->id,
            'fileSize'         => (string)($file->size ?? 0),
            'md5Checksum'      => null,
            'storage_provider' => $providerName,
        ];

        // title normalizado p/ UI
        $normalizedTitle = $this->normalizeGameTitle($file->name);
        $enrichedImage = null;
        $enrichedBanner = null;
        $titledbSelf = \App\Models\TitledbEntry::where('titleid', strtolower($selfTid))->first();
        $titledbBase = \App\Models\TitledbEntry::where('titleid', strtolower($baseTid))->first();
        $gameDataSelf = GameData::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$selfTid])->first();
        $gameDataBase = $selfTid !== $baseTid
            ? GameData::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$baseTid])->first()
            : null;
        $forwarder = str_starts_with($selfTid, '05') ? Forwarder::query()->find($selfTid) : null;

        if ($gameDataSelf && !empty($gameDataSelf->name)) {
            $normalizedTitle = (string) $gameDataSelf->name;
        } elseif ($gameDataBase && !empty($gameDataBase->name)) {
            $normalizedTitle = (string) $gameDataBase->name;
        } elseif ($forwarder && !empty($forwarder->name)) {
            $normalizedTitle = (string) $forwarder->name;
        }

        $gameDataImage = trim((string) ($gameDataSelf->image ?? $gameDataBase->image ?? ''));
        if ($gameDataImage !== '') {
            $enrichedImage = $gameDataImage;
            $enrichedBanner = $gameDataImage;
        } elseif ($forwarder && !empty($forwarder->icon_url)) {
            $forwarderImage = trim((string) $forwarder->icon_url);
            $coverCandidate = preg_replace('/_icon(\.[a-z0-9]+)(\?.*)?$/i', '$1$2', $forwarderImage) ?: $forwarderImage;
            $enrichedImage = $coverCandidate;
            $enrichedBanner = $coverCandidate;
        }

        if ($titledbSelf && !empty($titledbSelf->title)) {
            $normalizedTitle = $titledbSelf->title;
        } elseif ($titledbBase && !empty($titledbBase->title)) {
            $normalizedTitle = $titledbBase->title;
        }

        // Último recurso p/ jogos que nenhuma base de metadados conhece: se o
        // título ainda parece um titleid (nome do arquivo era só o hex), parseia
        // o NOME REAL de dentro do NSP (Control NCA → NACP). Fora da transação.
        if (strcasecmp($console, 'Switch') === 0 && $this->titleLooksLikeTitleId($normalizedTitle, $selfTid, $baseTid)) {
            $nspUrl = nps_cdn_base_url() . '/' . ltrim((string) $file->id, '/');
            try {
                $parsed = app(\App\Services\Nsp\NspIconExtractor::class)->extractTitle($nspUrl);
                if (is_string($parsed) && $parsed !== '') {
                    $normalizedTitle = $parsed;
                    Log::info('game_title_parsed_from_nsp', ['titleid' => $selfTid, 'title' => $parsed]);
                }
            } catch (\Throwable $e) {
                // mantém o fallback anterior (nome do arquivo)
            }
        }

        if ($forwarder && ($console === '' || strcasecmp($console, 'switch') === 0)) {
            $console = $this->mapRetroConsole((string) $forwarder->console);
        }

        $persisted = (bool) DB::transaction(function () use (
            $type, $selfTid, $baseTid, $version, $console, $folderId,
            $normalizedTitle, $basePayload, $user, $providerName, $file,
            $enrichedImage, $enrichedBanner
        ) {
            // -----------------------
            // BASE (games)
            // -----------------------
            if ($type === 'base') {
                $tid = $selfTid;

                $catalogInserted = DB::table('games_catalog')->insertOrIgnore([
                    'titleid' => $tid,
                    'first_seen_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // One canonical record per titleid+provider — user_id is no longer
                // part of the lookup key no catálogo comunitário. Para bibliotecas
                // pessoais em Google/OneDrive, cada usuário mantém sua própria cópia.
                // Política v3: só fica 'active' (servido/instalável) se houver conteúdo
                // v3 (manifest+install) no B2. Provider b2 auto-chunka async -> 'active'
                // (raw fallback + v3 a caminho). Biblioteca pessoal usa o download
                // direto do provider do usuário e precisa aparecer como ativa.
                $status = ($providerName === 'b2' || $isPersonalProvider || $this->v3ContentExists($tid)) ? 'active' : 'pending';
                $lookup = [
                    'titleid'          => $tid,
                    'storage_provider' => $providerName,
                ];
                if ($isPersonalProvider) {
                    $lookup['user_id'] = $user->id;
                }
                $game = Game::updateOrCreate(
                    $lookup,
                    [
                        'user_id'          => $user->id,
                        'title'            => $normalizedTitle,
                        'url'              => (string)$file->id,
                        'filename'         => (string)$file->name,
                        'fileSize'         => (int)($file->size ?? 0),
                        'console'          => $console,
                        'folder'           => $folderId,
                        'shared'           => 1,
                        'status'           => $status,
                    ] + ($enrichedImage ? [
                        'image' => $enrichedImage,
                        'banner' => $enrichedBanner ?: $enrichedImage,
                    ] : [])
                );

                $share = GameShare::firstOrNew([
                    'owner_id' => (int) $user->id,
                    'game_id' => (int) $game->id,
                ]);
                if (empty($share->share_token)) {
                    $share->share_token = (string) Str::uuid();
                }
                $share->is_active = true;
                $share->save();

                if ($catalogInserted) {
                    DB::table('discord_game_batches')->insertOrIgnore([
                        'titleid'   => $tid,
                        'title'     => $normalizedTitle,
                        'console'   => $console,
                        'fileSize'  => (int) ($file->size ?? 0),
                        'queued_at' => now(),
                    ]);

                    Log::info('Discord batch queued for new global game', [
                        'titleid' => $tid,
                        'title' => $normalizedTitle,
                        'provider' => $providerName,
                        'user_id' => $user->id,
                    ]);
                } else {
                    Log::info('Global game already known, skipping Discord batch', [
                        'titleid' => $tid,
                        'title' => $normalizedTitle,
                        'provider' => $providerName,
                        'user_id' => $user->id,
                    ]);
                }

                return true;
            }

            // -----------------------
            // UPDATE (game_updates) - sem base virtual
            // -----------------------
            if ($type === 'update') {
                $titledbBase = \App\Models\TitledbEntry::where('titleid', strtolower($baseTid))->first();
                if ($titledbBase && !$titledbBase->has_updates) {
                    Log::info('Skipping update because TitleDB indicates no updates for this title', ['base' => $baseTid, 'update' => $selfTid]);
                    return false;
                }
                $versionInt = is_numeric($version) ? (int)$version : 0;
                $updateLookup = [
                    'base_title_id'     => $baseTid,
                    'program_id'        => $selfTid,
                    'version_int'       => $versionInt,
                    'storage_provider'  => $providerName,
                    'url'               => (string)$file->id,
                ];
                if ($isPersonalProvider) {
                    $updateLookup['user_id'] = $user->id;
                }

                GameUpdate::updateOrCreate(
                    $updateLookup,
                    $basePayload + [
                        'user_id'    => $isPersonalProvider ? $user->id : null,
                        'bunny_url'  => (string)$file->id,
                        'version'    => $version !== null ? "[v{$versionInt}]" : null,
                        // opcional p/ debug/UI
                        'title'      => $normalizedTitle,
                        'console'    => $console,
                    ]
                );
                return true;
            }

            // -----------------------
            // DLC (game_dlcs) - sem base virtual
            // -----------------------
            if ($type === 'dlc') {
                $dlcLookup = [
                    'base_title_id'    => $baseTid,
                    'program_id'       => $selfTid,
                    'storage_provider' => $providerName,
                    'url'              => (string)$file->id,
                ];
                if ($isPersonalProvider) {
                    $dlcLookup['user_id'] = $user->id;
                }
                GameDlc::updateOrCreate(
                    $dlcLookup,
                    $basePayload + [
                        'user_id' => $isPersonalProvider ? $user->id : null,
                        'bunny_url' => (string)$file->id,
                        'name'      => $normalizedTitle,
                        'console'   => $console,
                    ]
                );
                return true;
            }

            // desconhecido
            return false;
        });

        // Gatilho de conversão v3: todo jogo persistido em b2 é chunkado
        // (streaming) na hora, salvo quando o chamador já cuida disso (torrent).
        if ($persisted && $providerName === 'b2' && $autoChunk) {
            $this->dispatchAutoChunk($type, $selfTid, $baseTid, (string) $file->id);
        }

        return $persisted;
    }

    /**
     * Dispara ChunkGameV3Job pro jogo recém-persistido, seguindo a convenção
     * de manifest do npshop:chunk-all-v3 (base/update por base_titleid, dlc por
     * program_id). Idempotência fica no próprio job (pula se já tem manifest).
     */
    private function dispatchAutoChunk(string $type, string $selfTid, string $baseTid, string $b2Path): void
    {
        // Kill-switch: esta é a ÚNICA ponte de import -> chunk. Todo caminho de
        // importação (Drive, OneDrive, upload do admin, scan do B2, ingestão por
        // torrent) desemboca aqui, então desligar aqui para de gerar chunk novo
        // sem afetar a entrega do que já está publicado. Ver config/features.php.
        if (!config('features.auto_chunk_on_import')) {
            return;
        }

        if (!in_array($type, ['base', 'update', 'dlc'], true) || $b2Path === '') {
            return;
        }
        [$tid, $manifestKey] = match ($type) {
            'base'   => [$selfTid, "games/{$selfTid}/base/manifest.json"],
            'update' => [$baseTid, "games/{$baseTid}/update/manifest.json"],
            'dlc'    => [$selfTid, "games/{$selfTid}/dlc/manifest.json"],
        };
        if ($tid === '') {
            return;
        }
        try {
            \App\Jobs\ChunkGameV3Job::dispatch($tid, $type, $b2Path, $manifestKey);
        } catch (\Throwable $e) {
            Log::warning('dispatchAutoChunk falhou', ['titleid' => $tid, 'type' => $type, 'error' => $e->getMessage()]);
        }
    }
}
