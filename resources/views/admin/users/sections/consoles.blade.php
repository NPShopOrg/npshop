<div class="tab-pane fade show active p-4 {{ $canUserOpsManage ? '' : 'admin-readonly' }}" id="consoles" role="tabpanel">
    @php
        use Illuminate\Support\Carbon;

        $consoleStatesByDevice = $consoleStatesByDevice ?? collect();

        $humanTime = function ($dt) {
            if (!$dt) {
                return '—';
            }

            return Carbon::parse($dt)->diffForHumans();
        };

        $fmtDate = function ($dt) {
            if (!$dt) {
                return '—';
            }

            return Carbon::parse($dt)->format('d/m/Y H:i');
        };

        $fmtBytes = function ($bytes, $precision = 1) {
            if (!is_numeric($bytes) || (float) $bytes <= 0) {
                return '0 B';
            }

            $base = log((float) $bytes) / log(1024);
            $suffixes = ['B', 'KB', 'MB', 'GB', 'TB'];
            $i = (int) floor($base);

            return round(pow(1024, $base - $i), $precision) . ' ' . ($suffixes[$i] ?? 'TB');
        };

        $storageMountLabel = function (array $storage): string {
            $mountRaw = trim((string) ($storage['mount'] ?? ''));
            $mount = strtoupper($mountRaw);
            if (str_starts_with($mount, 'USER')) {
                return __('Memória interna');
            }
            if (str_starts_with($mount, 'SDMC')) {
                return __('Cartão SD');
            }
            if ($mountRaw !== '') {
                return __('Armazenamento') . ' (' . $mountRaw . ')';
            }

            return __('Armazenamento');
        };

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
    @endphp

    <style>
        #consoles .device-card {
            position: relative;
            height: 100%;
            overflow: hidden;
            border-radius: 26px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.97) 0%, rgba(248, 250, 252, 0.98) 100%);
            box-shadow: 0 18px 38px rgba(15, 23, 42, 0.1);
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        }

        #consoles .device-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 28px 48px rgba(15, 23, 42, 0.16);
        }

        #consoles .device-card::before {
            content: '';
            position: absolute;
            inset: 0 auto auto 0;
            width: 100%;
            height: 6px;
            background: linear-gradient(90deg, var(--card-accent, #e60012) 0%, rgba(255, 255, 255, 0.92) 100%);
        }

        #consoles .device-card.status-active,
        #consoles .device-card.status-approved,
        #consoles .device-card.status-enabled,
        #consoles .device-card.status-ok {
            --card-accent: #20c997;
        }

        #consoles .device-card.status-pending {
            --card-accent: #ff9f1c;
        }

        #consoles .device-card.status-denied,
        #consoles .device-card.status-disabled,
        #consoles .device-card.status-revoked {
            --card-accent: #94a3b8;
        }

        #consoles .device-card-body {
            position: relative;
            padding: 1.15rem;
        }

        #consoles .device-card-top {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        #consoles .official-console-card-image {
            width: 128px;
            height: auto;
            display: block;
            flex-shrink: 0;
            filter: drop-shadow(0 10px 18px rgba(15, 23, 42, 0.18));
        }

        #consoles .device-card-copy {
            min-width: 0;
            flex: 1 1 auto;
        }

        #consoles .device-title {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.55rem;
            margin-bottom: 0.45rem;
        }

        #consoles .device-title h5 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 900;
            letter-spacing: -0.03em;
            color: #0f172a;
        }

        #consoles .device-model-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.34rem 0.68rem;
            border-radius: 999px;
            background: rgba(230, 0, 18, 0.08);
            color: #9f1239;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        #consoles .device-subtitle {
            color: #475569;
            font-size: 0.86rem;
            line-height: 1.4;
            margin-bottom: 0.45rem;
            word-break: break-word;
        }

        #consoles .status-badge {
            padding: 0.42rem 0.88rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            background: rgba(148, 163, 184, 0.18);
            color: #475569;
        }

        #consoles .status-badge.active,
        #consoles .status-badge.approved,
        #consoles .status-badge.enabled,
        #consoles .status-badge.ok {
            background: rgba(32, 201, 151, 0.14);
            color: #047857;
        }

        #consoles .status-badge.pending {
            background: rgba(255, 159, 28, 0.14);
            color: #b45309;
        }

        #consoles .status-badge.denied,
        #consoles .status-badge.disabled,
        #consoles .status-badge.revoked {
            background: rgba(148, 163, 184, 0.18);
            color: #475569;
        }

        #consoles .device-card-softline {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem 0.85rem;
            align-items: center;
            color: #64748b;
            font-size: 0.8rem;
            margin-bottom: 0.9rem;
        }

        #consoles .device-card-softline strong {
            color: #0f172a;
            font-weight: 800;
        }

        #consoles .device-storage-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 0.58rem;
            margin-top: 0.74rem;
            margin-bottom: 0.8rem;
        }

        #consoles .device-storage-card {
            padding: 0.62rem 0.72rem;
            border-radius: 12px;
            border: 1px solid #e2eaf5;
            background: #fff;
        }

        #consoles .device-storage-head {
            display: flex;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.35rem;
        }

        #consoles .device-storage-head span {
            color: #475467;
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        #consoles .device-storage-head strong {
            color: #0f172a;
            font-size: 0.82rem;
            font-weight: 800;
        }

        #consoles .device-storage-track {
            height: 8px;
            border-radius: 999px;
            background: #e8eef8;
            overflow: hidden;
        }

        #consoles .device-storage-fill {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #2563eb 0%, #0ea5e9 100%);
        }

        #consoles .device-storage-meta {
            margin-top: 0.32rem;
            color: #667085;
            font-size: 0.76rem;
        }

        #consoles .device-accounts-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 0.8rem;
        }

        #consoles .device-account-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.42rem;
            max-width: 100%;
            padding: 0.3rem 0.58rem 0.3rem 0.3rem;
            border-radius: 999px;
            border: 1px solid #dbe4f1;
            background: #fff;
        }

        #consoles .device-account-avatar {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid #e5e7eb;
            background: #eef2f7;
        }

        #consoles .device-account-name {
            color: #334155;
            font-size: 0.78rem;
            font-weight: 700;
            max-width: 16ch;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        #consoles .device-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
        }

        #consoles .device-actions .btn,
        #consoles .device-actions form {
            flex: 1 1 170px;
        }
    </style>

    @if(($user->consoles_count ?? $user->consoles->count()) > ($previewLimit ?? 100))
        <div class="alert alert-warning py-2">{{ __('Exibindo apenas os registros mais recentes nesta tela.') }}</div>
    @endif

    <div class="row g-4" id="adminDevicesGrid">
        @forelse($user->consoles as $console)
            @php
                $consoleKey = strtoupper(trim((string) $console->device_id));
                $consoleState = $consoleKey !== '' ? ($consoleStatesByDevice[$consoleKey] ?? []) : [];
                $systemMeta = is_array($consoleState['system_metadata'] ?? null) ? $consoleState['system_metadata'] : [];

                $status = strtolower((string) ($console->status ?: 'desconhecido'));
                $switchModel = trim((string) ($console->switch_model ?? ''));
                if ($switchModel === '') {
                    $switchModel = trim((string) ($systemMeta['model'] ?? 'Padrão'));
                }
                $switchModel = $normalizeSwitchModel($switchModel);

                $consoleName = trim((string) ($console->dashboard_name ?? $console->console_name ?? ''));
                if ($consoleName === '') {
                    $consoleName = trim((string) ($systemMeta['console_name'] ?? 'Nintendo Switch'));
                }
                if ($consoleName === '') {
                    $consoleName = 'Nintendo Switch';
                }

                $manualConsoleName = trim((string) ($console->console_name ?? ''));
                $telemetryAccountName = trim((string) ($systemMeta['account_display_name'] ?? ''));

                $joyConLeft = trim((string) ($console->joycon_left_color ?? ''));
                $joyConRight = trim((string) ($console->joycon_right_color ?? ''));
                if ($joyConLeft === '' && $joyConRight !== '') {
                    $joyConLeft = $joyConRight;
                }
                if ($joyConRight === '' && $joyConLeft !== '') {
                    $joyConRight = $joyConLeft;
                }
                if ($joyConLeft === '' && $joyConRight === '') {
                    $joyConLeft = 'A definir';
                    $joyConRight = 'A definir';
                }

                $lastSeen = $console->telemetry_last_seen_at
                    ?? ($consoleState['last_seen_at'] ?? null)
                    ?? $console->updated_at
                    ?? $console->created_at;

                $installedGames = is_array($consoleState['installed_games'] ?? null) ? $consoleState['installed_games'] : [];
                $installedSaves = is_array($consoleState['installed_saves'] ?? null) ? $consoleState['installed_saves'] : [];
                $accounts = is_array($consoleState['accounts'] ?? null) ? $consoleState['accounts'] : [];

                $stats = $consoleKey !== '' ? ($consoleSaveStats[$consoleKey] ?? null) : null;
                $savesCount = (int) ($stats->saves_count ?? $console->telemetry_saves_count ?? count($installedSaves));
                $gamesCount = (int) ($console->telemetry_games_count ?? count($installedGames));
                $installedSavesCount = (int) ($console->telemetry_saves_count ?? count($installedSaves));
                $installedGamesCount = (int) ($console->telemetry_games_count ?? count($installedGames));
                $accountsCount = (int) ($console->telemetry_accounts_count ?? ($systemMeta['accounts_count'] ?? count($accounts)));
                $systemVersion = trim((string) ($console->telemetry_version_hos ?? ''));
                $appVersion = trim((string) ($console->telemetry_version_app ?? ''));
                $cfwVersion = trim((string) ($console->telemetry_version_cfw ?? ''));
                $cfwBuild = trim((string) ($console->telemetry_version_cfw_build ?? ''));
                $platform = trim((string) ($systemMeta['platform'] ?? __('Desconhecido')));

                $storageEntries = collect($console->telemetry_storage_entries ?? [])
                    ->filter(fn ($entry) => is_array($entry))
                    ->map(function ($entry) use ($storageMountLabel, $fmtBytes) {
                        $used = isset($entry['used_bytes']) ? (int) $entry['used_bytes'] : null;
                        $free = isset($entry['free_bytes']) ? (int) $entry['free_bytes'] : (isset($entry['available_bytes']) ? (int) $entry['available_bytes'] : null);
                        $total = isset($entry['total_bytes']) ? (int) $entry['total_bytes'] : null;
                        $progress = isset($entry['progress']) && is_numeric($entry['progress']) ? (int) $entry['progress'] : null;

                        return [
                            'mount_label' => $storageMountLabel((array) $entry),
                            'used_display' => is_numeric($used) && $used >= 0 ? $fmtBytes((float) $used) : null,
                            'free_display' => is_numeric($free) && $free >= 0 ? $fmtBytes((float) $free) : null,
                            'total_display' => is_numeric($total) && $total > 0 ? $fmtBytes((float) $total) : null,
                            'progress' => $progress,
                        ];
                    })
                    ->take(2)
                    ->values();

                if ($storageEntries->isEmpty()) {
                    $storageEntries = collect(is_array($consoleState['storage_stats'] ?? null) ? $consoleState['storage_stats'] : [])
                        ->filter(function ($entry) {
                            return is_array($entry) && (
                                isset($entry['used_bytes']) || isset($entry['free_bytes']) || isset($entry['available_bytes']) || isset($entry['total_bytes'])
                            );
                        })
                        ->map(function ($entry) use ($storageMountLabel, $fmtBytes) {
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
                                'mount_label' => $storageMountLabel((array) $entry),
                                'used_display' => is_numeric($used) && $used >= 0 ? $fmtBytes((float) $used) : null,
                                'free_display' => is_numeric($free) && $free >= 0 ? $fmtBytes((float) $free) : null,
                                'total_display' => is_numeric($total) && $total > 0 ? $fmtBytes((float) $total) : null,
                                'progress' => $progress,
                            ];
                        })
                        ->take(2)
                        ->values();
                }

                $accountsPreview = collect($console->telemetry_accounts_preview ?? [])
                    ->filter(fn ($account) => is_array($account))
                    ->take(3)
                    ->values();

                if ($accountsPreview->isEmpty()) {
                    $accountsPreview = collect($accounts)
                        ->filter(fn ($account) => is_array($account))
                        ->map(function ($account) {
                            $name = trim((string) ($account['nickname'] ?? ''));
                            $uid = trim((string) ($account['account_uid'] ?? ''));
                            $avatarRaw = trim((string) ($account['profile_image_jpeg_b64'] ?? ''));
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
                        })
                        ->take(3)
                        ->values();
                }

                $officialNintendoIconUrl = trim((string) ($console->dashboard_icon ?? ''));
                if ($officialNintendoIconUrl === '') {
                    $officialNintendoIconUrl = 'https://wb.lp1.chameleon.srv.nintendo.net/img?pc=HAC&size=m&hmsDisplay=555555&hmsMain=323232&hmsSub=ffffff&hmsBezel=000000&lcMain=0ab9e6&lcSub=001e1e&rcMain=ff3c28&rcSub=1e0a0a';
                }

                $searchBlob = strtolower(implode(' ', [
                    $consoleName,
                    $manualConsoleName,
                    $telemetryAccountName,
                    $console->device_id,
                    $console->serial,
                    $platform,
                    $switchModel,
                    $joyConLeft,
                    $joyConRight,
                    $status,
                ]));
            @endphp

            <div class="col-md-6 col-xl-4 device-card-wrapper"
                 data-device-id="{{ $console->device_id }}"
                 data-status="{{ $status }}"
                 data-model="{{ strtolower($switchModel) }}"
                 data-search="{{ $searchBlob }}">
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
                            </div>
                        </div>

                        <div class="device-card-softline">
                            <span>{{ __('Modelo') }}: <strong>{{ $switchModel }}</strong></span>
                            <span>{{ __('Joy-Con') }}: <strong>E {{ $joyConLeft }} / D {{ $joyConRight }}</strong></span>
                            @if($platform)
                                <span>{{ __('Plataforma') }}: <strong>{{ $platform }}</strong></span>
                            @endif
                            @if($systemVersion !== '')
                                <span>{{ __('Sistema') }}: <strong>{{ $systemVersion }}</strong></span>
                            @endif
                            @if($appVersion !== '')
                                <span>{{ __('App NPShop') }}: <strong>{{ $appVersion }}</strong></span>
                            @endif
                            @if($cfwVersion !== '')
                                <span>{{ __('Atmosphere') }}: <strong>{{ trim($cfwVersion . ' ' . $cfwBuild) }}</strong></span>
                            @endif
                            <span>{{ __('Última atividade') }}: <strong title="{{ $fmtDate($lastSeen) }}">{{ $humanTime($lastSeen) }}</strong></span>
                            <span>{{ __('Saves') }}: <strong>{{ $savesCount }}</strong></span>
                            <span>{{ __('Jogos com save') }}: <strong>{{ $gamesCount }}</strong></span>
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
                            <div class="device-accounts-row">
                                @foreach($accountsPreview as $account)
                                    <span class="device-account-pill">
                                        <img src="{{ $account['avatar'] ?: asset('storage/upload/profile/avatar.png') }}"
                                             alt="{{ $account['name'] }}"
                                             class="device-account-avatar">
                                        <span class="device-account-name">{{ $account['name'] }}</span>
                                    </span>
                                @endforeach
                                @if($accountsCount > $accountsPreview->count())
                                    <span class="device-account-pill">
                                        <span class="device-account-name">+{{ $accountsCount - $accountsPreview->count() }} {{ __('perfis') }}</span>
                                    </span>
                                @endif
                            </div>
                        @endif

                        <div class="device-actions">
                            <button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#console-edit-{{ $console->id }}">
                                <i class="fas fa-pen me-1"></i>{{ __('Editar perfil') }}
                            </button>
                            <form action="{{ route('admin.users.consoles.destroy', [$user->id, $console->id]) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger w-100" onclick="return confirm('Remover este console?')">
                                    <i class="fas fa-trash me-1"></i>{{ __('Remover') }}
                                </button>
                            </form>
                        </div>

                        <div class="collapse mt-3" id="console-edit-{{ $console->id }}">
                            <form action="{{ route('admin.users.consoles.update', [$user->id, $console->id]) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <div class="row g-2">
                                    <div class="col-12">
                                        <input type="text" name="device_id" value="{{ $console->device_id }}" class="form-control form-control-sm" placeholder="Device ID">
                                    </div>
                                    <div class="col-6">
                                        <input type="text" name="serial" value="{{ $console->serial }}" class="form-control form-control-sm" placeholder="Serial">
                                    </div>
                                    <div class="col-6">
                                        <input type="text" name="console_name" value="{{ $console->console_name }}" class="form-control form-control-sm" placeholder="{{ __('Nome') }}">
                                    </div>
                                    <div class="col-6">
                                        <select name="switch_model" class="form-select form-select-sm">
                                            <option value="">{{ __('Modelo') }}</option>
                                            <option value="Padrão" @selected($console->switch_model === 'Padrão')>{{ __('Padrão') }}</option>
                                            <option value="Lite" @selected($console->switch_model === 'Lite')>Lite</option>
                                            <option value="OLED" @selected($console->switch_model === 'OLED')>OLED</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <select name="status" class="form-select form-select-sm">
                                            @foreach(['pending', 'approved', 'denied', 'revoked', 'active', 'enabled', 'ok'] as $st)
                                                <option value="{{ $st }}" @selected($console->status === $st)>{{ ucfirst($st) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 d-grid">
                                        <button type="submit" class="btn btn-primary btn-sm">{{ __('Salvar') }}</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle me-2"></i>
                    {{ __('Nenhum console autorizado ainda.') }}
                </div>
            </div>
        @endforelse
    </div>
</div>
