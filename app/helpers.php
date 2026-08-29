<?php

declare(strict_types=1);

use App\Services\AnalyticsService;
use App\Services\Storage\B2StorageProvider;
use App\Services\TelemetryService;

if (!function_exists('analytics')) {
    function analytics(): AnalyticsService
    {
        return app(AnalyticsService::class);
    }
}

if (!function_exists('telemetry')) {
    function telemetry(): TelemetryService
    {
        return app(TelemetryService::class);
    }
}

if (!function_exists('requestStats')) {
    function requestStats(): \App\Services\RequestStatsService
    {
        return app(\App\Services\RequestStatsService::class);
    }
}

if (!function_exists('nps_public_base_url')) {
    function nps_public_base_url(): string
    {
        $base = trim((string) config('app.url', 'http://localhost'));
        if ($base === '') {
            $base = 'http://localhost';
        }

        return rtrim($base, '/');
    }
}

if (!function_exists('nps_public_host')) {
    function nps_public_host(): string
    {
        $host = parse_url(nps_public_base_url(), PHP_URL_HOST);
        return is_string($host) ? strtolower($host) : '';
    }
}

if (!function_exists('nps_public_host_label')) {
    function nps_public_host_label(): string
    {
        $host = nps_public_host();
        return $host !== '' ? $host : 'community.example.invalid';
    }
}

if (!function_exists('nps_host_matches_public_base')) {
    function nps_host_matches_public_base(?string $url): bool
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        $expectedHost = nps_public_host();

        if ($host === '' || $expectedHost === '') {
            return false;
        }

        return $host === $expectedHost || str_ends_with($host, '.' . $expectedHost);
    }
}

if (!function_exists('nps_support_email')) {
    function nps_support_email(): string
    {
        $email = trim((string) config('mail.from.address', 'community@example.invalid'));
        return $email !== '' ? $email : 'community@example.invalid';
    }
}

if (!function_exists('nps_cdn_base_url')) {
    function nps_cdn_base_url(): string
    {
        $configured = trim((string) config('services.b2.cdn_base', ''));
        if ($configured === '') {
            $configured = trim((string) config('homebrew.cdn_base', ''));
        }
        if ($configured === '') {
            $configured = nps_public_base_url() . '/file/npshop';
        }

        return rtrim($configured, '/');
    }
}

# =========================================
# CORE - NORMALIZAÇÃO
# =========================================

if (!function_exists('nps_normalize_titleid')) {
    function nps_normalize_titleid(?string $titleId): ?string
    {
        $raw = strtoupper(trim((string)$titleId));
        return preg_match('/([A-F0-9]{16})/', $raw, $m) ? $m[1] : null;
    }
}

# =========================================
# B2 / CDN CORE
# =========================================

if (!function_exists('nps_is_b2_path')) {
    function nps_is_b2_path(?string $path): bool
    {
        $p = ltrim(trim((string)$path), '/');
        return str_starts_with($p, 'site/images/');
    }
}

if (!function_exists('nps_b2_signed_url')) {
    function nps_b2_signed_url(string $path): ?string
    {
        try {
            return app(B2StorageProvider::class)->generateCdnUrl($path);
        } catch (\Throwable) {
            return null;
        }
    }
}

if (!function_exists('nps_resolve_game_db_asset')) {
    function nps_resolve_game_db_asset(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $raw) === 1 || str_starts_with($raw, 'data:')) {
            return $raw;
        }

        // Arte guardada em disco vence o CDN. As linhas do catálogo guardam
        // caminhos no formato antigo ("site/images/<tid>_icon.jpg"), e só o
        // basename importa: é assim que a arte é gravada em public/gameimage/.
        $local = App\Services\GameLocalImageCache::localUrl($raw);
        if ($local !== null) {
            return $local;
        }

        // Sem arquivo local: NÃO devolve URL do CDN. A conta B2 foi encerrada e
        // todo caminho `site/images/...` responde 403 — mandar isso para o <img>
        // produz imagem quebrada, enquanto null deixa o chamador cair no
        // placeholder, que é o comportamento honesto.
        return null;
    }
}

if (!function_exists('nps_normalize_string_list')) {
    function nps_normalize_string_list($items): array
    {
        if (!is_array($items)) {
            return [];
        }

        return collect($items)
            ->map(function ($item) {
                if (is_string($item) || is_numeric($item)) {
                    return trim((string) $item);
                }

                if (is_array($item)) {
                    $value = data_get($item, 'name')
                        ?? data_get($item, 'label')
                        ?? data_get($item, 'value')
                        ?? null;
                    return is_scalar($value) ? trim((string) $value) : null;
                }

                return null;
            })
            ->filter(fn ($item) => is_string($item) && $item !== '')
            ->unique()
            ->values()
            ->all();
    }
}

