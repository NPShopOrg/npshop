@extends('layouts.admin')

@section('title', 'Cheats NPShop')
@section('breadcrumb', 'Comunidade / Cheats')

@section('content')
    <style>
        .cheats-shell .card {
            border-radius: 24px;
        }

        .cheats-shell .cheats-hero {
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            border: 1px solid #e7ecf3;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
            color: #111827;
        }

        .cheats-shell .cheats-hero-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
        }

        .cheats-shell .cheats-hero-copy {
            min-width: 0;
        }

        .cheats-shell .cheats-hero-copy h1 {
            color: #111827;
            letter-spacing: -0.03em;
        }

        .cheats-shell .cheats-kicker {
            font-size: .78rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #e60012;
        }

        .cheats-shell .cheats-hero-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: .55rem;
        }

        .cheats-shell .cheats-hero-search {
            margin-top: 1rem;
        }

        .cheats-shell .cheats-hero-search .input-group {
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
        }

        .cheats-shell .cheats-hero-search .input-group-text,
        .cheats-shell .cheats-hero-search .form-control {
            min-height: 52px;
            border-color: #dbe4f1;
            background: #fff;
        }

        .cheats-shell .cheats-hero-search .btn {
            min-width: 112px;
            font-weight: 700;
        }

        .cheats-shell .cheats-hint {
            margin-top: .8rem;
            display: flex;
            flex-wrap: wrap;
            gap: .55rem;
        }

        .cheats-shell .cheats-hint-chip {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            border-radius: 999px;
            padding: .4rem .72rem;
            border: 1px solid #dbe4f1;
            background: #fff;
            color: #475569;
            font-size: .8rem;
            font-weight: 600;
        }

        .cheats-shell .cheats-quick-filters {
            display: flex;
            flex-wrap: wrap;
            gap: .6rem;
            margin-bottom: 1rem;
        }

        .cheats-shell .cheats-quick-chip {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            padding: .6rem .95rem;
            border-radius: 999px;
            border: 1px solid #d8e0ec;
            background: #fff;
            color: #334155;
            text-decoration: none;
            font-weight: 700;
            font-size: .88rem;
        }

        .cheats-shell .cheats-quick-chip.active {
            background: #0f172a;
            border-color: #0f172a;
            color: #fff;
        }

        .cheats-shell .cheat-snippet-preview {
            max-height: 220px;
            overflow: auto;
            background: #05060d;
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, .05);
        }

        .cheats-shell .cheat-meta-field {
            border-radius: 14px;
            border: 1px solid rgba(15, 23, 42, .08);
            background: #f8fafc;
        }

        .cheats-shell .game-card-kicker {
            display: flex;
            flex-wrap: wrap;
            gap: .4rem;
            margin-bottom: .75rem;
        }

        .cheats-shell .game-card-kicker .chip {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            border-radius: 999px;
            padding: .34rem .6rem;
            background: #f3f7fb;
            border: 1px solid #dce7f2;
            color: #334155;
            font-size: .75rem;
            font-weight: 700;
            line-height: 1;
            text-decoration: none;
        }

        .cheats-shell .cheats-toolbar {
            border: 1px solid #e2e8f0;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        }

        .cheats-shell .cheats-kpi {
            border-radius: 999px;
            padding: .55rem .9rem;
            background: #fff;
            color: #334155;
            border: 1px solid #dbe4f1;
            font-weight: 700;
        }

        .cheats-shell .cheats-summary-card {
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border: 1px solid #e2e8f0;
        }

        .cheats-shell .letter-filter .btn {
            border-radius: 999px;
            min-width: 2.5rem;
            min-height: 2.5rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding-inline: .9rem;
            white-space: nowrap;
            font-weight: 700;
        }

        .cheats-shell .letter-filter .btn-letter-all {
            min-width: 3.8rem;
        }

        @media (max-width: 768px) {
            .cheats-shell .cheats-hero-top {
                flex-direction: column;
                align-items: stretch;
            }

            .cheats-shell .cheats-hero-meta {
                justify-content: flex-start;
            }

            .cheats-shell .cheats-hero-search .btn {
                min-width: 96px;
            }
        }
    </style>

    <div class="row cheats-shell">
        <div class="col-12">
            @include('partials.library_theme')

            @if(session('success'))
                <div class="alert alert-success border-0 shadow-sm rounded-4 mb-4">
                    <div class="fw-semibold">{{ session('success') }}</div>
                    @if(session('import_summary'))
                        @php $importSummary = session('import_summary'); @endphp
                        <div class="small mt-2">
                            {{ __('Criados:') }} <strong>{{ (int) ($importSummary['created'] ?? 0) }}</strong> ·
                            {{ __('Atualizados:') }} <strong>{{ (int) ($importSummary['updated'] ?? 0) }}</strong> ·
                            {{ __('Ignorados:') }} <strong>{{ (int) ($importSummary['skipped'] ?? 0) }}</strong>
                        </div>
                    @endif
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card border-0 shadow-sm library-shell">
                <div class="card-body">
                    <div class="library-hero cheats-hero rounded-3 mb-4">
                        <div class="cheats-hero-top">
                            <div class="cheats-hero-copy">
                                <div class="cheats-kicker">{{ __('Biblioteca de Cheats') }}</div>
                                <h1 class="h4 fw-bold mb-1"><i class="bi bi-joystick me-2"></i> Cheats NPShop</h1>
                                <p class="nps-page-subtitle mb-0">{{ __('Procure o jogo, confirme o build e copie só o código que faz sentido para a sua versão.') }}</p>
                            </div>
                            <div class="cheats-hero-meta">
                                <span class="cheats-kpi"><i class="bi bi-collection-fill me-1"></i> {{ $cheatsTotal ?? $cheats->total() }} cheats</span>
                                <span class="cheats-kpi"><i class="bi bi-check2-circle me-1"></i> {{ $validationSummary['works'] ?? 0 }} ok</span>
                                <span class="cheats-kpi"><i class="bi bi-x-circle me-1"></i> {{ $validationSummary['fails'] ?? 0 }} falhas</span>
                                <form action="" method="POST" id="configSyncCheatSlipsForm" class="d-none">
                                    @csrf
                                </form>
                                <button type="button" class="btn btn-dark fw-semibold" onclick="syncCheatSlipsPrompt()">
                                    <i class="bi bi-arrow-repeat me-1"></i> CheatSlips Sync
                                </button>
                                <a href="{{ route('cheats.create') }}" class="btn btn-light fw-semibold">
                                    <i class="bi bi-upload me-1"></i> {{ __('Enviar cheat') }}
                                </a>
                            </div>
                        </div>
                        <form action="{{ route('cheats.manage') }}" method="GET" class="cheats-hero-search">
                            @if($activeLetter)
                                <input type="hidden" name="letter" value="{{ $activeLetter }}">
                            @endif
                            @if($quickFilter)
                                <input type="hidden" name="quick" value="{{ $quickFilter }}">
                            @endif
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                                <input type="search" name="q" value="{{ $term }}" class="form-control border-start-0 ps-0" placeholder="{{ __('Jogo, TitleID, PID, build ou categoria') }}">
                                <button class="btn btn-primary" type="submit">{{ __('Buscar') }}</button>
                            </div>
                        </form>
                        <div class="cheats-hint">
                            <span class="cheats-hint-chip"><i class="bi bi-search"></i> {{ __('Busque por jogo ou `TitleID`') }}</span>
                            <span class="cheats-hint-chip"><i class="bi bi-cpu"></i> {{ __('Confira o build antes de copiar') }}</span>
                            <span class="cheats-hint-chip"><i class="bi bi-check2-circle"></i> {{ __('Use validações como sinal, não garantia') }}</span>
                        </div>
                    </div>

                    <div class="cheats-quick-filters">
                        <a class="cheats-quick-chip {{ !$quickFilter ? 'active' : '' }}"
                           href="{{ route('cheats.manage', request()->except(['quick', 'page'])) }}">
                            <i class="bi bi-grid"></i> {{ __('Tudo') }}
                        </a>
                        <a class="cheats-quick-chip {{ $quickFilter === 'trusted' ? 'active' : '' }}"
                           href="{{ route('cheats.manage', array_merge(request()->except(['page']), ['quick' => 'trusted', 'page' => 1])) }}">
                            <i class="bi bi-check2-circle"></i> {{ __('Funcionou mais') }}
                        </a>
                        <a class="cheats-quick-chip {{ $quickFilter === 'unverified' ? 'active' : '' }}"
                           href="{{ route('cheats.manage', array_merge(request()->except(['page']), ['quick' => 'unverified', 'page' => 1])) }}">
                            <i class="bi bi-question-circle"></i> {{ __('Sem validação') }}
                        </a>
                        <a class="cheats-quick-chip {{ $quickFilter === 'builds' ? 'active' : '' }}"
                           href="{{ route('cheats.manage', array_merge(request()->except(['page']), ['quick' => 'builds', 'page' => 1])) }}">
                            <i class="bi bi-cpu"></i> {{ __('Com build definido') }}
                        </a>
                    </div>

                    @if(!empty($letters))
                        <div class="letter-filter d-flex flex-nowrap gap-2 overflow-auto py-2 mb-4">
                            <a class="btn btn-sm btn-letter-all {{ is_null($activeLetter) ? 'btn-primary' : 'btn-outline-secondary' }}"
                               href="{{ route('cheats.manage', request()->except(['page', 'letter'])) }}">
                                {{ __('Todos') }}
                            </a>
                            @foreach($letters as $letter)
                                <a class="btn btn-sm {{ $activeLetter === $letter ? 'btn-primary' : 'btn-outline-secondary' }}"
                                   href="{{ route('cheats.manage', array_merge(request()->except(['page', 'letter']), ['letter' => $letter, 'page' => 1])) }}">
                                    {{ $letter }}
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @include('cheats.partials.game_groups_grid', [
                        'gameGroups' => $gameGroups,
                        'showValidationForm' => true,
                        'modalPrefix' => 'manage',
                        'emptyMessage' => __('Nenhum cheat encontrado para os filtros aplicados.'),
                    ])

                    <div class="d-flex justify-content-center mt-4">
                        {{ $cheats->links('pagination::bootstrap-5') }}
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('script')
    <script>
        document.addEventListener('click', function (event) {
            const snippetButton = event.target.closest('[data-copy-snippet]');
            if (snippetButton) {
                copyText(snippetButton, snippetButton.dataset.copySnippet || '', event);
                return;
            }

            const fieldButton = event.target.closest('[data-copy-field]');
            if (fieldButton) {
                copyText(fieldButton, fieldButton.dataset.copyField || '', event);
            }
        });

        function copyText(button, text, event) {
            if (!text) {
                return;
            }

            event?.preventDefault();
            navigator.clipboard.writeText(text).then(function () {
                const original = button.dataset.originalText ?? button.innerHTML;
                button.dataset.originalText = original;
                button.innerHTML = '{{ __('Copiado!') }}';
                setTimeout(function () {
                    button.innerHTML = original;
                }, 1500);
            });
        }
        function syncCheatSlipsPrompt() {
            const titleId = prompt("Informe o Title ID (16 caracteres) para sincronizar do CheatSlips:");
            if (!titleId || titleId.trim().length !== 16) {
                if (titleId) alert("Title ID inválido. Deve ter 16 caracteres hexadecimais.");
                return;
            }

            const form = document.getElementById('configSyncCheatSlipsForm');
            form.action = `/cheats/sync-cheatslips/${titleId.trim().toUpperCase()}`;
            form.submit();
        }
    </script>
@endsection
