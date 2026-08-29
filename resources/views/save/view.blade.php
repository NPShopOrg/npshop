@extends('layouts.admin')
@section('title', __('Análise de Save'))

@section('content')
    @php
        $gameTitle = $game->name ?? $game->title ?? $titleId;
        $providerLabels = [
            'google' => 'Google Drive',
            'onedrive' => 'OneDrive',
            'local' => __('Local'),
            'cloud' => __('Nuvem'),
            'b2' => __('Nuvem NPShop'),   // cloud save nativo (NSO) — evita o fallback "B2"
        ];
        $formatLabels = [
            'npshop_switch' => 'NPShop Switch',
            'edizon' => 'EdiZon',
            'jksv' => 'JKSV',
            'checkpoint' => 'Checkpoint',
            'raw' => __('Raw'),
            'unknown' => __('Desconhecido'),
        ];
        $classLabels = [
            'primary' => __('Principal'),
            'latest_trusted' => __('Mais confiável'),
            'backup' => __('Backup'),
            'experimental' => __('Teste'),
        ];
        $slotNameMap = [];
        $slotDisplayName = function (?string $rawSlot) use (&$slotNameMap) {
            $rawSlot = trim((string) $rawSlot);
            if ($rawSlot === '' || $rawSlot === 'unknown') {
                return __('Slot desconhecido');
            }
            if (preg_match('/^[A-F0-9]{16,32}$/i', $rawSlot)) {
                if (!isset($slotNameMap[$rawSlot])) {
                    $slotNameMap[$rawSlot] = __('Perfil :n', ['n' => count($slotNameMap) + 1]);
                }
                return $slotNameMap[$rawSlot];
            }
            return $rawSlot;
        };
        $toArray = function ($value): array {
            if (is_array($value)) {
                return $value;
            }
            if ($value instanceof \stdClass) {
                return (array)$value;
            }
            return [];
        };
    @endphp

    <style>
        .save-view-hero {
            border-radius: 20px;
            overflow: hidden;
            background: #0f172a;
            box-shadow: 0 18px 44px rgba(15, 23, 42, .16);
        }
        .save-view-banner {
            position: relative;
            min-height: 240px;
            background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%);
        }
        .save-view-banner img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: .55;
        }
        .save-view-head {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: end;
            padding: 1.25rem;
            color: #fff;
            background: linear-gradient(180deg, rgba(15,23,42,0) 0%, rgba(15,23,42,.72) 100%);
        }
        .save-view-icon {
            width: 92px;
            height: 92px;
            border-radius: 18px;
            overflow: hidden;
            border: 3px solid rgba(255,255,255,.88);
            box-shadow: 0 12px 28px rgba(0,0,0,.24);
            flex-shrink: 0;
        }
        .save-view-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .save-summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: .85rem;
            margin-top: 1rem;
        }
        .save-summary-card {
            border: 1px solid #e5ecf5;
            border-radius: 14px;
            padding: .85rem .95rem;
            background: #fff;
        }
        .save-summary-card .label {
            display: block;
            font-size: .73rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #64748b;
        }
        .save-summary-card .value {
            display: block;
            font-weight: 800;
            color: #0f172a;
            margin-top: .2rem;
        }
        .save-entry {
            border: 1px solid #e5ecf5;
            border-radius: 16px;
            padding: 1rem;
            background: #fff;
        }
        .save-entry-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: .75rem;
            margin-top: .85rem;
        }
        .save-meta-box {
            border: 1px solid #edf2f7;
            border-radius: 12px;
            padding: .75rem .85rem;
            background: #f8fafc;
        }
        .save-meta-box .label {
            display: block;
            font-size: .7rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #64748b;
            margin-bottom: .2rem;
        }
        .save-meta-box .value {
            color: #0f172a;
            font-weight: 700;
            word-break: break-word;
        }
        .save-json-preview {
            background: #0f172a;
            color: #e2e8f0;
            border-radius: 12px;
            padding: .85rem;
            font-size: .78rem;
            max-height: 260px;
            overflow: auto;
        }
        .save-slot-timeline {
            border: 1px solid #e5ecf5;
            border-radius: 16px;
            background: #fff;
            padding: 1rem;
        }
        .save-slot-pills {
            display: flex;
            flex-wrap: wrap;
            gap: .6rem;
            margin-top: .8rem;
        }
        .save-slot-pill {
            min-width: 150px;
            border-radius: 12px;
            padding: .7rem .8rem;
            background: #f8fafc;
            border: 1px solid #e5ecf5;
        }
        .save-slot-pill.best {
            background: #f0fdf4;
            border-color: rgba(22, 163, 74, .28);
        }
        .save-compare-card {
            border: 1px solid #e5ecf5;
            border-radius: 14px;
            background: #fff;
            padding: .95rem 1rem;
        }
        .save-compare-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: .75rem;
            margin-top: .8rem;
        }

        /* Tema escuro */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-summary-card,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-slot-timeline,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-compare-card { background: #161b25; border-color: rgba(255, 255, 255, .08); color: #dbe4ee; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-summary-card .value { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-summary-card .label { color: #9aa6b6; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-slot-pill { background: #12161e; border-color: rgba(255, 255, 255, .08); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-slot-pill.best { background: rgba(34, 197, 94, .12); border-color: rgba(34, 197, 94, .4); }
    </style>

    <div class="container py-3">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
            <div>
                <h1 class="h4 fw-bold mb-1">{{ __('Análise de Save por Jogo') }}</h1>
                <div class="text-muted">{{ __('Compare versões do mesmo save e descubra qual delas vale manter.') }}</div>
            </div>
            <a href="{{ route('save.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> {{ __('Voltar para saves') }}
            </a>
        </div>

        <div class="save-view-hero mb-4">
            <div class="save-view-banner">
                <img src="{{ $banner }}" alt="{{ $gameTitle }}" onerror="this.style.display='none'">
                <div class="save-view-head">
                    <div class="d-flex align-items-end gap-3">
                        <div class="save-view-icon">
                            <img src="{{ $icon }}" alt="{{ $gameTitle }}">
                        </div>
                        <div>
                            <h2 class="h3 fw-bold mb-1">{{ $gameTitle }}</h2>
                            <div class="d-flex gap-2 flex-wrap">
                                <span class="badge bg-primary">{{ $game->console ?? 'Switch' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="save-summary-grid mb-4">
            <div class="save-summary-card">
                <span class="label">{{ __('Arquivos') }}</span>
                <span class="value">{{ number_format((int)($summary['files_count'] ?? 0), 0, ',', '.') }}</span>
            </div>
            <div class="save-summary-card">
                <span class="label">{{ __('Tamanho total') }}</span>
                <span class="value">{{ \App\Models\Utility::human_bytes((int)($summary['total_size_bytes'] ?? 0)) }}</span>
            </div>
            <div class="save-summary-card">
                <span class="label">{{ __('Com parser') }}</span>
                <span class="value">{{ number_format((int)($summary['tracked_files_count'] ?? 0), 0, ',', '.') }}</span>
            </div>
            <div class="save-summary-card">
                <span class="label">{{ __('Na nuvem') }}</span>
                <span class="value">{{ number_format((int)($summary['cloud_files_count'] ?? 0), 0, ',', '.') }}</span>
            </div>
        </div>

        @includeWhen(isset($achievements), 'save.partials.achievements_panel')

        @php
            $slotGroups = collect($files->items())->groupBy(function ($item) {
                $slot = trim((string)($item->slot_name ?? ''));
                return $slot !== '' ? $slot : 'unknown';
            });
        @endphp

        @if($slotGroups->isNotEmpty())
            <div class="d-flex flex-column gap-3 mb-4">
                @foreach($slotGroups as $slotName => $slotRows)
                    @php
                        $slotRows = collect($slotRows)->values();
                        $bestSlotRow = collect($slotRows)->sortByDesc(function ($row) {
                            $stats = is_array($row->parsed_stats ?? null) ? $row->parsed_stats : [];
                            $npshop = isset($stats['npshop']) && is_array($stats['npshop']) ? $stats['npshop'] : [];
                            $classification = isset($npshop['classification']) && is_array($npshop['classification']) ? $npshop['classification'] : [];
                            $key = strtolower((string)($classification['key'] ?? ''));
                            $weight = match ($key) {
                                'primary' => 4,
                                'latest_trusted' => 3,
                                'backup' => 2,
                                'experimental' => 1,
                                default => 0,
                            };
                            $progress = is_numeric($row->progress_percent ?? null) ? (float)$row->progress_percent : 0.0;
                            $updated = strtotime((string)($row->updated_at ?? $row->created_at ?? 'now')) ?: 0;
                            return ($weight * 1000) + ($progress * 10) + ($updated / 100000);
                        })->first();
                        $latestSlotRow = $slotRows->first();
                        $previousSlotRow = $slotRows->get(1);
                        $latestProgress = $latestSlotRow && $latestSlotRow->progress_percent !== null ? (int)$latestSlotRow->progress_percent : null;
                        $previousProgress = $previousSlotRow && $previousSlotRow->progress_percent !== null ? (int)$previousSlotRow->progress_percent : null;
                        $progressDelta = ($latestProgress !== null && $previousProgress !== null) ? ($latestProgress - $previousProgress) : null;
                        $latestInCloud = $latestSlotRow && !empty($latestSlotRow->gdrive_file_id);
                        $bestInCloud = $bestSlotRow && !empty($bestSlotRow->gdrive_file_id);
                        $compareHeadline = $previousSlotRow
                            ? __('Comparação entre a versão mais nova e a anterior')
                            : __('Apenas uma versão registrada até agora');
                    @endphp
                    <div class="save-slot-timeline">
                        <div class="d-flex justify-content-between gap-2 flex-wrap">
                            <div>
                                <div class="fw-semibold">{{ $slotDisplayName((string) $slotName) }}</div>
                                <div class="small text-muted">{{ collect($slotRows)->count() }} {{ __('versões no histórico') }}</div>
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">{{ __('Melhor save atual em destaque') }}</span>
                        </div>
                        <div class="save-slot-pills">
                            @foreach($slotRows as $slotRow)
                                @php
                                    $slotStats = $toArray($slotRow->parsed_stats ?? null);
                                    $slotNpshop = isset($slotStats['npshop']) && is_array($slotStats['npshop']) ? $slotStats['npshop'] : [];
                                    $slotClass = isset($slotNpshop['classification']) && is_array($slotNpshop['classification']) ? $slotNpshop['classification'] : [];
                                    $slotClassKey = strtolower((string)($slotClass['key'] ?? ''));
                                    $slotClassLabel = $classLabels[$slotClassKey] ?? __('Versão');
                                    $isBest = $bestSlotRow && ((string)$bestSlotRow->id === (string)$slotRow->id);
                                @endphp
                                <div class="save-slot-pill {{ $isBest ? 'best' : '' }}">
                                    <div class="fw-semibold small">{{ $slotClassLabel }}</div>
                                    <div class="small text-muted">{{ optional($slotRow->updated_at)->format('d/m H:i') ?: optional($slotRow->created_at)->format('d/m H:i') }}</div>
                                    <div class="small mt-1">{{ $slotRow->progress_percent !== null ? (int)$slotRow->progress_percent . '%' : __('Sem progresso') }}</div>
                                </div>
                            @endforeach
                        </div>
                        <div class="save-compare-card mt-3">
                            <div class="fw-semibold">{{ $compareHeadline }}</div>
                            <div class="save-compare-grid">
                                <div class="save-meta-box">
                                    <span class="label">{{ __('Progresso') }}</span>
                                    <div class="value">
                                        @if($progressDelta === null)
                                            {{ $latestProgress === null ? __('Sem leitura') : $latestProgress . '%' }}
                                        @elseif($progressDelta > 0)
                                            {{ __('Subiu :delta%', ['delta' => $progressDelta]) }}
                                        @elseif($progressDelta < 0)
                                            {{ __('Caiu :delta%', ['delta' => abs($progressDelta)]) }}
                                        @else
                                            {{ __('Permaneceu igual') }}
                                        @endif
                                    </div>
                                </div>
                                <div class="save-meta-box">
                                    <span class="label">{{ __('Versão mais segura') }}</span>
                                    <div class="value">
                                        @if($bestSlotRow)
                                            {{ $bestInCloud ? __('A destacada e salva na nuvem') : __('A destacada, ainda sem nuvem') }}
                                        @else
                                            —
                                        @endif
                                    </div>
                                </div>
                                <div class="save-meta-box">
                                    <span class="label">{{ __('Versão mais nova') }}</span>
                                    <div class="value">
                                        @if($latestSlotRow)
                                            {{ $latestInCloud ? __('Já protegida na nuvem') : __('Ainda só local') }}
                                        @else
                                            —
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="d-flex flex-column gap-3">
            @forelse($files as $file)
                @php
                    $stats = $toArray($file->parsed_stats ?? null);
                    $tools = $toArray($file->parsed_tools ?? null);
                    $profiles = $toArray($file->parsed_profiles ?? null);
                    $npshop = isset($stats['npshop']) && is_array($stats['npshop']) ? $stats['npshop'] : [];
                    $saveInsights = isset($npshop['insights']) && is_array($npshop['insights']) ? $npshop['insights'] : [];
                    $classification = isset($npshop['classification']) && is_array($npshop['classification']) ? $npshop['classification'] : null;
                    $provider = strtolower(trim((string)($file->storage_provider ?: (!empty($file->gdrive_file_id) ? 'cloud' : 'local'))));
                    if ($provider === '') {
                        $provider = !empty($file->gdrive_file_id) ? 'cloud' : 'local';
                    }
                    $classKey = strtolower((string)($classification['key'] ?? ''));
                    $classLabel = $classLabels[$classKey] ?? null;
                    $progressPercent = $file->progress_percent !== null ? (int)$file->progress_percent : null;
                    $progressText = $progressPercent === null
                        ? __('Sem leitura de progresso')
                        : ($progressPercent >= 90
                            ? __('Quase completo')
                            : ($progressPercent >= 60
                                ? __('Boa evolução')
                                : ($progressPercent >= 25 ? __('No meio do caminho') : __('Começo de jogo'))));
                    $comparison = null;
                    $insightSummary = trim((string)($saveInsights['summary_text'] ?? ''));
                    $insightHighlights = is_array($saveInsights['highlights'] ?? null) ? array_values($saveInsights['highlights']) : [];
                    if ($loop->index > 0) {
                        $prev = $files[$loop->index - 1] ?? null;
                        if ($prev && $prev->progress_percent !== null && $file->progress_percent !== null) {
                            $delta = (int)$file->progress_percent - (int)$prev->progress_percent;
                            if ($delta > 0) {
                                $comparison = __(':delta% acima da versão seguinte', ['delta' => $delta]);
                            } elseif ($delta < 0) {
                                $comparison = __(':delta% abaixo da versão seguinte', ['delta' => abs($delta)]);
                            } else {
                                $comparison = __('Mesmo progresso da versão seguinte');
                            }
                        }
                    }
                    $storageText = $provider === 'local' ? __('Somente no site') : ($providerLabels[$provider] ?? strtoupper($provider));
                @endphp
                <div class="save-entry">
                    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                        <div>
                            <div class="h6 fw-bold mb-1">{{ $slotDisplayName((string) ($file->slot_name ?: 'unknown')) }}</div>
                            <div class="small text-muted">
                                {{ optional($file->updated_at)->format('d/m/Y H:i') ?: optional($file->created_at)->format('d/m/Y H:i') }}
                                · {{ \App\Models\Utility::human_bytes((int)($file->size_bytes ?? 0)) }}
                            </div>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                {{-- Selo NSO: este save veio do cloud save NATIVO do console (accessor is_olsc). --}}
                                @if($file->is_olsc)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle"
                                          title="{{ __('Backup automático do console (cloud save do NSO) — restaurável pelo próprio console') }}">
                                        <i class="bi bi-nintendo-switch me-1"></i>{{ __('NSO') }}
                                    </span>
                                @endif
                                @if($classLabel)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $classLabel }}</span>
                                @endif
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ $storageText }}</span>
                                @if($file->progress_percent !== null)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">{{ (int)$file->progress_percent }}%</span>
                                @endif
                            </div>
                            <div class="small text-muted mt-2">
                                {{ $insightSummary !== '' ? $insightSummary : $progressText }}
                                @if($comparison)
                                    · {{ $comparison }}
                                @endif
                            </div>
                            @if(!empty($insightHighlights))
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    @foreach(array_slice($insightHighlights, 0, 3) as $highlight)
                                        <span class="badge bg-light text-dark border">{{ $highlight['label'] ?? '' }}: {{ $highlight['value'] ?? '' }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        @if($file->is_olsc)
                            {{-- Save do cloud save NATIVO: o blob é CIFRADO pelo console (chave SEK do
                                 console/conta) — baixar no navegador entregaria um arquivo ilegível, e a
                                 rota save.download não serve o disco b2 (daria 404). Restauração é pelo
                                 próprio console, na tela de dados de save. --}}
                            <span class="btn btn-outline-secondary disabled" tabindex="-1"
                                  title="{{ __('Este backup é cifrado pelo console. A restauração é feita pelo próprio Switch, em Dados de save.') }}">
                                <i class="bi bi-shield-lock me-1"></i> {{ __('Restaurar no console') }}
                            </span>
                        @else
                            <a href="{{ route('save.download', $file->id) }}" class="btn btn-primary">
                                <i class="bi bi-download me-1"></i> {{ __('Baixar') }}
                            </a>
                        @endif
                    </div>

                    <div class="save-entry-grid">
                        <div class="save-meta-box">
                            <span class="label">{{ __('Como foi lido') }}</span>
                            <div class="value">
                                @if((isset($stats['edizon']['match']) && $stats['edizon']['match']))
                                    {{ __('Leitura avançada ativa') }}
                                @elseif(!empty($tools))
                                    {{ __('Leitura básica disponível') }}
                                @else
                                    {{ __('Sem leitura extra') }}
                                @endif
                            </div>
                        </div>
                        <div class="save-meta-box">
                            <span class="label">{{ __('Segurança') }}</span>
                            <div class="value">{{ $provider === 'local' ? __('Guardado localmente') : __('Protegido na nuvem') }}</div>
                        </div>
                        <div class="save-meta-box">
                            <span class="label">{{ __('Progresso') }}</span>
                            <div class="value">{{ $progressPercent === null ? __('Não disponível') : $progressPercent . '%' }}</div>
                        </div>
                        <div class="save-meta-box">
                            <span class="label">{{ __('Conta / perfil') }}</span>
                            <div class="value">
                                @if(!empty($profiles))
                                    {{ implode(', ', array_map(fn($profile) => $slotDisplayName((string) $profile), $profiles)) }}
                                @else
                                    {{ $slotDisplayName((string) ($file->slot_name ?: 'unknown')) }}
                                @endif
                            </div>
                        </div>
                        <div class="save-meta-box">
                            <span class="label">{{ __('Formato') }}</span>
                            {{-- OLSC não passa pelo parser (blob cifrado, parsed_format NULL) -> mostrava
                                 "Desconhecido"; rotula a origem real em vez disso. --}}
                            <div class="value">{{ $file->is_olsc ? __('Cloud save do NSO (cifrado)') : ($formatLabels[strtolower((string)($file->parsed_format ?? 'unknown'))] ?? strtoupper((string)($file->parsed_format ?? 'unknown'))) }}</div>
                        </div>
                        <div class="save-meta-box">
                            <span class="label">{{ __('Sincronizado em') }}</span>
                            <div class="value">{{ $file->save_timestamp ? \Illuminate\Support\Carbon::parse($file->save_timestamp)->format('d/m/Y H:i:s') : (optional($file->updated_at)->format('d/m/Y H:i:s') ?: '—') }}</div>
                        </div>
                        <div class="save-meta-box">
                            <span class="label">{{ __('Dados do save') }}</span>
                            <div class="value">{{ !empty($file->save_data_size) ? \App\Models\Utility::human_bytes((int)$file->save_data_size) : '—' }}</div>
                        </div>
                        <div class="save-meta-box">
                            <span class="label">{{ __('Espaço de log') }}</span>
                            <div class="value">{{ !empty($file->journal_size) ? \App\Models\Utility::human_bytes((int)$file->journal_size) : '—' }}</div>
                        </div>
                    </div>

                        <details class="mt-3">
                            <summary class="fw-semibold text-secondary" style="cursor:pointer;">
                                {{ __('Ver dados técnicos') }}
                            </summary>
                        <div class="save-entry-grid mt-3">
                            <div class="save-meta-box">
                                <span class="label">{{ __('Cloud ID') }}</span>
                                <div class="value">{{ $file->gdrive_file_id ?: '—' }}</div>
                            </div>
                            <div class="save-meta-box">
                                <span class="label">{{ __('Hash do arquivo') }}</span>
                                <div class="value" style="font-size:.8rem;">{{ $file->sha256 ?: '—' }}</div>
                            </div>
                            <div class="save-meta-box">
                                <span class="label">{{ __('Caminho interno') }}</span>
                                <div class="value" style="font-size:.8rem;">{{ $file->gdrive_path ?: $file->path ?: '—' }}</div>
                            </div>
                            <div class="save-meta-box">
                                <span class="label">{{ __('Title ID') }}</span>
                                <div class="value"><code>{{ $titleId }}</code></div>
                            </div>
                        </div>
                        @if(!empty($stats))
                            <pre class="save-json-preview mt-2 mb-0">{{ json_encode($stats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                        @endif
                    </details>
                </div>
            @empty
                <div class="alert alert-light border">{{ __('Nenhum save encontrado para este jogo.') }}</div>
            @endforelse
        </div>

        <div class="mt-4">
            {{ $files->links() }}
        </div>
    </div>
@endsection