# =========================================
# DB LOOKUP (fallback interno)
# =========================================

if (!function_exists('nps_lookup_titleid_db_assets')) {
    function nps_lookup_titleid_db_assets(?string $titleId): array
    {
        $tid = nps_normalize_titleid($titleId);

        if (!$tid) {
            return ['image' => null, 'banner' => null];
        }

        $row = \Illuminate\Support\Facades\DB::table('games')
            ->where('titleid', $tid)
            ->orderByDesc('id')
            ->first(['image', 'banner', 'has_banner']);

        return [
            'image' => nps_resolve_game_db_asset($row->image ?? null),
            'banner' => nps_resolve_game_db_asset($row->banner ?? null),
            'has_banner' => isset($row->has_banner) ? (bool) $row->has_banner : null,
        ];
    }
}

if (!function_exists('nps_resolve_backend_owner_user')) {
    function nps_resolve_backend_owner_user(array $preferredUserIds = [], bool $preferAuthenticatedUser = true): ?\App\Models\User
    {
        $candidateIds = [];

        if ($preferAuthenticatedUser) {
            $authId = (int) optional(auth()->user())->id;
            if ($authId > 0) {
                $candidateIds[] = $authId;
            }
        }

        foreach ($preferredUserIds as $preferredUserId) {
            $preferredUserId = (int) $preferredUserId;
            if ($preferredUserId > 0) {
                $candidateIds[] = $preferredUserId;
            }
        }

        foreach (array_values(array_unique($candidateIds)) as $candidateId) {
            $user = \App\Models\User::query()->find($candidateId);
            if ($user) {
                return $user;
            }
        }

        return \App\Models\User::query()
            ->whereIn('type', ['super admin', 'super_admin'])
            ->orderBy('id')
            ->first()
            ?? \App\Models\User::query()->orderBy('id')->first();
    }
}

# =========================================
# ASSET RESOLUTION (B2 FIRST)
# =========================================

if (!function_exists('nps_resolve_game_assets')) {
    function nps_resolve_game_assets(
        ?string $titleId,
        ?string $console = null,
        ?string $image = null,
        ?string $banner = null
    ): array {
        $fallback = asset('images/switch.png');
        $tid = nps_normalize_titleid($titleId);

        $canonicalBanner = null;
        $canonicalImage = null;
        if ($tid !== null) {
            // Disco da VPS PRIMEIRO. O CDN antigo (B2) foi encerrado e responde 403,
            // mas ainda gera URL — sem esta precedência toda capa apontaria para lá
            // e o app/site ficariam sem arte mesmo com o arquivo baixado aqui.
            if (is_file(public_path("gameimage/{$tid}.jpg"))) {
                $canonicalBanner = asset("gameimage/{$tid}.jpg");
            }
            if (is_file(public_path("gameimage/{$tid}_icon.jpg"))) {
                $canonicalImage = asset("gameimage/{$tid}_icon.jpg");
            }

            // O CDN antigo saiu do ar junto com a conta B2; o que não estiver em
            // disco cai no placeholder mais abaixo.
        }

        $storedImage  = nps_resolve_game_db_asset($image);
        $storedBanner = nps_resolve_game_db_asset($banner);

        $db = nps_lookup_titleid_db_assets($titleId);

        $imageUrl = $canonicalImage
            ?? $canonicalBanner
            ?? $storedImage
            ?? $db['image']
            ?? $storedBanner
            ?? $db['banner']
            ?? $fallback;

        // O banner largo (site/images/{tid}.jpg) falta em ~metade dos títulos no B2.
        // has_banner === false → sabidamente ausente: devolve o ícone direto (corrige
        // <img> E background-image CSS, sem esperar o 404). null (não verificado) mantém
        // o comportamento legado — o banner é tentado e o fallback JS pega o 404.
        // O arquivo local em disco é fato, não palpite: quando ele existe, ignora o
        // `has_banner=false` do banco, que é herança da época do B2 (lá o banner
        // largo faltava em ~metade dos títulos). Sem isto, título com banner
        // recém-baixado continuaria exibindo o ícone esticado.
        $localBannerOnDisk = $tid !== null && is_file(public_path("gameimage/{$tid}.jpg"));

        $bannerKnownMissing = !$localBannerOnDisk && ($db['has_banner'] ?? null) === false;

        $bannerUrl = $bannerKnownMissing
            ? ($canonicalImage
                ?? $storedImage
                ?? $db['image']
                ?? $canonicalBanner
                ?? $storedBanner
                ?? $db['banner']
                ?? $imageUrl
                ?? $fallback)
            : ($canonicalBanner
                ?? $canonicalImage
                ?? $storedBanner
                ?? $db['banner']
                ?? $storedImage
                ?? $db['image']
                ?? $imageUrl
                ?? $fallback);

        return [
            'image' => $imageUrl,
            'banner' => $bannerUrl,
        ];
    }
}

