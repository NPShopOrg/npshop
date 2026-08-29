@extends('layouts.admin')

@php
    $sampleCheat = $group['cheats']->first();
    $titleId = $group['titleId'];
    $gameLabel = \App\Models\Game::resolveTitleByTitleId(
        $titleId,
        $sampleCheat->metadata['game_title'] ?? $group['label'] ?? $titleId
    );
    $sortedCheats = $group['cheats']->sortByDesc(function ($cheat) {
        $works = $cheat->validations->where('result', 'works')->count();
        $fails = $cheat->validations->where('result', 'fails')->count();
        $score = ($works * 10) - ($fails * 4);
        $freshness = optional($cheat->created_at)->timestamp ?? 0;

        return ($score * 1000000000) + $freshness;
    })->values();
    $featuredCheatId = optional($sortedCheats->first())->id;
    $modalImage = nps_resolve_game_assets(
        titleId: (string)($titleId ?? ''),
        console: (string)($sampleCheat->metadata['game_platform'] ?? 'Switch')
    )['image'];
@endphp

@section('title', $gameLabel)

@section('content')
    <style>
        .cheats-shell .cheat-snippet-preview {
            max-height: 220px;
            overflow: auto;
            background: #05060d;
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, .05);
        }
    </style>

    <div class="cheats-shell">
        <div style="max-width: 1100px; margin: 0 auto;">
            <a href="{{ url()->previous() }}" class="btn btn-sm btn-light border mb-3"><i class="bi bi-arrow-left me-1"></i> {{ __('Voltar') }}</a>

            <div class="border-0 overflow-hidden rounded-4 shadow-sm mb-4">
                <div class="position-relative bg-dark ratio ratio-16x9">
                    <img src="{{ $modalImage }}" class="w-100 h-100 object-fit-contain opacity-80" onerror="this.style.display='none'" alt="{{ $gameLabel }}">
                    <div class="position-absolute top-0 start-0 m-3 d-flex flex-column gap-2">
                        <span class="badge bg-light text-dark">{{ $sampleCheat->metadata['game_platform'] ?? 'Switch' }}</span>
                        <span class="badge bg-info text-dark">{{ $sortedCheats->count() }} cheats</span>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">{{ $gameLabel }}</h5>
                    <div class="small text-muted">TitleID {{ $titleId !== 'unknown' ? $titleId : '—' }}</div>
                </div>
            </div>
            <div class="d-flex flex-column gap-3">
                @foreach($sortedCheats as $cheat)
                    @php
                        $modalMeta = is_array($cheat->metadata ?? null) ? $cheat->metadata : [];
                        $modalDescription = trim((string)($cheat->description ?? ''));
                        $descriptionLooksLikeLabel = $modalDescription !== '' && (
                            $modalDescription === $cheat->title
                            || $modalDescription === '[' . $cheat->title . ']'
                        );
                        $works = $cheat->validations->where('result', 'works')->count();
                        $fails = $cheat->validations->where('result', 'fails')->count();
                    @endphp
                    <div class="border rounded-3 p-3">
                        <div class="d-flex justify-content-between align-items-start gap-3">
                            <div>
                                <div class="fw-semibold">{{ $cheat->title }}</div>
                                <div class="small text-muted">BID {{ $cheat->pid ?? '—' }} · {{ $cheat->created_at->diffForHumans() }}</div>
                            </div>
                            <span class="badge {{ $cheat->visibility === 'public' ? 'bg-success' : 'bg-secondary' }} text-uppercase">{{ $cheat->visibility }}</span>
                        </div>
                        @if(!$descriptionLooksLikeLabel && $modalDescription !== '')
                            <p class="text-muted small mt-2 mb-2">{{ $modalDescription }}</p>
                        @endif
                        @if($cheat->builds->isNotEmpty())
                            <div class="small text-muted mb-2">
                                {{ __('Builds:') }} {{ $cheat->builds->pluck('build_label')->filter()->implode(', ') ?: __('Versão genérica') }}
                            </div>
                        @endif
                        <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
                            <span class="text-muted small">{{ $works }}✓ · {{ $fails }}✗</span>
                            <span class="text-muted small">{{ __('Criado por') }} {{ $cheat->creator->name ?? '—' }}</span>
                            @if($cheat->id === $featuredCheatId && $works > 0)
                                <span class="badge bg-success-subtle text-success border border-success-subtle">{{ __('Mais confiável') }}</span>
                            @endif
                        </div>
                        @php
                            $rawSnippet = trim((string)($cheat->code_snippet ?? ''));
                        @endphp
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-copy-snippet="{{ e($rawSnippet) }}">
                                {{ __('Copiar tudo') }}
                            </button>
                        </div>
                        <details class="mt-2">
                            <summary class="small text-primary" style="cursor:pointer;">{{ __('Mostrar código') }}</summary>
                            <pre class="cheat-snippet-preview bg-dark text-white rounded-3 p-3 mb-0 mt-2" style="white-space: pre-wrap;">{{ $rawSnippet !== '' ? $rawSnippet : __('Sem código disponível.') }}</pre>
                        </details>
                        @if($showValidationForm)
                            <form action="{{ route('cheats.validate', $cheat) }}" method="POST" class="d-flex flex-column gap-2 mt-2">
                                @csrf
                                <select name="result" class="form-select form-select-sm" required>
                                    <option value="works">{{ __('Funcionou') }}</option>
                                    <option value="fails">{{ __('Falhou') }}</option>
                                </select>
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="{{ __('Comentário (opcional)') }}">
                                <button class="btn btn-sm btn-primary">{{ __('Validar') }}</button>
                            </form>
                        @endif
                    </div>
                @endforeach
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
    </script>
@endsection
