@extends('layouts.admin')
@section('title', __('Editar Console'))

@section('content')
    @php
        $consoleName = trim((string) ($device->console_name ?: $device->name ?: 'Nintendo Switch'));
        $switchModel = trim((string) ($device->switch_model ?: 'Padrão'));
        if (!in_array($switchModel, ['Padrão', 'Lite', 'OLED'], true)) {
            $switchModel = 'Padrão';
        }

        $joyConLeft = trim((string) ($device->joycon_left_color ?: ($switchModel === 'Lite' ? 'Gray' : 'Neon Blue')));
        $joyConRight = trim((string) ($device->joycon_right_color ?: ($switchModel === 'Lite' ? 'Gray' : 'Neon Red')));
        $liteColor = in_array($joyConLeft, $liteColorOptions, true) ? $joyConLeft : 'Gray';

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
            'Lite Coral' => ['label' => 'Coral', 'hex' => '#ff7a7a'],
            'Lite Turquoise' => ['label' => 'Turquoise', 'hex' => '#39d0c8'],
            'Lite Yellow' => ['label' => 'Yellow', 'hex' => '#ffd447'],
            'Lite Blue' => ['label' => 'Blue', 'hex' => '#4b76ff'],
        ];

        $buildOfficialNintendoIconUrl = function (array $overrides = []) use ($officialNintendoIconDefaults): string {
            $params = array_merge($officialNintendoIconDefaults, array_filter($overrides, fn ($value) => trim((string) $value) !== ''));
            return 'https://wb.lp1.chameleon.srv.nintendo.net/img?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        };

        $currentIsLite = $switchModel === 'Lite';
        $currentLeftProfile = $consoleColorProfiles[$currentIsLite ? $liteColor : $joyConLeft] ?? $consoleColorProfiles['Neon Blue'];
        $currentRightProfile = $consoleColorProfiles[$currentIsLite ? $liteColor : $joyConRight] ?? $consoleColorProfiles['Neon Red'];
        $currentShellProfile = $currentIsLite
            ? ($consoleColorProfiles[$liteColor] ?? $consoleColorProfiles['Gray'])
            : ['main' => $officialNintendoIconDefaults['hmsMain'], 'sub' => $officialNintendoIconDefaults['hmsSub']];
        $currentPreviewUrl = $buildOfficialNintendoIconUrl([
            'pc' => $switchModel === 'Lite' ? 'HDH' : ($switchModel === 'OLED' ? 'HEG' : 'HAC'),
            'hmsMain' => $currentShellProfile['main'],
            'hmsSub' => $currentShellProfile['sub'],
            'lcMain' => $currentLeftProfile['main'],
            'lcSub' => $currentLeftProfile['sub'],
            'rcMain' => $currentRightProfile['main'],
            'rcSub' => $currentRightProfile['sub'],
        ]);
    @endphp

    <style>
        .device-edit-page {
            max-width: 860px;
            margin: 0 auto;
            padding-bottom: calc(2rem + env(safe-area-inset-bottom));
        }

        .device-edit-shell {
            background: #fff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 28px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }

        .device-edit-header {
            padding: 1.2rem 1.25rem;
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
            background: linear-gradient(180deg, #fbfcfe 0%, #ffffff 100%);
        }

        .device-edit-header h1 {
            margin: 0;
            font-size: 1.35rem;
            font-weight: 900;
            letter-spacing: -0.03em;
            color: #0f172a;
        }

        .device-edit-header p {
            margin: 0.35rem 0 0;
            color: #64748b;
            font-size: 0.92rem;
        }

        .device-edit-body {
            padding: 1.25rem;
        }

        .device-edit-preview {
            display: grid;
            grid-template-columns: 128px minmax(0, 1fr);
            gap: 1rem;
            align-items: center;
            padding: 1rem;
            border-radius: 24px;
            background: linear-gradient(135deg, #f8fafc 0%, #eef4ff 100%);
            border: 1px solid rgba(15, 23, 42, 0.08);
            margin-bottom: 1.25rem;
        }

        .device-edit-preview img {
            width: 100%;
            max-width: 128px;
            display: block;
        }

        .device-edit-preview strong {
            display: block;
            font-size: 1.15rem;
            color: #0f172a;
            margin-bottom: 0.35rem;
        }

        .device-edit-preview span {
            display: block;
            color: #64748b;
            font-size: 0.92rem;
        }

        .device-edit-section {
            margin-top: 1.25rem;
            padding-top: 1.1rem;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
        }

        .device-edit-section:first-of-type {
            margin-top: 0;
            padding-top: 0;
            border-top: 0;
        }

        .device-edit-label {
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 0.75rem;
        }

        .device-edit-actions {
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 1rem 1.25rem;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
            background: #fff;
            position: sticky;
            bottom: 0;
        }

        .device-edit-actions .btn {
            border-radius: 14px;
        }

        @media (max-width: 767.98px) {
            .device-edit-page {
                max-width: 100%;
            }

            .device-edit-shell {
                border-radius: 22px;
            }

            .device-edit-body,
            .device-edit-header,
            .device-edit-actions {
                padding-left: 1rem;
                padding-right: 1rem;
            }

            .device-edit-preview {
                grid-template-columns: 1fr;
                text-align: center;
                justify-items: center;
            }

            .device-edit-actions {
                flex-direction: column-reverse;
                padding-bottom: max(1rem, calc(env(safe-area-inset-bottom) + 0.5rem));
            }

            .device-edit-actions .btn {
                width: 100%;
            }
        }
    </style>

    <div class="container-fluid device-edit-page">
        <div class="mb-3">
            <a href="{{ route('devices.index') }}" class="btn btn-light border rounded-pill px-3">
                <i class="bi bi-arrow-left me-2"></i>{{ __('Voltar para consoles') }}
            </a>
        </div>

        <form method="POST" action="{{ route('devices.update-profile', $device->id) }}" class="device-edit-shell">
            @csrf
            @method('PATCH')

            <div class="device-edit-header">
                <h1>{{ __('Editar perfil do console') }}</h1>
                <p>{{ __('Ajuste o nome exibido e monte o ícone com combinações oficiais compatíveis.') }}</p>
            </div>

            <div class="device-edit-body">
                @if ($errors->any())
                    <div class="alert alert-danger rounded-4">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div class="device-edit-preview">
                    <img id="consoleBuilderPreviewImage"
                         src="{{ $currentPreviewUrl }}"
                         alt="{{ __('Preview do console') }}">
                    <div>
                        <strong id="consoleBuilderPreviewTitle">{{ $switchModel === 'Lite' ? __('Nintendo Switch Lite') : ($switchModel === 'OLED' ? __('Nintendo Switch OLED') : __('Nintendo Switch')) }}</strong>
                        <span id="consoleBuilderPreviewMeta">{{ __('O ícone acompanha o modelo e as cores escolhidas em tempo real.') }}</span>
                    </div>
                </div>

                <div class="device-edit-section">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label fw-semibold" for="profile_console_name">{{ __('Nome do console') }}</label>
                            <input type="text"
                                   id="profile_console_name"
                                   name="console_name"
                                   class="form-control"
                                   maxlength="80"
                                   value="{{ old('console_name', $device->console_name) }}"
                                   placeholder="{{ __('Ex.: Switch Sala') }}">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold" for="profile_switch_model">{{ __('Modelo') }}</label>
                            <select name="switch_model" id="profile_switch_model" class="form-select">
                                @foreach(['Padrão', 'Lite', 'OLED'] as $model)
                                    <option value="{{ $model }}" @selected(old('switch_model', $switchModel) === $model)>{{ __($model) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold" for="profile_age_rating_max">{{ __('Classificação máxima permitida') }}</label>
                            <select name="age_rating_max" id="profile_age_rating_max" class="form-select">
                                <option value="">{{ __('Sem limite') }}</option>
                                @foreach(($ageRatingOptions ?? []) as $ratingOption)
                                    <option value="{{ $ratingOption }}" @selected(strtoupper((string) old('age_rating_max', $device->age_rating_max)) === strtoupper((string) $ratingOption))>{{ $ratingOption }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted">{{ __('Controla quais jogos aparecem no console via hbindex.') }}</small>
                        </div>
                    </div>
                </div>

                <div id="switchJoyConConfigurator" class="device-edit-section">
                    <div class="device-edit-label">{{ __('Joy-Con oficiais') }}</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="profile_joycon_left_color">{{ __('Lado esquerdo') }}</label>
                            <select name="joycon_left_color" id="profile_joycon_left_color" class="form-select">
                                @foreach($officialLeftJoyConOptions as $value)
                                    <option value="{{ $value }}" @selected(old('joycon_left_color', $joyConLeft) === $value)>{{ $joyConOptions[$value]['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="profile_joycon_right_color">{{ __('Lado direito') }}</label>
                            <select name="joycon_right_color" id="profile_joycon_right_color" class="form-select">
                                @foreach($officialRightJoyConOptions as $value)
                                    <option value="{{ $value }}" @selected(old('joycon_right_color', $joyConRight) === $value)>{{ $joyConOptions[$value]['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div id="switchLiteConfigurator" class="device-edit-section d-none">
                    <div class="device-edit-label">{{ __('Cores oficiais do Lite') }}</div>
                    <label class="form-label fw-semibold" for="profile_lite_color">{{ __('Cor do console') }}</label>
                    <select name="lite_color" id="profile_lite_color" class="form-select">
                        @foreach($liteColorOptions as $value)
                            <option value="{{ $value }}" @selected(old('lite_color', $liteColor) === $value)>{{ $joyConOptions[$value]['label'] ?? $value }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="device-edit-actions">
                <a href="{{ route('devices.index') }}" class="btn btn-light border">{{ __('Cancelar') }}</a>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="fas fa-save me-2"></i>{{ __('Salvar perfil') }}
                </button>
            </div>
        </form>
    </div>
@endsection

@push('script-page')
    <script>
        (function () {
            const inModel = document.getElementById('profile_switch_model');
            const inJoyConLeft = document.getElementById('profile_joycon_left_color');
            const inJoyConRight = document.getElementById('profile_joycon_right_color');
            const inLiteColor = document.getElementById('profile_lite_color');
            const switchJoyConConfigurator = document.getElementById('switchJoyConConfigurator');
            const switchLiteConfigurator = document.getElementById('switchLiteConfigurator');
            const previewImage = document.getElementById('consoleBuilderPreviewImage');
            const previewTitle = document.getElementById('consoleBuilderPreviewTitle');
            const previewMeta = document.getElementById('consoleBuilderPreviewMeta');
            const colorProfiles = @json($consoleColorProfiles);
            const defaultIconParams = @json($officialNintendoIconDefaults);
            let previewNonce = 0;

            function normalizeHex(value, fallback) {
                const raw = String(value || '').replace('#', '').trim();
                return raw || fallback;
            }

            function getProfile(name, fallbackName) {
                return colorProfiles?.[name] || colorProfiles?.[fallbackName] || { main: '7c818e', sub: '2a2e36' };
            }

            function getModelCode(model) {
                if (model === 'Lite') return 'HDH';
                if (model === 'OLED') return 'HEG';
                return 'HAC';
            }

            function syncSections() {
                const isLite = (inModel?.value || 'Padrão') === 'Lite';
                switchJoyConConfigurator?.classList.toggle('d-none', isLite);
                switchLiteConfigurator?.classList.toggle('d-none', !isLite);
            }

            function buildOfficialIconUrl() {
                const params = new URLSearchParams();
                const model = inModel?.value || 'Padrão';
                const isLite = model === 'Lite';
                const leftName = isLite ? (inLiteColor?.value || 'Gray') : (inJoyConLeft?.value || 'Neon Blue');
                const rightName = isLite ? (inLiteColor?.value || 'Gray') : (inJoyConRight?.value || 'Neon Red');
                const leftProfile = getProfile(leftName, 'Neon Blue');
                const rightProfile = getProfile(rightName, 'Neon Red');
                const shellProfile = isLite ? getProfile(inLiteColor?.value || 'Gray', 'Gray') : {
                    main: defaultIconParams.hmsMain,
                    sub: defaultIconParams.hmsSub,
                };

                params.set('pc', getModelCode(model));
                params.set('size', defaultIconParams.size || 'm');
                params.set('hmsDisplay', defaultIconParams.hmsDisplay || '555555');
                params.set('hmsBezel', defaultIconParams.hmsBezel || '000000');
                params.set('hmsMain', normalizeHex(shellProfile.main, defaultIconParams.hmsMain || '323232'));
                params.set('hmsSub', normalizeHex(shellProfile.sub, defaultIconParams.hmsSub || 'ffffff'));
                params.set('lcMain', normalizeHex(leftProfile.main, defaultIconParams.lcMain || '0ab9e6'));
                params.set('lcSub', normalizeHex(leftProfile.sub, defaultIconParams.lcSub || '001e1e'));
                params.set('rcMain', normalizeHex(rightProfile.main, defaultIconParams.rcMain || 'ff3c28'));
                params.set('rcSub', normalizeHex(rightProfile.sub, defaultIconParams.rcSub || '1e0a0a'));
                params.set('_v', String(++previewNonce));

                return 'https://wb.lp1.chameleon.srv.nintendo.net/img?' + params.toString();
            }

            function updatePreview() {
                const model = inModel?.value || 'Padrão';
                const isLite = model === 'Lite';
                syncSections();

                if (previewImage) {
                    previewImage.removeAttribute('srcset');
                    previewImage.src = buildOfficialIconUrl();
                }

                if (previewTitle) {
                    previewTitle.textContent = isLite
                        ? '{{ __('Nintendo Switch Lite') }}'
                        : (model === 'OLED' ? '{{ __('Nintendo Switch OLED') }}' : '{{ __('Nintendo Switch') }}');
                }

                if (previewMeta) {
                    previewMeta.textContent = isLite
                        ? '{{ __('Cor do corpo') }}: ' + (inLiteColor?.value || 'Gray')
                        : '{{ __('Joy-Con') }}: ' + (inJoyConLeft?.value || 'Neon Blue') + ' / ' + (inJoyConRight?.value || 'Neon Red');
                }
            }

            inModel?.addEventListener('change', updatePreview);
            inJoyConLeft?.addEventListener('change', updatePreview);
            inJoyConRight?.addEventListener('change', updatePreview);
            inLiteColor?.addEventListener('change', updatePreview);
            updatePreview();
        })();
    </script>
@endpush