# =========================================
# DETAIL METADATA (simplificado)
# =========================================

if (!function_exists('nps_resolve_detail_metadata')) {
    function nps_resolve_detail_metadata(
        $gameData = null,
        $retroMetadata = null,
        ?string $fallbackTitle = null,
        ?string $titleId = null
    ): array {
        $raw = is_array($retroMetadata?->raw_json ?? null) ? $retroMetadata->raw_json : [];

        $screenshots = collect(array_merge(
            is_array($gameData?->screenshots_json ?? null) ? $gameData->screenshots_json : [],
            is_array($retroMetadata?->screenshots_json ?? null) ? $retroMetadata->screenshots_json : [],
            is_array(data_get($raw, 'screenshots')) ? data_get($raw, 'screenshots') : []
        ))
            ->map(function ($item) {
                if (is_string($item)) {
                    $value = trim($item);
                    if ($value === '') {
                        return null;
                    }

                    // IGDB image_id puro (ex: scssmk)
                    if (preg_match('/^[a-z0-9]{5,}$/i', $value) && !str_contains($value, '/')) {
                        $value = 'https://images.igdb.com/igdb/image/upload/t_screenshot_big/' . $value . '.jpg';
                    }

                    return nps_resolve_game_db_asset($value);
                }

                if (!is_array($item)) {
                    return null;
                }

                $candidate = data_get($item, 'url')
                    ?? data_get($item, 'image')
                    ?? data_get($item, 'path')
                    ?? null;

                if (!is_string($candidate) || trim($candidate) === '') {
                    $imageId = data_get($item, 'image_id');
                    if (is_string($imageId) && trim($imageId) !== '') {
                        $candidate = 'https://images.igdb.com/igdb/image/upload/t_screenshot_big/' . trim($imageId) . '.jpg';
                    }
                }

                return is_string($candidate) ? nps_resolve_game_db_asset($candidate) : null;
            })
            ->filter()
            ->values()
            ->all();

        $ratingValue = null;
        $rawRating = data_get($raw, '_aggregated_rating');
        if (!is_numeric($rawRating)) {
            $rawRating = data_get($raw, '_total_rating');
        }
        if (!is_numeric($rawRating)) {
            $rawRating = $gameData?->rating;
        }
        if (is_numeric($rawRating)) {
            $ratingValue = max(0, min(100, (int) round((float) $rawRating)));
        }

        $ratingCount = data_get($raw, '_aggregated_rating_count');
        if (!is_numeric($ratingCount)) {
            $ratingCount = data_get($raw, '_total_rating_count');
        }
        $ratingCount = is_numeric($ratingCount) ? max(0, (int) $ratingCount) : null;

        $description = $gameData?->description
            ?? $retroMetadata?->summary
            ?? data_get($raw, 'summary')
            ?? null;
        $storyline = data_get($raw, 'storyline');
        $genre = $gameData?->genre
            ?? $retroMetadata?->genre
            ?? data_get($raw, 'genre')
            ?? (is_array(data_get($raw, 'genres')) ? implode(', ', array_filter(data_get($raw, 'genres'))) : null);
        $releaseDate = $gameData?->release_date
            ?? data_get($raw, 'release_date')
            ?? (filled($retroMetadata?->release_year) ? (string) $retroMetadata->release_year : null);

        return [
            'title' => $gameData?->name ?? $retroMetadata?->normalized_name ?? $fallbackTitle ?? $titleId,
            'description' => $description,
            'storyline' => filled($storyline) ? (string) $storyline : null,
            'screenshots' => $screenshots,
            'cover' => nps_resolve_game_db_asset($gameData?->cover_url ?? $retroMetadata?->cover_url ?? null),
            'hero' => nps_resolve_game_db_asset($gameData?->cover_url ?? $retroMetadata?->cover_url ?? null),
            'size' => $gameData?->size ?? null,
            'languages' => $gameData?->languages ?? (is_array($gameData?->languages_json ?? null) ? implode(', ', array_filter($gameData->languages_json)) : null),
            'release_year' => $retroMetadata?->release_year ?? data_get($raw, 'release_year'),
            'rating_value' => $ratingValue,
            'rating_count' => $ratingCount,
            'rating' => $ratingValue !== null ? ($ratingValue . '/100') : null,
            'franchise' => data_get($raw, 'franchise') ?? data_get($raw, 'collection'),
            'game_modes' => nps_normalize_string_list(data_get($raw, 'game_modes')),
            'themes' => nps_normalize_string_list(data_get($raw, 'themes')),
            'player_perspectives' => nps_normalize_string_list(data_get($raw, 'player_perspectives')),

            'publisher' => $gameData?->publisher ?? $retroMetadata?->publisher ?? null,
            'developer' => $gameData?->developer ?? $retroMetadata?->developer ?? null,
            'genre' => $genre,
            'region' => $gameData?->region ?? $retroMetadata?->region ?? data_get($raw, 'region'),
            'release_date' => $releaseDate,
        ];
    }
}

