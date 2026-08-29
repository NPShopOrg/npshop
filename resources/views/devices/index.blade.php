@extends('layouts.admin')
@section('title', __('Meus Consoles'))

@section('content')
    @php
        use Illuminate\Support\Carbon;
        $statsByDevice = $statsByDevice ?? [];
        $consoleStatesByDevice = $consoleStatesByDevice ?? [];
        $installJobsByDevice = $installJobsByDevice ?? [];
        $isPremiumDonor = (bool) ($isPremiumDonor ?? false);
        $canViewConsoleAdvancedSections = (bool) ($canViewConsoleAdvancedSections ?? false);

        $humanTime = function ($dt) {
            if (!$dt) return '—';
            return Carbon::parse($dt)->diffForHumans();
        };
        $fmtDate = function ($dt) {
            if (!$dt) return '—';
            return Carbon::parse($dt)->format('d/m/Y H:i');
        };
        $fmtBytes = function ($bytes, $precision = 1) {
            if (!is_numeric($bytes) || (float) $bytes <= 0) return '0 B';
            $base = log((float) $bytes) / log(1024);
            $suffixes = ['B', 'KB', 'MB', 'GB', 'TB'];
            $i = (int) floor($base);
            return round(pow(1024, $base - $i), $precision) . ' ' . ($suffixes[$i] ?? 'TB');
        };
        $joyConOptions = [
            'White' => ['label' => 'White', 'hex' => '#f8fafc'],
            'Gray' => ['label' => 'Gray', 'hex' => '#7c818e'],
            'Neon Blue' => ['label' => 'Neon Blue', 'hex' => '#00bde3'],
            'Blue' => ['label' => 'Blue', 'hex' => '#4655f5'],
            'Neon Red' => ['label' => 'Neon Red', 'hex' => '#ff4554'],
            'Neon Pink' => ['label' => 'Neon Pink', 'hex' => '#ff5ab9'],
            'Neon Green' => ['label' => 'Neon Green', 'hex' => '#1edc7f'],
            'Neon Yellow' => ['label' => 'Neon Yellow', 'hex' => '#e8e33f'],
            'Neon Orange' => ['label' => 'Neon Orange', 'hex' => '#ff8c32'],
            'Neon Purple' => ['label' => 'Neon Purple', 'hex' => '#b04bff'],
            'Pastel Purple' => ['label' => 'Pastel Purple', 'hex' => '#c8b6ff'],
            'Pastel Green' => ['label' => 'Pastel Green', 'hex' => '#b8f2d6'],
            'Pastel Pink' => ['label' => 'Pastel Pink', 'hex' => '#ffd6e8'],
            'Pastel Yellow' => ['label' => 'Pastel Yellow', 'hex' => '#fff1a8'],
            'Splatoon Green' => ['label' => 'Splatoon Green', 'hex' => '#7fff00'],
            'Splatoon Pink' => ['label' => 'Splatoon Pink', 'hex' => '#ff1493'],
        ];
        $officialLeftJoyConOptions = [
            'White', 'Neon Blue', 'Blue', 'Pastel Purple', 'Neon Pink', 'Neon Orange',
            'Neon Green', 'Gray', 'Pastel Yellow', 'Pastel Pink', 'Pastel Green',
            'Neon Red', 'Neon Purple', 'Neon Yellow',
        ];
        $officialRightJoyConOptions = [
            'White', 'Neon Pink', 'Neon Green', 'Neon Purple', 'Pastel Yellow',
            'Pastel Green', 'Neon Yellow', 'Pastel Pink', 'Gray', 'Neon Orange',
            'Pastel Purple', 'Neon Red', 'Neon Blue', 'Blue',
        ];

        $namedColors = [
            'black' => '#000000',
            'white' => '#ffffff',
            'gray' => '#808080',
            'grey' => '#808080',
            'red' => '#ff0000',
            'green' => '#00ff00',
            'blue' => '#0000ff',
            'yellow' => '#ffff00',
            'orange' => '#ffa500',
            'purple' => '#800080',
            'pink' => '#ffc0cb',
            'cyan' => '#00ffff',
            'magenta' => '#ff00ff',
        ];
        $regionLabels = [
            '0' => 'Japan',
            '1' => 'USA',
            '2' => 'Europe',
            '3' => 'Australia',
            '4' => 'China',
            '5' => 'Korea',
            '6' => 'Taiwan',
        ];

        $toHex = function (?string $raw) use ($namedColors): ?string {
            $v = trim((string)$raw);
            if ($v === '') {
                return null;
            }

            if (preg_match('/^#?([0-9a-fA-F]{6})$/', $v, $m)) {
                return '#' . strtolower($m[1]);
            }
            if (preg_match('/^#?([0-9a-fA-F]{3})$/', $v, $m)) {
                $h = strtolower($m[1]);
                return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
            }
            // Handles #RRGGBBAA (common RGBA with alpha at the end)
            if (preg_match('/^#?([0-9a-fA-F]{8})$/', $v, $m)) {
                $h = strtolower($m[1]);
                return '#' . substr($h, 0, 6);
            }
            if (preg_match('/^0x([0-9a-fA-F]{6,8})$/', $v, $m)) {
                $hex = strtolower($m[1]);
                if (strlen($hex) === 8) {
                    return '#' . substr($hex, 0, 6);
                }
                return '#' . str_pad(substr($hex, -6), 6, '0', STR_PAD_LEFT);
            }
            if (preg_match('/^\d{1,10}$/', $v)) {
                $n = (int)$v;
                if ($n >= 0) {
                    return '#' . str_pad(strtolower(dechex($n & 0xFFFFFF)), 6, '0', STR_PAD_LEFT);
                }
            }
            if (preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/i', $v, $m)) {
                $r = min(255, max(0, (int)$m[1]));
                $g = min(255, max(0, (int)$m[2]));
                $b = min(255, max(0, (int)$m[3]));
                return sprintf('#%02x%02x%02x', $r, $g, $b);
            }
            if (preg_match('/^rgba\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*([01](?:\.\d+)?)\s*\)$/i', $v, $m)) {
                $r = min(255, max(0, (int)$m[1]));
                $g = min(255, max(0, (int)$m[2]));
                $b = min(255, max(0, (int)$m[3]));
                return sprintf('#%02x%02x%02x', $r, $g, $b);
            }
            if (preg_match('/^(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})$/', $v, $m)) {
                $r = min(255, max(0, (int)$m[1]));
                $g = min(255, max(0, (int)$m[2]));
                $b = min(255, max(0, (int)$m[3]));
                return sprintf('#%02x%02x%02x', $r, $g, $b);
            }

            // Fallback: extract any embedded hex token from noisy strings
            if (preg_match('/(?:#|0x)?([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3})/', $v, $m)) {
                $h = strtolower($m[1]);
                if (strlen($h) === 8) {
                    return '#' . substr($h, 0, 6);
                }
                if (strlen($h) === 3) {
                    return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
                }
                return '#' . $h;
            }

            $key = strtolower($v);
            return $namedColors[$key] ?? null;
        };

        $parseColor = function (?string $raw) use ($joyConOptions, $toHex): array {
            $value = trim((string)$raw);
            if ($value === '') {
                return ['raw' => '', 'label' => __('A definir'), 'hex' => '#94a3b8'];
            }

            foreach ($joyConOptions as $name => $meta) {
                if (mb_strtolower($name) === mb_strtolower($value)) {
                    return ['raw' => $value, 'label' => $meta['label'], 'hex' => $meta['hex']];
                }
            }

            $hex = $toHex($value);
            if ($hex !== null) {
                return ['raw' => $value, 'label' => strtoupper($hex), 'hex' => $hex];
            }

            return ['raw' => $value, 'label' => $value, 'hex' => '#94a3b8'];
        };

        $humanPlatform = function (?string $raw): string {
            $v = trim((string)$raw);
            if ($v === '') {
                return __('Desconhecido');
            }
            $v = preg_replace('/([a-z])([A-Z])/', '$1 $2', $v);
            return trim((string)$v);
        };

        $humanRegion = function (?string $raw) use ($regionLabels): string {
            $v = trim((string)$raw);
            if ($v === '') {
                return '—';
            }
            return $regionLabels[$v] ?? $v;
        };

        $officialNintendoIconDefaults = [
            'pc' => 'HAC',
            'size' => 'm',
            'hmsDisplay' => '555555',
            'hmsMain' => '323232',
            'hmsSub' => 'ffffff',
            'hmsBezel' => '000000',
            'lcMain' => '0ab9e6',
            'lcSub' => '001e1e',
            'rcMain' => 'ff3c28',
            'rcSub' => '1e0a0a',
        ];
        $consoleColorProfiles = [
            'Gray' => ['main' => '7c818e', 'sub' => '2a2e36'],
            'Neon Blue' => ['main' => '0ab9e6', 'sub' => '001e1e'],
            'Neon Red' => ['main' => 'ff3c28', 'sub' => '1e0a0a'],
            'Neon Yellow' => ['main' => 'f5e31b', 'sub' => '302a00'],
            'Neon Pink' => ['main' => 'ff3278', 'sub' => '28001e'],
            'Neon Green' => ['main' => '1edc00', 'sub' => '002800'],
            'Blue' => ['main' => '4655f5', 'sub' => '0f174d'],
            'Yellow' => ['main' => 'ffdd00', 'sub' => '473b00'],
            'Purple' => ['main' => 'b04bff', 'sub' => '22003e'],
            'Orange' => ['main' => 'ff8c32', 'sub' => '3b1700'],
            'Pastel Purple' => ['main' => 'c8b6ff', 'sub' => '3b3454'],
            'Pastel Green' => ['main' => 'b8f2d6', 'sub' => '25453a'],
            'Pastel Pink' => ['main' => 'ffd6e8', 'sub' => '5a3044'],
            'Pastel Yellow' => ['main' => 'fff1a8', 'sub' => '5e5324'],
            'White' => ['main' => 'f5f5f5', 'sub' => 'b8bec8'],
            'Splatoon Green' => ['main' => '1edc00', 'sub' => '002800'],
            'Splatoon Pink' => ['main' => 'ff3278', 'sub' => '28001e'],
            'Lite Coral' => ['main' => 'ff7a7a', 'sub' => '7a2f2f'],
            'Lite Pink' => ['main' => 'ff7a7a', 'sub' => '7a2f2f'],
            'Lite Turquoise' => ['main' => '39d0c8', 'sub' => '124f4b'],
            'Lite Yellow' => ['main' => 'ffd447', 'sub' => '4b3608'],
            'Lite Blue' => ['main' => '4b76ff', 'sub' => '111d4d'],
        ];

        $normalizeSwitchModel = function (?string $raw): string {
            $value = strtolower(trim((string) $raw));
            if ($value === '' || in_array($value, ['padrao', 'padrão', 'standard', 'default', 'hac'], true)) {
                return 'V1';
            }
            if (str_contains($value, 'lite')) {
                return 'Lite';
            }
            if (str_contains($value, 'oled') || str_contains($value, 'heg')) {
                return 'OLED';
            }
            if (str_contains($value, 'v2') || str_contains($value, 'mariko') || str_contains($value, 'hac-001(-01)')) {
                return 'V2';
            }
            if (str_contains($value, 'v1') || str_contains($value, 'erista') || str_contains($value, 'hac-001')) {
                return 'V1';
            }

            return strtoupper(trim((string) $raw));
        };
        $buildOfficialNintendoIconUrl = function (array $overrides = []) use ($officialNintendoIconDefaults): string {
            $params = array_merge($officialNintendoIconDefaults, array_filter($overrides, fn ($value) => trim((string) $value) !== ''));
            return 'https://wb.lp1.chameleon.srv.nintendo.net/img?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        };
        $liteColorOptions = [
            'Gray' => 'Gray',
            'Yellow' => 'Lite Yellow',
            'Turquoise' => 'Lite Turquoise',
            'Blue' => 'Lite Blue',
            'Coral' => 'Lite Coral',
        ];

        $deviceCollection = $items->getCollection();
        $totalDevices = (int) $items->total();
        $activeDevices = $deviceCollection->filter(fn ($device) => in_array(strtolower((string) ($device->status ?? '')), ['active', 'approved'], true))->count();
        $pendingDevices = $deviceCollection->filter(fn ($device) => strtolower((string) ($device->status ?? '')) === 'pending')->count();
        $offlineDevices = $deviceCollection->filter(fn ($device) => in_array(strtolower((string) ($device->status ?? '')), ['denied', 'revoked', 'disabled'], true))->count();
        $oledDevices = $deviceCollection->filter(function ($device) {
            if ((bool) ($device->is_switch_oled ?? false)) {
                return true;
            }

            return strcasecmp((string) ($device->switch_model ?? ''), 'OLED') === 0;
        })->count();
        $recentSignals = $deviceCollection->filter(function ($device) use ($consoleStatesByDevice) {
            $deviceId = (string) ($device->device_id ?? '');
            $state = $consoleStatesByDevice[$deviceId] ?? [];
            $signalAt = $state['report_at'] ?? $state['last_seen_at'] ?? $device->updated_at ?? null;

            return $signalAt ? Carbon::parse($signalAt)->gte(now()->subDays(7)) : false;
        })->count();
        $signatureConsole = trim((string) ($deviceCollection->first()->console_name ?? $deviceCollection->first()->name ?? '')) ?: __('Nintendo Switch');
    @endphp

    <style>
        .devices-showcase {
            --hero-panel: #ffffff;
            --hero-shadow: 0 16px 36px rgba(15, 23, 42, 0.08);
            padding-bottom: 1rem;
        }

        .devices-hero {
            border-radius: 24px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            background: #fff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: var(--hero-shadow);
        }

        .devices-kicker {
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
            padding: 0.4rem 0.85rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid rgba(15, 23, 42, 0.08);
            color: #0f172a;
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            box-shadow: 0 12px 26px rgba(15, 23, 42, 0.08);
        }

        .devices-kicker-dot {
            width: 0.55rem;
            height: 0.55rem;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--hero-red), #ff7b72);
            box-shadow: 0 0 0 6px rgba(230, 0, 18, 0.12);
        }

        .devices-hero h1 {
            font-size: clamp(1.7rem, 3vw, 2.4rem);
            line-height: 1.05;
            font-weight: 900;
            letter-spacing: -0.04em;
            color: #0f172a;
            max-width: 16ch;
            margin: 0.85rem 0 0.65rem;
        }

        .devices-hero-copy {
            max-width: 40rem;
            margin-bottom: 1rem;
        }

        .hero-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 0.8rem;
            border-radius: 999px;
            background: #f8fafc;
            border: 1px solid rgba(15, 23, 42, 0.08);
            color: #1e293b;
            font-size: 0.82rem;
            font-weight: 700;
        }

        .hero-chip-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            margin-bottom: 1.1rem;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.85rem;
        }

        .btn-gradient {
            background: linear-gradient(135deg, #e60012 0%, #ff6a62 100%);
            border: none;
            color: white;
            border-radius: 999px;
            padding: 0.85rem 1.4rem;
            font-weight: 800;
            letter-spacing: 0.01em;
            box-shadow: 0 16px 28px rgba(230, 0, 18, 0.22);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .btn-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 22px 36px rgba(230, 0, 18, 0.26);
            color: white;
        }

        .btn-ghost-console {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.55rem;
            padding: 0.85rem 1.25rem;
            border-radius: 999px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: rgba(255, 255, 255, 0.74);
            color: #0f172a;
            font-weight: 700;
            text-decoration: none;
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.08);
        }

        .btn-ghost-console:hover {
            color: #0f172a;
            transform: translateY(-2px);
        }

        .devices-toolbar {
            margin-bottom: 1.6rem;
            border-radius: 26px;
            padding: 1.15rem;
            background: var(--hero-panel);
            border: 1px solid rgba(255, 255, 255, 0.7);
            box-shadow: var(--hero-shadow);
        }

        .toolbar-label {
            display: block;
            margin-bottom: 0.5rem;
            font-size: 0.74rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            font-weight: 800;
            color: #64748b;
        }

        .toolbar-input,
        .toolbar-select {
            min-height: 52px;
            border-radius: 16px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: #fff;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.8);
        }

        .toolbar-summary {
            height: 100%;
            min-height: 52px;
            border-radius: 18px;
            padding: 0.9rem 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.7rem;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #fff;
            box-shadow: 0 18px 30px rgba(15, 23, 42, 0.16);
        }

        .toolbar-summary strong {
            font-size: 1.45rem;
            line-height: 1;
            font-weight: 900;
            letter-spacing: -0.04em;
        }

        .toolbar-summary span {
            color: rgba(255, 255, 255, 0.68);
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-weight: 700;
        }

        .hero-search-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 1rem;
            align-items: end;
            margin-bottom: 1rem;
        }

        body[data-theme="dark"] .devices-hero,
        body[data-theme="dark"] .devices-toolbar,
        body[data-theme="dark"] .device-card,
        body[data-theme="dark"] .device-storage-card,
        body[data-theme="dark"] .console-builder {
            border-color: var(--nps-theme-border) !important;
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%) !important;
            box-shadow: var(--nps-theme-shadow);
        }

        body[data-theme="dark"] .device-home-title,
        body[data-theme="dark"] .device-title h5,
        body[data-theme="dark"] .device-storage-head strong,
        body[data-theme="dark"] .console-account-name,
        body[data-theme="dark"] .device-install-game-title,
        body[data-theme="dark"] .device-installed-game-copy strong,
        body[data-theme="dark"] .device-installed-game-size {
            color: var(--nps-theme-text) !important;
        }

        body[data-theme="dark"] .toolbar-label,
        body[data-theme="dark"] .device-home-id,
        body[data-theme="dark"] .device-subtitle,
        body[data-theme="dark"] .device-storage-head span,
        body[data-theme="dark"] .device-storage-meta,
        body[data-theme="dark"] .device-card-softline span,
        body[data-theme="dark"] .device-install-queue-main small,
        body[data-theme="dark"] .device-install-progress-meta,
        body[data-theme="dark"] .device-installed-game-subline,
        body[data-theme="dark"] .device-installed-game-meta small {
            color: var(--nps-theme-text-soft) !important;
        }

        body[data-theme="dark"] .device-home-chip,
        body[data-theme="dark"] .toolbar-input,
        body[data-theme="dark"] .toolbar-select {
            border-color: var(--nps-theme-border) !important;
            background: var(--nps-theme-surface-soft) !important;
            color: var(--nps-theme-text) !important;
            box-shadow: none !important;
        }

        body[data-theme="dark"] .console-account,
        body[data-theme="dark"] .console-account-more,
        body[data-theme="dark"] .device-install-queue,
        body[data-theme="dark"] .device-install-queue-item,
        body[data-theme="dark"] .device-installed-games,
        body[data-theme="dark"] .device-installed-game-item {
            background: var(--nps-theme-surface-soft);
            border-color: var(--nps-theme-border);
            color: var(--nps-theme-text);
        }

        body[data-theme="dark"] .device-storage-track {
            background: #2c3a4d;
        }

        body[data-theme="dark"] .device-install-progress {
            background: #2c3a4d;
        }

        @media (max-width: 767.98px) {
            .hero-search-row {
                grid-template-columns: 1fr;
            }
        }

        .device-card {
            position: relative;
            height: 100%;
            overflow: hidden;
            border-radius: 26px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            background:
                linear-gradient(180deg, rgba(255, 255, 255, 0.97) 0%, rgba(248, 250, 252, 0.98) 100%);
            box-shadow: 0 18px 38px rgba(15, 23, 42, 0.1);
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        }

        .device-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 28px 48px rgba(15, 23, 42, 0.16);
        }

        .device-card-home .device-card-body {
            padding: 1.15rem;
        }

        .device-home-head {
            display: grid;
            grid-template-columns: 108px minmax(0, 1fr);
            gap: .95rem;
            align-items: center;
            margin-bottom: .75rem;
        }

        .device-home-icon {
            width: 100%;
            max-width: 108px;
            display: block;
            margin: 0 auto;
            filter: drop-shadow(0 10px 18px rgba(15, 23, 42, 0.16));
        }

        .device-home-title {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 900;
            color: #0f172a;
            letter-spacing: -.02em;
            line-height: 1.2;
        }

        .device-home-id {
            display: block;
            margin-top: .18rem;
            color: #64748b;
            font-size: .8rem;
            word-break: break-all;
        }

        .device-home-chips {
            display: flex;
            flex-wrap: wrap;
            gap: .48rem;
            margin-top: .45rem;
        }

        .device-home-chip {
            display: inline-flex;
            align-items: center;
            padding: .34rem .62rem;
            border-radius: 999px;
            border: 1px solid #dbe4f1;
            background: #fff;
            color: #334155;
            font-size: .78rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .device-storage-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: .58rem;
            margin-top: .74rem;
        }

        .device-storage-card {
            padding: .62rem .72rem;
            border-radius: 12px;
            border: 1px solid #e2eaf5;
            background: #fff;
        }

        .device-storage-head {
            display: flex;
            justify-content: space-between;
            gap: .5rem;
            margin-bottom: .35rem;
        }

        .device-storage-head span {
            color: #475467;
            font-size: .76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .device-storage-head strong {
            color: #0f172a;
            font-size: .82rem;
            font-weight: 800;
        }

        .device-storage-track {
            height: 8px;
            border-radius: 999px;
            background: #e8eef8;
            overflow: hidden;
        }

        .device-storage-fill {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #2563eb 0%, #0ea5e9 100%);
        }

        .device-storage-meta {
            margin-top: .32rem;
            color: #667085;
            font-size: .76rem;
        }

        .console-accounts {
            display: flex;
            flex-wrap: wrap;
            gap: .52rem;
            margin-top: .72rem;
        }

        .console-account {
            display: flex;
            align-items: center;
            gap: .75rem;
            min-width: 0;
            flex: 1 1 280px;
            padding: .52rem .86rem .52rem .48rem;
            border-radius: 12px;
            border: 1px solid #dbe4f1;
            background: #fff;
        }

        .console-account-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid #e5e7eb;
            background: #eef2f7;
        }

        .console-account-name {
            color: #334155;
            font-size: 1.02rem;
            font-weight: 700;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .console-account-more {
            display: inline-flex;
            align-items: center;
            padding: .42rem .68rem;
            border-radius: 999px;
            border: 1px dashed #cdd8e8;
            color: #667085;
            font-size: .9rem;
            font-weight: 700;
            background: #fff;
        }

        .device-install-queue {
            margin-top: .85rem;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: .7rem;
            background: #f8fafc;
        }

        .device-install-queue-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .65rem;
            margin-bottom: .5rem;
        }

        .device-install-queue-head strong {
            font-size: .84rem;
            letter-spacing: .02em;
            color: #0f172a;
        }

        .device-install-queue-list {
            display: grid;
            gap: .42rem;
        }

        .device-install-queue-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .65rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 11px;
            padding: .45rem .55rem;
        }

        .device-install-queue-main {
            min-width: 0;
            display: grid;
            gap: .1rem;
        }

        .device-install-title-row {
            display: flex;
            align-items: center;
            gap: .45rem;
            min-width: 0;
        }

        .device-install-game-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid #dbe2ea;
            background: #e2e8f0;
            flex-shrink: 0;
        }

        .device-install-game-title {
            font-size: .92rem;
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .device-install-progress {
            margin-top: .35rem;
            height: 8px;
            border-radius: 999px;
            background: #e8eef8;
            overflow: hidden;
        }

        .device-install-progress-fill {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #2563eb 0%, #0ea5e9 100%);
            transition: width .22s ease;
        }

        .device-install-progress-meta {
            margin-top: .24rem;
            color: #64748b;
            font-size: .74rem;
            line-height: 1.2;
        }

        .device-install-queue-main code {
            font-size: .73rem;
        }

        .device-install-queue-main small {
            color: #64748b;
            font-size: .74rem;
        }

        .device-install-queue-meta {
            text-align: right;
            min-width: 88px;
        }

        .device-install-status {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: .18rem .5rem;
            font-size: .72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .04em;
            border: 1px solid #cbd5e1;
            color: #334155;
            background: #fff;
        }

        .device-install-status.running {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }

        .device-install-status.downloaded,
        .device-install-status.installed {
            background: #ecfdf5;
            border-color: #bbf7d0;
            color: #15803d;
        }

        .device-install-status.failed {
            background: #fef2f2;
            border-color: #fecaca;
            color: #b91c1c;
        }

        .device-install-status.canceled {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #475569;
        }

        .device-install-status.queued {
            background: #fff7ed;
            border-color: #fed7aa;
            color: #b45309;
        }

        .device-installed-games {
            margin-top: .85rem;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: .7rem;
            background: #ffffff;
        }

        .device-installed-games-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .65rem;
            margin-bottom: .55rem;
        }

        .device-installed-games-list {
            display: grid;
            gap: .42rem;
            max-height: 260px;
            overflow: auto;
            padding-right: .2rem;
        }

        .device-installed-game-item {
            display: grid;
            grid-template-columns: auto auto minmax(0, 1fr) auto;
            align-items: center;
            gap: .65rem;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: .5rem .6rem;
            background: #f8fafc;
        }

        .device-installed-game-check {
            width: 1rem;
            height: 1rem;
            display: block;
            margin: 0;
        }

        .device-installed-game-check[aria-hidden="true"] {
            opacity: 0;
            pointer-events: none;
        }

        .device-installed-game-thumb {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid #dbe2ea;
            background: #e2e8f0;
            flex-shrink: 0;
        }

        .device-installed-game-copy {
            min-width: 0;
            display: grid;
            gap: .18rem;
            line-height: 1.2;
        }

        .device-installed-game-copy strong {
            font-size: .86rem;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .device-installed-game-subline {
            display: flex;
            flex-wrap: wrap;
            gap: .28rem .5rem;
            font-size: .72rem;
            color: #64748b;
        }

        .device-installed-game-meta {
            min-width: fit-content;
            display: grid;
            justify-items: end;
            gap: .15rem;
            text-align: right;
        }

        .device-installed-game-size {
            font-size: .76rem;
            font-weight: 800;
            color: #0f172a;
        }

        .device-card-trigger {
            display: block;
            color: inherit;
            text-decoration: none;
        }

        .device-card-trigger:hover {
            color: inherit;
            text-decoration: none;
        }

        .device-card::before {
            content: '';
            position: absolute;
            inset: 0 auto auto 0;
            width: 100%;
            height: 6px;
            background: linear-gradient(90deg, var(--card-accent, #e60012) 0%, rgba(255, 255, 255, 0.92) 100%);
        }

        .device-card.status-active,
        .device-card.status-approved {
            --card-accent: #20c997;
        }

        .device-card.status-pending {
            --card-accent: #ff9f1c;
        }

        .device-card.status-denied,
        .device-card.status-disabled,
        .device-card.status-revoked {
            --card-accent: #94a3b8;
        }

        .device-card-body {
            position: relative;
            padding: 1.25rem;
        }

        .device-card-top {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .official-console-card-image {
            width: 128px;
            height: auto;
            display: block;
            flex-shrink: 0;
            filter: drop-shadow(0 10px 18px rgba(15, 23, 42, 0.18));
        }

        .device-card-copy {
            min-width: 0;
            flex: 1 1 auto;
        }

        .console-builder {
            border-radius: 20px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: #f8fafc;
            padding: 1rem;
            margin-bottom: 1rem;
        }

        .console-builder-preview {
            display: grid;
            grid-template-columns: minmax(0, 170px) 1fr;
            gap: 1rem;
            align-items: center;
        }

        .console-builder-preview img {
            width: 100%;
            height: auto;
            display: block;
        }

        .console-builder-meta strong {
            display: block;
            font-size: 1rem;
            color: #0f172a;
            margin-bottom: 0.25rem;
        }

        .console-builder-meta span {
            display: block;
            color: #64748b;
            font-size: 0.84rem;
        }

        .console-builder-section {
            border-top: 1px solid rgba(15, 23, 42, 0.08);
            padding-top: 1rem;
            margin-top: 1rem;
        }

        .console-builder-section-title {
            font-size: 0.76rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            font-weight: 800;
            margin-bottom: 0.55rem;
        }

        .console-builder-note {
            color: #64748b;
            font-size: 0.84rem;
            margin-bottom: 0;
        }

        body.console-edit-panel-open {
            position: fixed;
            overflow: hidden !important;
            width: 100%;
            left: 0;
            right: 0;
        }

        .console-edit-panel {
            position: fixed;
            inset: 0;
            z-index: 10120;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            overscroll-behavior: none;
        }

        .console-edit-panel.is-open {
            display: flex;
        }

        .console-edit-panel[hidden] {
            display: none !important;
        }

        .console-edit-panel__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(15, 23, 42, 0.52);
            backdrop-filter: blur(14px);
        }

        .console-edit-panel__dialog {
            position: relative;
            display: flex;
            flex-direction: column;
            width: min(760px, calc(100vw - 2rem));
            max-height: calc(100dvh - 2rem);
            background: #fff;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 28px 80px rgba(15, 23, 42, 0.24);
            z-index: 1;
        }

        .console-edit-panel__content {
            display: flex;
            flex-direction: column;
            min-height: 0;
            height: 100%;
        }

        .console-edit-panel__header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem 1.25rem;
            background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
            flex-shrink: 0;
        }

        .console-edit-panel__header h5 {
            margin: 0;
        }

        .console-edit-panel__body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            padding: 1.25rem;
            background: #fff;
        }

        .console-edit-panel__footer {
            flex-shrink: 0;
            background: #fff;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
            padding: 1rem 1.25rem;
            display: flex;
            justify-content: flex-end;
            gap: 0.75rem;
        }

        .console-edit-panel__close {
            width: 2.5rem;
            height: 2.5rem;
            border: 0;
            border-radius: 999px;
            background: #eef2f7;
            color: #0f172a;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        @media (max-width: 575.98px) {
            .console-builder-preview {
                grid-template-columns: 1fr;
            }

            .console-edit-panel {
                padding: 0;
            }

            .console-edit-panel__dialog {
                width: 100vw;
                max-width: 100vw;
                height: 100dvh;
                max-height: 100dvh;
                border-radius: 0;
            }

            .console-edit-panel__body {
                padding: 1rem;
            }

            .console-edit-panel__header,
            .console-edit-panel__footer {
                padding-left: 1rem;
                padding-right: 1rem;
            }

            .console-edit-panel__footer {
                padding-bottom: max(1rem, calc(env(safe-area-inset-bottom) + 0.5rem));
            }
        }

        .device-title {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.55rem;
            margin-bottom: 0.45rem;
        }

        .device-title h5 {
            margin: 0;
            font-size: 1.22rem;
            font-weight: 900;
            letter-spacing: -0.03em;
            color: #0f172a;
        }

        .device-model-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.34rem 0.68rem;
            border-radius: 999px;
            background: rgba(230, 0, 18, 0.08);
            color: #9f1239;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .device-subtitle {
            color: #475569;
            font-size: 0.86rem;
            line-height: 1.4;
            margin-bottom: 0.45rem;
        }

        .status-badge {
            padding: 0.42rem 0.88rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        .status-badge.active,
        .status-badge.approved {
            background: rgba(32, 201, 151, 0.14);
            color: #047857;
        }

        .status-badge.pending {
            background: rgba(255, 159, 28, 0.14);
            color: #b45309;
        }

        .status-badge.denied,
        .status-badge.disabled,
        .status-badge.revoked {
            background: rgba(148, 163, 184, 0.18);
            color: #475569;
        }

        .telemetry-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 0.85rem;
        }

        .console-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            border-radius: 999px;
            padding: 0.48rem 0.78rem;
            font-size: 0.75rem;
            font-weight: 700;
            background: #fff;
            color: #334155;
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.05);
        }

        .console-chip .dot {
            width: 9px;
            height: 9px;
            border-radius: 999px;
            border: 1px solid rgba(0, 0, 0, 0.12);
        }

        .device-card-softline {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem 0.85rem;
            align-items: center;
            color: #64748b;
            font-size: 0.8rem;
            margin-bottom: 0.9rem;
        }

        .device-card-softline strong {
            color: #0f172a;
            font-weight: 800;
        }

        .stale-warning {
            background: linear-gradient(135deg, #fff4db 0%, #ffedd5 100%);
            border: 1px solid rgba(255, 159, 28, 0.28);
            padding: 0.8rem 0.95rem;
            border-radius: 18px;
            font-size: 0.875rem;
            color: #9a3412;
            margin-bottom: 1rem;
        }

        .device-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
        }

        .device-actions .btn {
            flex: 1 1 0;
            min-height: 48px;
            border-radius: 14px;
            font-weight: 800;
        }

        .device-actions .btn-outline-primary {
            flex: 0 0 auto;
            min-width: 160px;
        }

        .device-modal-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            margin-top: 1rem;
        }

        .device-modal-actions .btn,
        .device-modal-actions form {
            flex: 1 1 180px;
        }

        .btn-copy {
            padding: 0.2rem 0.56rem;
            font-size: 0.75rem;
            border-radius: 999px;
        }

        .details-section {
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
            padding: 0.95rem 1rem;
            margin-bottom: 0.9rem;
        }

        .details-section h6 {
            font-size: 0.76rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #475569;
            margin-bottom: 0.65rem;
            font-weight: 900;
        }

        .details-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.45rem;
        }

        .details-item {
            display: flex;
            justify-content: space-between;
            gap: 0.8rem;
            font-size: 0.88rem;
        }

        .details-item .k {
            color: #64748b;
            font-weight: 700;
        }

        .details-item .v {
            color: #1f2937;
            font-weight: 700;
            text-align: right;
            word-break: break-word;
        }

        .color-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            padding: 0.18rem 0.55rem;
            background: #fff;
            font-size: 0.75rem;
            color: #1f2937;
            font-weight: 700;
            line-height: 1.15;
            white-space: nowrap;
        }

        .color-swatch {
            width: 12px;
            height: 12px;
            border-radius: 999px;
            border: 1px solid rgba(0, 0, 0, 0.18);
            flex-shrink: 0;
        }

        .empty-devices-state {
            display: none;
            margin-top: 1rem;
            border-radius: 26px;
            padding: 2.2rem 1.5rem;
            text-align: center;
            background: linear-gradient(135deg, #fff 0%, #f8fafc 100%);
            border: 1px dashed rgba(15, 23, 42, 0.14);
            box-shadow: var(--hero-shadow);
        }

        .empty-devices-state.is-visible {
            display: block;
        }

        .empty-devices-state i {
            font-size: 2rem;
            color: #e60012;
            margin-bottom: 0.9rem;
        }

        .joycon-preset.active {
            background: linear-gradient(135deg, #e60012 0%, #ff5a5f 100%) !important;
            color: #fff !important;
            border-color: transparent !important;
            box-shadow: 0 6px 14px rgba(230, 0, 18, 0.24);
        }

        @media (max-width: 991.98px) {
            .devices-hero {
                padding: 1.4rem;
            }
        }

        @media (max-width: 767.98px) {
            .devices-showcase::before {
                inset: -1rem -0.4rem auto;
                height: 360px;
            }

            .device-stat-grid,
            .spotlight-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .console-accounts {
                display: grid;
                grid-template-columns: 1fr;
            }

            .console-account {
                flex: initial;
                width: 100%;
            }

            .device-install-queue-item {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                align-items: start;
            }

            .device-installed-game-item {
                grid-template-columns: auto 44px minmax(0, 1fr);
                align-items: start;
            }

            .device-installed-game-copy {
                grid-column: 3;
            }

            .device-installed-game-meta {
                grid-column: 2 / -1;
            }

            .device-install-queue-meta,
            .device-installed-game-meta {
                min-width: 0;
                width: 100%;
                justify-items: start;
                text-align: left;
            }
        }

        @media (max-width: 575.98px) {
            .devices-hero h1 {
                max-width: none;
            }

            .device-card-top,
            .info-row,
            .details-item {
                flex-direction: column;
                align-items: flex-start;
            }

            .device-stat-grid {
                grid-template-columns: 1fr;
            }

            .details-item .v {
                text-align: left;
            }

            .toolbar-summary {
                justify-content: flex-start;
            }

            .device-home-head {
                grid-template-columns: 1fr;
                justify-items: center;
                text-align: center;
            }

            .device-home-chips {
                justify-content: center;
            }

            .device-storage-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="devices-showcase">
        <section class="devices-hero">
            <div class="row g-4 align-items-center">
                <div class="col-12">
                    <h1>{{ __('Consoles') }}</h1>
                    <div class="devices-hero-copy">
                        <div class="hero-search-row">
                            <div>
                                <label class="toolbar-label" for="deviceSearch">{{ __('Buscar console') }}</label>
                                <input id="deviceSearch" type="search" class="form-control toolbar-input"
                                       placeholder="{{ __('Nome, device_id, serial, modelo ou qualquer outro dado') }}">
                            </div>
                            <div class="toolbar-summary">
                                <strong id="deviceCount">{{ $items->total() }}</strong>
                                <span>{{ __('consoles visíveis') }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="hero-actions">
                        <a class="btn btn-gradient" href="{{ route('devices.add') }}">
                            <i class="fas fa-plus me-2"></i>{{ __('Adicionar Console') }}
                        </a>
                    </div>
                </div>
            </div>
        </section>

        {{-- Grid de Dispositivos --}}
        <div class="row g-4" id="devicesGrid">
        @forelse ($items as $it)
            @php
                $id         = $it->id;
                $deviceId   = $it->device_id ?? ($it->id ?? 'desconhecido');
                $name       = $it->name ?: ($it->device_name ?? __('Dispositivo'));
                $platform   = $it->platform ?? __('Desconhecido');
                $version    = $it->app_version ?? null;
                $ip         = $it->ip ?? null;
                $firstSeen  = $it->created_at ?? null;
                $lastSeen   = $it->last_seen ?? $it->updated_at ?? $it->created_at;
                $status     = $it->status ? strtolower($it->status) : 'desconhecido';
                $icon       = $it->icon_url ?? asset('images/switch.png');
                $switchModel = trim((string)($it->switch_model ?? ''));
                $joyConColor = trim((string)($it->joycon_color ?? ''));
                $joyConLeft = trim((string)($it->joycon_left_color ?? ''));
                $joyConRight = trim((string)($it->joycon_right_color ?? ''));
                $isLite      = (bool)($it->is_switch_lite ?? false);
                $isOled      = (bool)($it->is_switch_oled ?? false);

                $staleDays = $lastSeen ? Carbon::parse($lastSeen)->diffInDays(now()) : null;
                $isStale = $staleDays !== null && $staleDays >= 30 && $status === 'active';

                $stats = $statsByDevice[$deviceId] ?? null;
                $consoleState = $consoleStatesByDevice[$deviceId] ?? null;
                $systemMeta = is_array($consoleState['system_metadata'] ?? null) ? $consoleState['system_metadata'] : [];
                $controllerMeta = is_array($consoleState['controller_colors'] ?? null) ? $consoleState['controller_colors'] : [];
                $installedGames = is_array($consoleState['installed_games'] ?? null) ? $consoleState['installed_games'] : [];
                $installedGamesForDelete = collect($installedGames)
                    ->filter(fn ($game) => is_array($game))
                    ->map(function (array $game) use ($fmtBytes) {
                        $titleId = strtoupper(trim((string) ($game['title_id'] ?? '')));
                        if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
                            return null;
                        }

                        $title = trim((string) ($game['title'] ?? ''));
                        $version = trim((string) ($game['version'] ?? ''));
                        $sizeBytes = isset($game['size_bytes']) && is_numeric($game['size_bytes'])
                            ? (int) $game['size_bytes']
                            : null;
                        $assets = nps_resolve_game_assets($titleId, 'Switch');
                        $icon = trim((string) ($game['icon'] ?? $game['image'] ?? ($assets['image'] ?? '')));

                        return [
                            'title_id' => $titleId,
                            'title' => $title !== '' ? $title : __('Título :id', ['id' => $titleId]),
                            'version' => $version,
                            'size_bytes' => $sizeBytes,
                            'size_human' => $sizeBytes !== null && $sizeBytes > 0 ? $fmtBytes((float) $sizeBytes) : null,
                            'icon' => $icon !== '' ? $icon : asset('assets/nogameimage.jpg'),
                        ];
                    })
                    ->filter()
                    ->values();
                $installedSaves = is_array($consoleState['installed_saves'] ?? null) ? $consoleState['installed_saves'] : [];
                $accounts = is_array($consoleState['accounts'] ?? null) ? $consoleState['accounts'] : [];
                $storageStats = is_array($consoleState['storage_stats'] ?? null) ? $consoleState['storage_stats'] : [];
                $softwareVersions = is_array($consoleState['software_versions'] ?? null) ? $consoleState['software_versions'] : [];
                $installedGamesCount = count($installedGames);
                $installedSavesCount = count($installedSaves);
                $accountsCount = count($accounts);

                $telemetryPlatform = trim((string)($systemMeta['platform'] ?? ''));
                $telemetryFirmware = trim((string)($consoleState['firmware_version'] ?? ($systemMeta['hos_version'] ?? '')));
                $telemetryRegion = trim((string)($systemMeta['region'] ?? ''));
                $telemetryMode = trim((string)($systemMeta['mode'] ?? ''));
                $telemetryCfw = trim((string)($systemMeta['cfw'] ?? ''));
                $telemetryCfwVersion = trim((string)($systemMeta['cfw_version'] ?? ''));
                $telemetryLoader = trim((string)($systemMeta['loader'] ?? ''));
                $telemetryRevision = trim((string)($systemMeta['revision'] ?? ''));
                $telemetryModel = trim((string)($systemMeta['model'] ?? ''));
                $telemetryIp = trim((string)($systemMeta['ip'] ?? ''));
                $telemetrySerial = trim((string)($systemMeta['serial'] ?? ''));
                $telemetryReportAt = $consoleState['report_at'] ?? null;
                $telemetryBattery = trim((string)($systemMeta['battery_percent'] ?? ''));
                $telemetryDocked = $systemMeta['is_docked'] ?? null;
                $telemetryAccountName = trim((string)($systemMeta['account_display_name'] ?? ''));
                $telemetryBluetoothName = trim((string)($systemMeta['bluetooth_name'] ?? ''));
                $telemetryProductCode = trim((string)($systemMeta['product_code'] ?? ''));
                $serialDisplay = trim((string)($it->serial ?? ''));
                $telemetryConsoleName = trim((string)($systemMeta['console_name'] ?? ''));
                $reportedFriendlyName = $telemetryConsoleName !== '' ? $telemetryConsoleName : trim((string)($it->console_name ?? ''));
                $consoleName = $reportedFriendlyName !== '' ? $reportedFriendlyName : (trim((string)($it->name ?? $it->device_name ?? '')) ?: __('Nintendo Switch'));
                $manualConsoleName = trim((string)($it->console_name ?? ''));
                $systemVersion = trim((string)($softwareVersions['hos'] ?? ($softwareVersions['firmware'] ?? ($systemMeta['hos_version'] ?? $telemetryFirmware))));
                $versionHos = $systemVersion;
                $versionApp = trim((string)($softwareVersions['app'] ?? ($softwareVersions['version_app'] ?? '')));
                $storageEntries = collect($storageStats)
                    ->filter(function ($entry) {
                        return is_array($entry) && (
                            isset($entry['used_bytes']) || isset($entry['free_bytes']) || isset($entry['available_bytes']) || isset($entry['total_bytes'])
                        );
                    })
                    ->map(function ($entry) use ($fmtBytes) {
                        $mountRaw = trim((string) ($entry['mount'] ?? ''));
                        $mount = strtoupper($mountRaw);
                        $mountLabel = __('Armazenamento');
                        if (str_starts_with($mount, 'USER')) {
                            $mountLabel = __('Memória interna');
                        } elseif (str_starts_with($mount, 'SDMC')) {
                            $mountLabel = __('Cartão SD');
                        } elseif ($mountRaw !== '') {
                            $mountLabel = __('Armazenamento') . ' (' . $mountRaw . ')';
                        }
                        $used = isset($entry['used_bytes']) ? (int) $entry['used_bytes'] : null;
                        $free = isset($entry['free_bytes']) ? (int) $entry['free_bytes'] : (isset($entry['available_bytes']) ? (int) $entry['available_bytes'] : null);
                        $total = isset($entry['total_bytes']) ? (int) $entry['total_bytes'] : null;
                        $progress = null;
                        if (($total ?? 0) > 0) {
                            if (($used ?? -1) >= 0) {
                                $progress = (int) max(0, min(100, round(($used / $total) * 100)));
                            } elseif (($free ?? -1) >= 0) {
                                $progress = (int) max(0, min(100, round((($total - $free) / $total) * 100)));
                            }
                        }

                        return [
                            'mount_label' => $mountLabel,
                            'used_display' => is_numeric($used) && (int)$used >= 0 ? $fmtBytes((float)$used) : null,
                            'free_display' => is_numeric($free) && (int)$free >= 0 ? $fmtBytes((float)$free) : null,
                            'total_display' => is_numeric($total) && (int)$total > 0 ? $fmtBytes((float)$total) : null,
                            'progress' => $progress,
                        ];
                    })
                    ->take(2)
                    ->values();
                $accountsPreview = collect($accounts)->filter(fn ($a) => is_array($a))->map(function ($a) {
                    $name = trim((string) ($a['nickname'] ?? ''));
                    $uid = trim((string) ($a['account_uid'] ?? ''));
                    $avatarRaw = trim((string) ($a['profile_image_jpeg_b64'] ?? ''));
                    $avatar = null;
                    if ($avatarRaw !== '') {
                        $avatar = str_starts_with($avatarRaw, 'data:')
                            ? $avatarRaw
                            : 'data:image/jpeg;base64,' . $avatarRaw;
                    }
                    return [
                        'name' => $name !== '' ? $name : ($uid !== '' ? \Illuminate\Support\Str::upper(\Illuminate\Support\Str::limit($uid, 10, '...')) : __('Perfil')),
                        'avatar' => $avatar,
                    ];
                })->take(3)->values();
                $installJobs = collect($installJobsByDevice[$deviceId] ?? [])->take(8)->values();

                $leftControllerMeta = is_array($controllerMeta['joycon_left'] ?? null) ? $controllerMeta['joycon_left'] : [];
                $rightControllerMeta = is_array($controllerMeta['joycon_right'] ?? null) ? $controllerMeta['joycon_right'] : [];
                $proControllerMeta = is_array($controllerMeta['pro_controller'] ?? null) ? $controllerMeta['pro_controller'] : [];
                $singleControllerMeta = is_array($controllerMeta['controller'] ?? null) ? $controllerMeta['controller'] : [];
                $leftControllerMain = trim((string)($leftControllerMeta['main'] ?? ''));
                $leftControllerSub = trim((string)($leftControllerMeta['sub'] ?? ''));
                $rightControllerMain = trim((string)($rightControllerMeta['main'] ?? ''));
                $rightControllerSub = trim((string)($rightControllerMeta['sub'] ?? ''));
                $proControllerMain = trim((string)($proControllerMeta['main'] ?? ''));
                $proControllerSub = trim((string)($proControllerMeta['sub'] ?? ''));
                $singleControllerMain = trim((string)($singleControllerMeta['main'] ?? ''));
                $singleControllerSub = trim((string)($singleControllerMeta['sub'] ?? ''));

                if ($platform === __('Desconhecido') && $telemetryPlatform !== '') {
                    $platform = $telemetryPlatform;
                }
                $platform = $humanPlatform($platform);
                if (($version === null || $version === '') && $telemetryFirmware !== '') {
                    $version = $telemetryFirmware;
                }
                if (!$ip && $telemetryIp !== '') {
                    $ip = $telemetryIp;
                }
                if ($switchModel === '' && $isLite) {
                    $switchModel = 'Lite';
                } elseif ($switchModel === '' && $isOled) {
                    $switchModel = 'OLED';
                } elseif ($switchModel === '' && $telemetryModel !== '') {
                    $switchModel = $telemetryModel;
                } elseif ($switchModel === '') {
                    $switchModel = 'Padrão';
                }
                $switchModel = $normalizeSwitchModel($switchModel);
                if ($serialDisplay === '' && $telemetrySerial !== '') {
                    $serialDisplay = $telemetrySerial;
                }
                $telemetryChips = [];
                if ($versionHos !== '') {
                    $telemetryChips[] = __('Sistema: :v', ['v' => $versionHos]);
                }
                if ($versionApp !== '') {
                    $telemetryChips[] = __('App NPShop: :v', ['v' => $versionApp]);
                }
                if ($telemetryCfwVersion !== '' || $telemetryCfw !== '') {
                    $telemetryChips[] = __('Atmosphere: :v', ['v' => trim($telemetryCfwVersion !== '' ? $telemetryCfwVersion : $telemetryCfw)]);
                }
                if ($installedGamesCount > 0 || $installedSavesCount > 0) {
                    $telemetryChips[] = __('Jogos: :n', ['n' => $installedGamesCount]);
                    $telemetryChips[] = __('Saves: :n', ['n' => $installedSavesCount]);
                }
                if ($telemetryReportAt) {
                    $telemetryChips[] = __('Última sincronização: :t', ['t' => Carbon::parse($telemetryReportAt)->format('d/m H:i')]);
                }
                $telemetryRegionHuman = $humanRegion($telemetryRegion);
                if ($joyConLeft === '' || $joyConRight === '') {
                    $parts = array_values(array_filter(array_map('trim', explode('/', $joyConColor))));
                    if ($joyConLeft === '' && isset($parts[0])) {
                        $joyConLeft = $parts[0];
                    }
                    if ($joyConRight === '' && isset($parts[1])) {
                        $joyConRight = $parts[1];
                    }
                    if ($joyConLeft === '' && $joyConRight !== '') {
                        $joyConLeft = $joyConRight;
                    }
                    if ($joyConRight === '' && $joyConLeft !== '') {
                        $joyConRight = $joyConLeft;
                    }
                }
                $joyConLeftParsed = $parseColor($joyConLeft);
                $joyConRightParsed = $parseColor($joyConRight);
                $joyConLeftDot = $joyConLeftParsed['hex'];
                $joyConRightDot = $joyConRightParsed['hex'];
                $joyConLeftLabel = $joyConLeftParsed['label'];
                $joyConRightLabel = $joyConRightParsed['label'];

                $leftMainParsed = $parseColor($leftControllerMain);
                $leftSubParsed = $parseColor($leftControllerSub);
                $rightMainParsed = $parseColor($rightControllerMain);
                $rightSubParsed = $parseColor($rightControllerSub);
                $proMainParsed = $parseColor($proControllerMain);
                $proSubParsed = $parseColor($proControllerSub);
                $singleMainParsed = $parseColor($singleControllerMain);
                $singleSubParsed = $parseColor($singleControllerSub);
                $shellDisplayParsed = $parseColor((string)($systemMeta['hms_display'] ?? '555555'));
                $shellMainParsed = $parseColor((string)($systemMeta['hms_main'] ?? '323232'));
                $shellSubParsed = $parseColor((string)($systemMeta['hms_sub'] ?? 'ffffff'));
                $shellBezelParsed = $parseColor((string)($systemMeta['hms_bezel'] ?? '000000'));
                $leftMainNintendoParsed = $parseColor((string)($systemMeta['lc_main'] ?? '0ab9e6'));
                $leftSubNintendoParsed = $parseColor((string)($systemMeta['lc_sub'] ?? '001e1e'));
                $rightMainNintendoParsed = $parseColor((string)($systemMeta['rc_main'] ?? 'ff3c28'));
                $rightSubNintendoParsed = $parseColor((string)($systemMeta['rc_sub'] ?? '1e0a0a'));
                $hasOfficialNintendoPalette = $telemetryProductCode !== ''
                    && trim((string)($systemMeta['hms_display'] ?? '')) !== ''
                    && trim((string)($systemMeta['hms_main'] ?? '')) !== ''
                    && trim((string)($systemMeta['hms_sub'] ?? '')) !== ''
                    && trim((string)($systemMeta['hms_bezel'] ?? '')) !== ''
                    && trim((string)($systemMeta['lc_main'] ?? '')) !== ''
                    && trim((string)($systemMeta['lc_sub'] ?? '')) !== ''
                    && trim((string)($systemMeta['rc_main'] ?? '')) !== ''
                    && trim((string)($systemMeta['rc_sub'] ?? '')) !== '';
                $paletteSignature = strtolower(implode('|', [
                    $telemetryProductCode ?: 'hac',
                    ltrim($shellDisplayParsed['hex'], '#'),
                    ltrim($shellMainParsed['hex'], '#'),
                    ltrim($shellSubParsed['hex'], '#'),
                    ltrim($shellBezelParsed['hex'], '#'),
                    ltrim($leftMainNintendoParsed['hex'], '#'),
                    ltrim($leftSubNintendoParsed['hex'], '#'),
                    ltrim($rightMainNintendoParsed['hex'], '#'),
                    ltrim($rightSubNintendoParsed['hex'], '#'),
                ]));
                $palettePresetLabel = match ($paletteSignature) {
                    'hac|555555|323232|ffffff|000000|0ab9e6|001e1e|ff3c28|1e0a0a' => __('Factory Default'),
                    'had|555555|323232|ffffff|000000|0ab9e6|001e1e|1edc00|002800' => __('Splatoon Mix'),
                    'had|555555|323232|ffffff|000000|ff3278|28001e|ff3c28|1e0a0a' => __('Splatoon Alt'),
                    default => null,
                };
                $localModelCode = $switchModel === 'Lite'
                    ? 'HDH'
                    : ($switchModel === 'OLED' ? 'HEG' : 'HAC');
                $localLeftProfile = $consoleColorProfiles[$joyConLeft] ?? $consoleColorProfiles['Neon Blue'];
                $localRightProfile = $consoleColorProfiles[$joyConRight] ?? $consoleColorProfiles['Neon Red'];
                $localShellProfile = $switchModel === 'Lite'
                    ? ($consoleColorProfiles[$joyConLeft] ?? $consoleColorProfiles['Gray'])
                    : [
                        'main' => $officialNintendoIconDefaults['hmsMain'],
                        'sub' => $officialNintendoIconDefaults['hmsSub'],
                    ];
                $officialNintendoIconUrl = $buildOfficialNintendoIconUrl([
                    'pc' => $hasOfficialNintendoPalette ? $telemetryProductCode : $localModelCode,
                    'hmsDisplay' => $hasOfficialNintendoPalette ? ltrim($shellDisplayParsed['hex'], '#') : $officialNintendoIconDefaults['hmsDisplay'],
                    'hmsMain' => $hasOfficialNintendoPalette ? ltrim($shellMainParsed['hex'], '#') : $localShellProfile['main'],
                    'hmsSub' => $hasOfficialNintendoPalette ? ltrim($shellSubParsed['hex'], '#') : $localShellProfile['sub'],
                    'hmsBezel' => $hasOfficialNintendoPalette ? ltrim($shellBezelParsed['hex'], '#') : $officialNintendoIconDefaults['hmsBezel'],
                    'lcMain' => $hasOfficialNintendoPalette ? ltrim($leftMainNintendoParsed['hex'], '#') : $localLeftProfile['main'],
                    'lcSub' => $hasOfficialNintendoPalette ? ltrim($leftSubNintendoParsed['hex'], '#') : $localLeftProfile['sub'],
                    'rcMain' => $hasOfficialNintendoPalette ? ltrim($rightMainNintendoParsed['hex'], '#') : $localRightProfile['main'],
                    'rcSub' => $hasOfficialNintendoPalette ? ltrim($rightSubNintendoParsed['hex'], '#') : $localRightProfile['sub'],
                ]);
            @endphp

            <div class="col-md-6 col-xl-4 device-card-wrapper"
                 data-device-id="{{ $deviceId }}"
                 data-status="{{ $status }}"
                 data-model="{{ strtolower($switchModel) }}"
                    data-search="{{ strtolower($name.' '.$manualConsoleName.' '.$consoleName.' '.$telemetryAccountName.' '.$telemetryBluetoothName.' '.$deviceId.' '.$platform.' '.$version.' '.$switchModel.' '.$joyConColor.' '.$joyConLeft.' '.$joyConRight.' '.$leftControllerMain.' '.$leftControllerSub.' '.$rightControllerMain.' '.$rightControllerSub.' '.$proControllerMain.' '.$proControllerSub.' '.$singleControllerMain.' '.$singleControllerSub.' '.$telemetryRegion.' '.$telemetryMode.' '.$telemetryCfw.' '.$telemetryCfwVersion.' '.$telemetryLoader.' '.$telemetryRevision.' '.$telemetrySerial.' '.$telemetryIp.' '.$telemetryBattery) }}">
                <div class="card device-card device-card-home status-{{ $status }} h-100">
                    <div class="device-card-body">
                        <div class="device-card-top">
                            <img src="{{ $officialNintendoIconUrl }}" alt="{{ $consoleName }}" class="official-console-card-image">
                            <div class="device-card-copy">
                                <div class="device-title">
                                    <h5>{{ $consoleName }}</h5>
                                    <span class="device-model-badge">{{ $switchModel }}</span>
                                </div>
                                <p class="device-subtitle mb-0">
                                    {{ $telemetryAccountName !== '' ? $telemetryAccountName : __('Nome amigável reportado pelo console') }}
                                    @if($manualConsoleName !== '' && $manualConsoleName !== $consoleName)
                                        · {{ __('Alias salvo') }}: {{ $manualConsoleName }}
                                    @endif
                                </p>
                                <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
                                    <span class="status-badge {{ $status }}">{{ __($status) }}</span>
                                </div>
                                @if(!empty($telemetryChips))
                                    <div class="device-home-chips">
                                        @foreach($telemetryChips as $chip)
                                            <span class="device-home-chip">{{ $chip }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="device-card-softline">
                            <span>{{ __('Modelo') }}: <strong>{{ $switchModel }}</strong></span>
                            <span>{{ __('Joy-Con') }}: <strong>E {{ $joyConLeftLabel }} / D {{ $joyConRightLabel }}</strong></span>
                            @if($platform)
                                <span>{{ __('Plataforma') }}: <strong>{{ $platform }}</strong></span>
                            @endif
                            @if($systemVersion !== '')
                                <span>{{ __('Sistema') }}: <strong>{{ $systemVersion }}</strong></span>
                            @elseif($version)
                                <span>{{ __('Firmware') }}: <strong>v{{ $version }}</strong></span>
                            @endif
                            @if($versionApp !== '')
                                <span>{{ __('App NPShop') }}: <strong>{{ $versionApp }}</strong></span>
                            @endif
                            @if($telemetryCfwVersion !== '' || $telemetryCfw !== '')
                                <span>{{ __('Atmosphere') }}: <strong>{{ trim($telemetryCfwVersion !== '' ? $telemetryCfwVersion : $telemetryCfw) }}</strong></span>
                            @endif
                            @if($telemetryDocked !== null)
                                <span>{{ __('Modo') }}: <strong>{{ $telemetryDocked ? __('Docked') : __('Portátil') }}</strong></span>
                            @endif
                            <span>{{ __('Última atividade') }}: <strong title="{{ $fmtDate($lastSeen) }}">{{ $humanTime($lastSeen) }}</strong></span>
                            @if($telemetryAccountName !== '')
                                <span>{{ __('Perfil') }}: <strong>{{ $telemetryAccountName }}</strong></span>
                            @endif
                            @if($palettePresetLabel)
                                <span>{{ __('Preset') }}: <strong>{{ $palettePresetLabel }}</strong></span>
                            @endif
                            <span>{{ __('Saves') }}: <strong>{{ (int) ($stats['saves'] ?? 0) }}</strong></span>
                            <span>{{ __('Jogos com save') }}: <strong>{{ (int) ($stats['titles'] ?? 0) }}</strong></span>
                            <span>{{ __('Saves instalados') }}: <strong>{{ $installedSavesCount }}</strong></span>
                            <span>{{ __('Jogos instalados') }}: <strong>{{ $installedGamesCount }}</strong></span>
                            <span>{{ __('Perfis') }}: <strong>{{ $accountsCount }}</strong></span>
                        </div>

                        @if($storageEntries->isNotEmpty())
                            <div class="device-storage-grid">
                                @foreach($storageEntries as $entry)
                                    <div class="device-storage-card">
                                        <div class="device-storage-head">
                                            <span>{{ $entry['mount_label'] }}</span>
                                            <strong>
                                                @if($entry['used_display'] && $entry['total_display'])
                                                    {{ $entry['used_display'] }} / {{ $entry['total_display'] }}
                                                @elseif($entry['total_display'])
                                                    {{ $entry['total_display'] }}
                                                @elseif($entry['free_display'])
                                                    {{ __('Livre: :v', ['v' => $entry['free_display']]) }}
                                                @else
                                                    —
                                                @endif
                                            </strong>
                                        </div>
                                        @if(is_numeric($entry['progress']))
                                            <div class="device-storage-track">
                                                <div class="device-storage-fill" style="width: {{ max(0, min(100, (int) $entry['progress'])) }}%"></div>
                                            </div>
                                        @endif
                                        <div class="device-storage-meta">
                                            @if(is_numeric($entry['progress']))
                                                {{ (int) $entry['progress'] }}% {{ __('utilizado') }}
                                            @elseif($entry['free_display'])
                                                {{ __('Espaço livre: :v', ['v' => $entry['free_display']]) }}
                                            @else
                                                {{ __('Sem detalhes de ocupação') }}
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if($accountsPreview->isNotEmpty())
                            <div class="console-accounts">
                                @foreach($accountsPreview as $account)
                                    <div class="console-account">
                                        <img src="{{ $account['avatar'] ?: asset('storage/upload/profile/avatar.png') }}"
                                             alt="{{ $account['name'] }}"
                                             class="console-account-avatar">
                                        <span class="console-account-name">{{ $account['name'] }}</span>
                                    </div>
                                @endforeach
                                @if($accountsCount > $accountsPreview->count())
                                    <span class="console-account-more">+{{ $accountsCount - $accountsPreview->count() }} {{ __('perfis') }}</span>
                                @endif
                            </div>
                        @endif

                        @if($isPremiumDonor && $installedGamesForDelete->isNotEmpty())
                            <div class="device-installed-games">
                                <div class="device-installed-games-head">
                                    <strong>{{ __('Jogos instalados') }}</strong>
                                    <div class="d-flex align-items-center gap-2">
                                        <small class="text-muted">{{ $installedGamesForDelete->count() }}</small>
                                        @unless($isPremiumDonor)
                                            <small class="text-muted">{{ __('Somente visualização') }}</small>
                                        @endunless
                                    </div>
                                </div>
                                @if($installedGamesForDelete->isNotEmpty())
                                    @if($isPremiumDonor)
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <button type="button" class="btn btn-sm btn-outline-secondary js-delete-select-all-btn"
                                                    data-device-id="{{ $deviceId }}">{{ __('Selecionar todos') }}</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary js-delete-clear-btn"
                                                    data-device-id="{{ $deviceId }}">{{ __('Limpar') }}</button>
                                            <button type="button" class="btn btn-sm btn-danger ms-auto js-mark-delete-btn"
                                                    data-device-id="{{ $deviceId }}"
                                                    data-delete-mode="all">
                                                {{ __('Marcar para exclusão') }}
                                            </button>
                                        </div>
                                    @endif
                                    <div class="device-installed-games-list" data-installed-games-list data-device-id="{{ $deviceId }}">
                                        @foreach($installedGamesForDelete as $game)
                                            <div class="device-installed-game-item">
                                                @if($isPremiumDonor)
                                                    <input type="checkbox"
                                                           class="form-check-input device-installed-game-check js-delete-title-check"
                                                           data-device-id="{{ $deviceId }}"
                                                           value="{{ $game['title_id'] }}">
                                                @else
                                                    <span class="device-installed-game-check" aria-hidden="true"></span>
                                                @endif
                                                <img src="{{ $game['icon'] }}"
                                                     alt="{{ $game['title'] }}"
                                                     class="device-installed-game-thumb"
                                                     onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';"
                                                     loading="lazy">
                                                <span class="device-installed-game-copy">
                                                    <strong title="{{ $game['title'] }}">{{ $game['title'] }}</strong>
                                                    <span class="device-installed-game-subline">
                                                        <span>{{ $game['title_id'] }}</span>
                                                        @if($game['version'] !== '')
                                                            <span>{{ __('Versão') }} {{ $game['version'] }}</span>
                                                        @endif
                                                    </span>
                                                </span>
                                                <span class="device-installed-game-meta">
                                                    @if($game['size_human'])
                                                        <span class="device-installed-game-size">{{ $game['size_human'] }}</span>
                                                    @endif
                                                    <small>{{ __('Instalado') }}</small>
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                    @unless($isPremiumDonor)
                                        <small class="text-muted d-block mt-2">{{ __('A exclusão pelo site continua disponível apenas para usuários Premium.') }}</small>
                                    @endunless
                                @else
                                    <small class="text-muted">{{ __('Sem jogos instalados no último report deste console.') }}</small>
                                @endif
                            </div>
                        @endif

                        {{-- Aviso de Inatividade --}}
                        @if($isStale)
                            <div class="stale-warning mb-3">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                {{ __('Sem atividade há') }} {{ $staleDays }} {{ __('dias') }}
                            </div>
                        @endif

                        {{-- Ações --}}
                        <div class="device-actions">
                            <a href="{{ route('devices.edit-profile', $id) }}"
                               class="btn btn-outline-primary flex-fill">
                                <i class="fas fa-pen me-1"></i>{{ __('Editar perfil') }}
                            </a>
                            <form method="POST"
                                  action="{{ route('devices.destroy', $id) }}"
                                  class="flex-fill"
                                  onsubmit="return confirm('{{ __('Tem certeza que deseja excluir este console?') }}');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger w-100">
                                    <i class="fas fa-trash-alt me-1"></i>{{ __('Excluir console') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle me-2"></i>
                    {{ __('Nenhum console autorizado ainda. Clique em "Adicionar Console" para começar!') }}
                </div>
            </div>
        @endforelse
        </div>

        <div id="devicesEmptyState" class="empty-devices-state">
            <i class="fas fa-satellite-dish"></i>
            <h3 class="h5 fw-bold mb-2">{{ __('Nenhum console corresponde aos filtros atuais.') }}</h3>
            <p class="text-muted mb-0">{{ __('A estrutura já está pronta para nomes amigáveis, cores de Joy-Con e mais sinais do homebrew. Ajuste a busca ou altere os filtros para voltar à frota completa.') }}</p>
        </div>
    </div>

    {{-- Paginação --}}
    @if($items->hasPages())
        <div class="mt-4">
            {{ $items->links() }}
        </div>
    @endif

@endsection

@push('script-page')
    <script>
        (function () {
            const installQueueDeleteEndpoint = @json(route('consoles.sysmodule.install.queue.delete'));

            function notifyError(message) {
                if (window.toastr && typeof window.toastr.error === 'function') {
                    window.toastr.error(message);
                    return;
                }
                console.error(message);
            }

            function escapeHtml(value) {
                return String(value || '')
                    .replaceAll('&', '&amp;')
                    .replaceAll('<', '&lt;')
                    .replaceAll('>', '&gt;')
                    .replaceAll('"', '&quot;')
                    .replaceAll("'", '&#039;');
            }
            function getCsrfToken() {
                const meta = document.querySelector('meta[name="csrf-token"]');
                return meta ? String(meta.getAttribute('content') || '') : '';
            }

            function normalizeDeviceId(value) {
                return String(value || '').trim().toUpperCase();
            }

            function getDeleteChecks(deviceId) {
                const expected = normalizeDeviceId(deviceId);
                return Array.from(document.querySelectorAll('.js-delete-title-check')).filter(function (el) {
                    return normalizeDeviceId(el.getAttribute('data-device-id')) === expected;
                });
            }

            function getSelectedDeleteTitles(deviceId) {
                return getDeleteChecks(deviceId)
                    .filter(function (el) { return Boolean(el.checked); })
                    .map(function (el) { return normalizeDeviceId(el.value); })
                    .filter(function (value) { return /^[A-F0-9]{16}$/.test(value); });
            }

            document.addEventListener('click', async function (event) {
                const selectAllButton = event.target.closest('.js-delete-select-all-btn');
                if (selectAllButton) {
                    const deviceId = normalizeDeviceId(selectAllButton.getAttribute('data-device-id'));
                    getDeleteChecks(deviceId).forEach(function (el) { el.checked = true; });
                    return;
                }

                const clearSelectButton = event.target.closest('.js-delete-clear-btn');
                if (clearSelectButton) {
                    const deviceId = normalizeDeviceId(clearSelectButton.getAttribute('data-device-id'));
                    getDeleteChecks(deviceId).forEach(function (el) { el.checked = false; });
                    return;
                }

                const markDeleteButton = event.target.closest('.js-mark-delete-btn');
                if (markDeleteButton) {
                    const deviceId = normalizeDeviceId(markDeleteButton.getAttribute('data-device-id'));
                    const deleteMode = String(markDeleteButton.getAttribute('data-delete-mode') || 'all').trim() || 'all';
                    const selectedTitleIds = getSelectedDeleteTitles(deviceId);

                    if (deviceId === '' || selectedTitleIds.length === 0) {
                        notifyError(@json(__('Selecione ao menos um jogo instalado para marcar exclusão.')));
                        return;
                    }

                    let confirmedDelete = false;
                    if (window.Swal && typeof window.Swal.fire === 'function') {
                        const result = await window.Swal.fire({
                            title: @json(__('Confirmar exclusão')),
                            html: `${@json(__('Você está marcando'))} <strong>${selectedTitleIds.length}</strong> ${@json(__('título(s) para exclusão no console'))} <strong>${deviceId}</strong>.<br><br>${@json(__('Digite EXCLUIR para confirmar.'))}`,
                            icon: 'warning',
                            input: 'text',
                            inputPlaceholder: 'EXCLUIR',
                            showCancelButton: true,
                            confirmButtonText: @json(__('Marcar exclusão')),
                            cancelButtonText: @json(__('Cancelar')),
                            confirmButtonColor: '#b91c1c',
                            preConfirm: function (value) {
                                if (String(value || '').trim().toUpperCase() !== 'EXCLUIR') {
                                    window.Swal.showValidationMessage(@json(__('Confirmação inválida. Digite EXCLUIR.')));
                                    return false;
                                }
                                return true;
                            },
                        });
                        confirmedDelete = Boolean(result && result.isConfirmed);
                    } else {
                        confirmedDelete = window.confirm(@json(__('Deseja marcar os títulos selecionados para exclusão?')));
                    }

                    if (!confirmedDelete) {
                        return;
                    }

                    const csrfToken = getCsrfToken();
                    markDeleteButton.disabled = true;
                    try {
                        const response = await fetch(installQueueDeleteEndpoint, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify({
                                device_id: deviceId,
                                title_ids: selectedTitleIds,
                                delete_mode: deleteMode,
                            }),
                        });

                        const payload = await response.json().catch(function () { return null; });
                        if (!response.ok || !payload || payload.ok !== true) {
                            notifyError(payload && payload.message ? payload.message : @json(__('Não foi possível marcar exclusão agora.')));
                            return;
                        }

                        const createdCount = Array.isArray(payload.created) ? payload.created.length : 0;
                        const skippedCount = Array.isArray(payload.skipped) ? payload.skipped.length : 0;
                        if (window.toastr && typeof window.toastr.success === 'function') {
                            const createdLabel = @json(__('item(ns) marcado(s) para exclusão'));
                            const skippedLabel = @json(__('já estavam pendentes'));
                            const message = `${createdCount} ${createdLabel}${skippedCount > 0 ? ` · ${skippedCount} ${skippedLabel}` : ''}.`;
                            window.toastr.success(message);
                        }

                        getDeleteChecks(deviceId).forEach(function (el) { el.checked = false; });
                    } catch (_) {
                        notifyError(@json(__('Não foi possível marcar exclusão agora.')));
                    } finally {
                        markDeleteButton.disabled = false;
                    }
                    return;
                }
            });

            // Busca + Filtro
            function applyFilters() {
                const q = (document.getElementById('deviceSearch').value || '').trim().toLowerCase();
                const emptyState = document.getElementById('devicesEmptyState');
                let visibleCount = 0;

                document.querySelectorAll('#devicesGrid .device-card-wrapper').forEach(function (el) {
                    const hay = el.getAttribute('data-search') || '';
                    const matchQ = !q || hay.indexOf(q) !== -1;
                    const show = matchQ;

                    el.style.display = show ? '' : 'none';
                    if (show) visibleCount++;
                });

                // Atualizar contador
                const counter = document.getElementById('deviceCount');
                if (counter) counter.textContent = visibleCount;
                if (emptyState) emptyState.classList.toggle('is-visible', visibleCount === 0);
            }

            const search = document.getElementById('deviceSearch');
            if (search) search.addEventListener('input', applyFilters);

            // Copiar para área de transferência
            document.querySelectorAll('.copy-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const text = btn.getAttribute('data-copy') || '';
                    if (!text) return;

                    navigator.clipboard?.writeText(text).then(function () {
                        const icon = btn.querySelector('i');
                        const prevClass = icon.className;
                        icon.className = 'fas fa-check';
                        setTimeout(() => icon.className = prevClass, 1200);
                    }).catch(function () {
                        // Fallback
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    });
                });
            });

            // Init
            applyFilters();

        })();
    </script>
@endpush
