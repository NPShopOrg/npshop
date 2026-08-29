@php
    $rawConsole = strtolower(trim((string)($console ?? 'switch')));
    $label = trim((string)($label ?? $console ?? 'Switch'));
    $showText = isset($showText) ? (bool)$showText : true;
    // logoOnly: quando o ícone é um logo-wordmark (já contém o nome do console),
    // esconde o label pra não repetir o texto. Consoles sem wordmark (fallback
    // de símbolo) continuam mostrando o nome.
    $logoOnly = isset($logoOnly) ? (bool)$logoOnly : false;
    // preferSymbol: usa o ícone-SÍMBOLO (<i>) em vez do logo-wordmark (que
    // contém o nome do console). Bom pra chips/pills onde o nome já vai no label
    // — evita o "texto no ícone" repetido e o wordmark branco some no fundo claro.
    $preferSymbol = isset($preferSymbol) ? (bool)$preferSymbol : false;
    $class = trim((string)($class ?? ''));
    $normalized = preg_replace('/[^a-z0-9]+/', '', $rawConsole);
    $monoBase = 'assets/console-icons/monochrome/';
    $retroBase = 'assets/console-icons/retro/';

    $iconImageMap = [
        'switch' => $monoBase . 'nintendo_switch.svg',
        'atari2600' => $monoBase . 'atari_2600.svg',
        'atari7800' => $monoBase . 'atari_7800.svg',
        'atarijaguar' => $monoBase . 'atari_jaguar_alt.svg',
        'commodore64' => $monoBase . 'commodore_64_alt.svg',
        'dreamcast' => $monoBase . 'sega_dreamcast.svg',
        'gameboy' => $monoBase . 'nintendo_gameboy.svg',
        'gameboyadvance' => $monoBase . 'nintendo_gameboy_advance.svg',
        'gameboycolor' => $monoBase . 'nintendo_gameboy_color.svg',
        'mastersystem' => $monoBase . 'sega_master_system.svg',
        'neogeo' => $monoBase . 'snk_neogeo_circle.svg',
        'nes' => $monoBase . 'nintendo_nes_alt.svg',
        'nintendo3ds' => $monoBase . 'nintendo_3ds.svg',
        'nintendo64' => $monoBase . 'nintendo_64.svg',
        'n64' => $monoBase . 'nintendo_64.svg',
        'nintendods' => $monoBase . 'nintendo_ds.svg',
        'playstation' => $monoBase . 'playstation_flat.svg',
        'playstationmini' => $monoBase . 'playstation_minis.svg',
        'playstationportable' => $monoBase . 'playstation_psp_minis.svg',
        'psp' => $monoBase . 'playstation_psp_minis.svg',
        'sega32x' => $monoBase . 'sega_32x.svg',
        'segacd' => $monoBase . 'sega_cd.svg',
        'sg1000' => $monoBase . 'sega_sg1000_flat.svg',
        'sgg' => $monoBase . 'sega_gamegear.svg',
        'snes' => $monoBase . 'nintendo_snes.svg',
        'supernintendo' => $monoBase . 'nintendo_snes.svg',
        'turbografx16' => $monoBase . 'nec_turbografx16.svg',
        'turbographx16' => $monoBase . 'nec_turbografx16.svg',
    ];

    $iconMap = [
        'todos' => 'bi bi-collection-fill',
        'all' => 'bi bi-collection-fill',
        'switch' => 'fab fa-nintendo-switch',
        'atari2600' => 'bi bi-joystick',
        'atari7800' => 'bi bi-joystick',
        'atarijaguar' => 'bi bi-joystick',
        'commodore64' => 'fas fa-keyboard',
        'dreamcast' => 'bi bi-disc',
        'gameboy' => 'fas fa-mobile-alt',
        'gameboyadvance' => 'fas fa-mobile-alt',
        'gameboycolor' => 'fas fa-mobile-alt',
        'mastersystem' => 'fas fa-gamepad',
        'neogeo' => 'bi bi-cpu',
        'nes' => 'fas fa-tv',
        'nintendo3ds' => 'fas fa-cube',
        'nintendo64' => 'bi bi-badge-3d',
        'n64' => 'bi bi-badge-3d',
        'nintendods' => 'fas fa-tablet-alt',
        'playstation' => 'fab fa-playstation',
        'playstationmini' => 'fab fa-playstation',
        'playstationportable' => 'fab fa-playstation',
        'psp' => 'fab fa-playstation',
        'sega32x' => 'fas fa-microchip',
        'segacd' => 'bi bi-disc-fill',
        'sg1000' => 'fas fa-calculator',
        'sgg' => 'fas fa-mobile-alt',
        'snes' => 'fas fa-gamepad',
        'supernintendo' => 'fas fa-gamepad',
        'turbografx16' => 'fas fa-rocket',
        'turbographx16' => 'fas fa-rocket',
    ];

    $iconImage = $iconImageMap[$normalized] ?? null;
    if (!$iconImage) {
        if (str_contains($rawConsole, 'switch')) $iconImage = $monoBase . 'nintendo_switch.svg';
        elseif (str_contains($rawConsole, 'atari') && str_contains($rawConsole, '2600')) $iconImage = $monoBase . 'atari_2600.svg';
        elseif (str_contains($rawConsole, 'atari') && str_contains($rawConsole, '7800')) $iconImage = $monoBase . 'atari_7800.svg';
        elseif (str_contains($rawConsole, 'atari') && str_contains($rawConsole, 'jaguar')) $iconImage = $monoBase . 'atari_jaguar_alt.svg';
        elseif (str_contains($rawConsole, 'dreamcast')) $iconImage = $monoBase . 'sega_dreamcast.svg';
        elseif (str_contains($rawConsole, 'neo geo')) $iconImage = $monoBase . 'snk_neogeo_circle.svg';
        elseif (str_contains($rawConsole, 'nintendo 64') || str_contains($rawConsole, 'n64')) $iconImage = $monoBase . 'nintendo_64.svg';
        elseif (str_contains($rawConsole, 'sega cd')) $iconImage = $monoBase . 'sega_cd.svg';
        elseif (str_contains($rawConsole, 'sega 32x') || str_contains($rawConsole, '32x')) $iconImage = $monoBase . 'sega_32x.svg';
        elseif (str_contains($rawConsole, 'sg-1000') || str_contains($rawConsole, 'sg1000')) $iconImage = $monoBase . 'sega_sg1000_flat.svg';
        elseif (str_contains($rawConsole, 'game gear') || str_contains($rawConsole, 'sgg')) $iconImage = $monoBase . 'sega_gamegear.svg';
        elseif (str_contains($rawConsole, 'snes') || str_contains($rawConsole, 'super nintendo')) $iconImage = $monoBase . 'nintendo_snes.svg';
        elseif (str_contains($rawConsole, 'tg16') || str_contains($rawConsole, 'turbografx') || str_contains($rawConsole, 'turbographx')) $iconImage = $monoBase . 'nec_turbografx16.svg';
        elseif (str_contains($rawConsole, 'nintendo ds')) $iconImage = $monoBase . 'nintendo_ds.svg';
        elseif (str_contains($rawConsole, 'nintendo 3ds')) $iconImage = $monoBase . 'nintendo_3ds.svg';
        elseif (str_contains($rawConsole, 'game boy advance')) $iconImage = $monoBase . 'nintendo_gameboy_advance.svg';
        elseif (str_contains($rawConsole, 'game boy color')) $iconImage = $monoBase . 'nintendo_gameboy_color.svg';
        elseif (str_contains($rawConsole, 'game boy')) $iconImage = $monoBase . 'nintendo_gameboy.svg';
        elseif (str_contains($rawConsole, 'commodore 64')) $iconImage = $monoBase . 'commodore_64_alt.svg';
        elseif (str_contains($rawConsole, 'master system')) $iconImage = $monoBase . 'sega_master_system.svg';
        elseif (str_contains($rawConsole, 'psp')) $iconImage = $monoBase . 'playstation_psp_minis.svg';
        elseif (str_contains($rawConsole, 'playstation mini')) $iconImage = $monoBase . 'playstation_minis.svg';
        elseif (str_contains($rawConsole, 'playstation')) $iconImage = $monoBase . 'playstation_flat.svg';
        elseif (str_contains($rawConsole, 'todos') || str_contains($rawConsole, 'all')) $iconImage = null;
        elseif (str_contains($rawConsole, 'retro')) $iconImage = $retroBase . 'PCE.png';
    }

    $iconClass = match (true) {
        isset($iconMap[$normalized]) => $iconMap[$normalized],

        str_contains($rawConsole, 'atari') && str_contains($rawConsole, '2600') => 'bi bi-joystick',
        str_contains($rawConsole, 'atari') && str_contains($rawConsole, '7800') => 'bi bi-joystick',
        str_contains($rawConsole, 'atari') && str_contains($rawConsole, 'jaguar') => 'bi bi-joystick',
        str_contains($rawConsole, 'dreamcast') => 'bi bi-disc',
        str_contains($rawConsole, 'neo geo') => 'bi bi-cpu',
        str_contains($rawConsole, 'nintendo 64'),
        str_contains($rawConsole, 'n64') => 'bi bi-badge-3d',
        str_contains($rawConsole, 'sega cd') => 'bi bi-disc-fill',
        str_contains($rawConsole, 'todos'),
        str_contains($rawConsole, 'all') => 'bi bi-collection-fill',

        str_contains($rawConsole, 'playstation'),
        str_starts_with($rawConsole, 'ps') => 'fab fa-playstation',

        str_contains($rawConsole, 'xbox') => 'fab fa-xbox',

        str_contains($rawConsole, 'steam'),
        str_contains($rawConsole, 'pc'),
        str_contains($rawConsole, 'windows') => 'fas fa-desktop',

        str_contains($rawConsole, 'android') => 'fab fa-android',

        str_contains($rawConsole, 'ios'),
        str_contains($rawConsole, 'iphone'),
        str_contains($rawConsole, 'ipad') => 'fab fa-apple',

        str_contains($rawConsole, 'retro'),
        str_contains($rawConsole, 'arcade') => 'fas fa-compact-disc',

        default => 'fas fa-gamepad',
    };