# =========================================
# UTILS
# =========================================

if (!function_exists('deriveBaseTitleId')) {
    function deriveBaseTitleId(string $tid): string
    {
        return strlen($tid) === 16
            ? substr($tid, 0, 13) . '000'
            : $tid;
    }
}

if (!function_exists('nps_console_media_asset')) {
    function nps_console_media_asset(?string $console): ?string
    {
        $rawConsole = strtolower(trim((string) $console));
        if ($rawConsole === '') {
            $rawConsole = 'switch';
        }

        $normalized = preg_replace('/[^a-z0-9]+/', '', $rawConsole);

        // Servidos do próprio site: os mesmos arquivos já estavam versionados em
        // public/assets/console-icons/. O CDN antigo (B2) responde 403 desde o
        // encerramento da conta, então cada ícone de console vinha quebrado.
        // asset() remove a barra final, e o mapa abaixo concatena o nome direto.
        $retroBase = rtrim(asset('assets/console-icons/retro'), '/') . '/';
        $monoBase  = rtrim(asset('assets/console-icons/monochrome'), '/') . '/';

        $map = [
            'switch' => $monoBase . 'nintendo_switch.svg',
            'atari2600' => $retroBase . 'ATARI2600.png',
            'atari7800' => $retroBase . 'ATARI7800.png',
            'atarijaguar' => $monoBase . 'atari_jaguar_alt.svg',
            'commodore64' => $retroBase . 'C64.png',
            'dreamcast' => $retroBase . 'DC.png',
            'gameboy' => $retroBase . 'GB.png',
            'gameboyadvance' => $retroBase . 'GBA.png',
            'gameboycolor' => $retroBase . 'GBC.png',
            'mastersystem' => $retroBase . 'MS.png',
            'megadrive' => $monoBase . 'sega_megadrive.svg',
            'genesis' => $retroBase . 'MD.png',
            'neogeo' => $retroBase . 'NEOGEO.png',
            'nes' => $retroBase . 'FC.png',
            'nintendo3ds' => $monoBase . 'nintendo_3ds.svg',
            'nintendo64' => $retroBase . 'N64.png',
            'n64' => $retroBase . 'N64.png',
            'nintendods' => $retroBase . 'NDS.png',
            'playstation' => $monoBase . 'playstation_flat.svg',
            'playstationmini' => $retroBase . 'PSPMINIS.png',
            'playstationportable' => $retroBase . 'PSP.png',
            'psp' => $retroBase . 'PSP.png',
            'sega32x' => $retroBase . 'SEGA32X.png',
            'segacd' => $retroBase . 'SEGACD.png',
            'sg1000' => $retroBase . 'SG1000.png',
            'snes' => $retroBase . 'SFC.png',
            'supernintendo' => $retroBase . 'SFC.png',
            'turbografx16' => $retroBase . 'PCE.png',
            'turbographx16' => $retroBase . 'PCE.png',
        ];

        $assetPath = $map[$normalized] ?? null;

        if (!$assetPath) {
            if (str_contains($rawConsole, 'switch')) $assetPath = $monoBase . 'nintendo_switch.svg';
            elseif (str_contains($rawConsole, 'atari') && str_contains($rawConsole, '2600')) $assetPath = $retroBase . 'ATARI2600.png';
            elseif (str_contains($rawConsole, 'atari') && str_contains($rawConsole, '7800')) $assetPath = $retroBase . 'ATARI7800.png';
            elseif (str_contains($rawConsole, 'atari') && str_contains($rawConsole, 'jaguar')) $assetPath = $monoBase . 'atari_jaguar_alt.svg';
            elseif (str_contains($rawConsole, 'dreamcast')) $assetPath = $retroBase . 'DC.png';
            elseif (str_contains($rawConsole, 'neo geo')) $assetPath = $retroBase . 'NEOGEO.png';
            elseif (str_contains($rawConsole, 'nintendo 64') || str_contains($rawConsole, 'n64')) $assetPath = $retroBase . 'N64.png';
            elseif (str_contains($rawConsole, 'sega cd')) $assetPath = $retroBase . 'SEGACD.png';
            elseif (str_contains($rawConsole, '32x')) $assetPath = $retroBase . 'SEGA32X.png';
            elseif (str_contains($rawConsole, 'sg1000')) $assetPath = $retroBase . 'SG1000.png';
            elseif (str_contains($rawConsole, 'game gear') || str_contains($rawConsole, 'sgg')) $assetPath = $monoBase . 'sega_gamegear.svg';
            elseif (str_contains($rawConsole, 'snes') || str_contains($rawConsole, 'super nintendo')) $assetPath = $retroBase . 'SFC.png';
            elseif (str_contains($rawConsole, 'tg16') || str_contains($rawConsole, 'turbografx')) $assetPath = $retroBase . 'PCE.png';
            elseif (str_contains($rawConsole, 'nintendo ds')) $assetPath = $retroBase . 'NDS.png';
            elseif (str_contains($rawConsole, 'nintendo 3ds')) $assetPath = $monoBase . 'nintendo_3ds.svg';
            elseif (str_contains($rawConsole, 'game boy advance')) $assetPath = $retroBase . 'GBA.png';
            elseif (str_contains($rawConsole, 'game boy color')) $assetPath = $retroBase . 'GBC.png';
            elseif (str_contains($rawConsole, 'game boy')) $assetPath = $retroBase . 'GB.png';
            elseif (str_contains($rawConsole, 'commodore 64')) $assetPath = $retroBase . 'C64.png';
            elseif (str_contains($rawConsole, 'master system')) $assetPath = $retroBase . 'MS.png';
            elseif (str_contains($rawConsole, 'psp')) $assetPath = $retroBase . 'PSP.png';
            elseif (str_contains($rawConsole, 'playstation mini')) $assetPath = $retroBase . 'PSPMINIS.png';
            elseif (str_contains($rawConsole, 'playstation')) $assetPath = $monoBase . 'playstation_flat.svg';
            elseif (str_contains($rawConsole, 'megadrive') || str_contains($rawConsole, 'megadrive') || str_contains($rawConsole, 'genesis')) $assetPath = $monoBase . 'sega_megadrive.svg';
        }

        if ($assetPath) {
            return asset($assetPath);
        }

        return asset($monoBase . 'nintendo_switch.svg');
    }

    if (!function_exists('nps_b2_signed_cdn_url')) {
        function nps_b2_signed_cdn_url(?string $path): ?string
        {
            $path = trim((string)$path);

            if ($path === '') {
                return null;
            }

            try {
                return app(\App\Services\Storage\B2StorageProvider::class)
                    ->generateCdnUrl($path);
            } catch (\Throwable) {
                return null;
            }
        }
    }

    if (!function_exists('nps_b2_cdn_url')) {
        function nps_b2_cdn_url(?string $path): string
        {
            $signed = nps_b2_signed_cdn_url($path);
            return is_string($signed) ? $signed : '';
        }
    }
}

if (!function_exists('nps_wishlisted_ids')) {
    /** Conjunto (uppercase) de title IDs na wishlist do usuário logado, memoizado por request. */
    function nps_wishlisted_ids(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $user = auth()->user();
        $cache = $user ? array_flip($user->wishlistedTitleIds()) : [];
        return $cache;
    }
}

if (!function_exists('nps_is_wishlisted')) {
    function nps_is_wishlisted(?string $titleId): bool
    {
        if (!$titleId) {
            return false;
        }
        return isset(nps_wishlisted_ids()[strtoupper(trim($titleId))]);
    }
}