@endphp

@php
    // preferSymbol: descarta o logo-wordmark (que embute o nome) e usa um
    // ícone-símbolo. IMPORTANTE: nas telas de Biblioteca só o Bootstrap Icons
    // (bi) está carregado — Font Awesome (fab/fas) NÃO — então aqui forçamos um
    // mapa 100% "bi" pra o símbolo aparecer sempre.
    if ($preferSymbol) {
        $iconImage = null;
        $iconClass = match (true) {
            str_contains($rawConsole, 'todos'), str_contains($rawConsole, 'all') => 'bi bi-collection-fill',
            str_contains($rawConsole, 'atari') => 'bi bi-joystick',
            str_contains($rawConsole, 'dreamcast'),
            str_contains($rawConsole, 'sega cd'),
            str_contains($rawConsole, 'segacd'),
            str_contains($rawConsole, '32x'),
            str_contains($rawConsole, 'playstation'),
            str_contains($rawConsole, 'psp') => 'bi bi-disc',
            str_contains($rawConsole, 'neo geo'), str_contains($rawConsole, 'neogeo') => 'bi bi-cpu',
            str_contains($rawConsole, 'commodore') => 'bi bi-keyboard',
            default => 'bi bi-controller',
        };
    }
    $isSvgIcon = is_string($iconImage ?? null) && str_ends_with(strtolower($iconImage), '.svg');
@endphp

<span class="d-inline-flex align-items-center gap-1 {{ $class }}">
    @if($iconImage)
        <img
            src="{{ asset($iconImage) }}"
            alt=""
            aria-hidden="true"
            class="{{ $isSvgIcon ? 'console-platform-icon console-platform-icon--svg' : 'console-platform-icon' }}"
            style="width:5.4em;height:5.4em;object-fit:contain;"
        >
    @else
        <i class="{{ $iconClass }}" aria-hidden="true"></i>
    @endif
    @if($showText && !($logoOnly && $iconImage))
        <span>{{ $label }}</span>
    @endif
</span>
