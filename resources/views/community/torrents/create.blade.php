@extends('layouts.admin')

@section('title', __('Contribuir com a biblioteca'))
@section('breadcrumb', __('Comunidade / Enviar torrent'))

@section('content')
    <div class="social-shell">
        <div class="container-xxl py-4" style="max-width: 820px;">

            @if ($resultado = session('envio_resultado'))
                <div class="card border-0 shadow-sm rounded-4 mb-4">
                    <div class="card-body p-4 text-center">
                        <div class="display-6 mb-2">🎉</div>
                        <h4 class="fw-bold mb-2">{{ __('Obrigado por contribuir!') }}</h4>

                        @if ($resultado['ok'] > 0)
                            <p class="mb-3">
                                {{ trans_choice(
                                    '{1}:count torrent foi validado e entrou no catálogo.|[2,*]:count torrents foram validados e entraram no catálogo.',
                                    $resultado['ok'],
                                    ['count' => $resultado['ok']]
                                ) }}
                            </p>
                        @else
                            <p class="mb-3 text-muted">
                                {{ __('Recebemos seu envio, mas nada novo entrou no catálogo desta vez.') }}
                            </p>
                        @endif

                        @if ($resultado['ja_tinha'] > 0 || $resultado['sem_titulo'] > 0)
                            <p class="small text-muted mb-3">
                                @if ($resultado['ja_tinha'] > 0)
                                    {{ __(':n já estavam na biblioteca.', ['n' => $resultado['ja_tinha']]) }}
                                @endif
                                @if ($resultado['sem_titulo'] > 0)
                                    {{ __(':n não puderam ser identificados.', ['n' => $resultado['sem_titulo']]) }}
                                @endif
                            </p>
                        @endif

                        @if ($resultado['validados_no_total'] > 0)
                            <div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill"
                                 style="background:#fff7ed;color:#9a3412;">
                                <i class="bi bi-magnet"></i>
                                <span class="fw-semibold">
                                    {{ trans_choice(
                                        '{1}:count torrent validado no total|[2,*]:count torrents validados no total',
                                        $resultado['validados_no_total'],
                                        ['count' => $resultado['validados_no_total']]
                                    ) }}
                                </span>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">
                    <h4 class="fw-bold mb-1">{{ __('Contribuir com a biblioteca') }}</h4>
                    <p class="text-muted mb-4">
                        {{ __('Envie um arquivo .torrent, ou um .zip com vários de uma vez. O servidor confere tudo e adiciona ao catálogo o que for identificado.') }}
                    </p>

                    @if ($errors->any())
                        <div class="alert alert-danger rounded-3">
                            @foreach ($errors->all() as $erro)
                                <div>{{ $erro }}</div>
                            @endforeach
                        </div>
                    @endif

                    <form method="POST" action="{{ route('community.torrents.store') }}" enctype="multipart/form-data">
                        @csrf

                        <div class="mb-3">
                            <label for="torrent_file" class="form-label fw-semibold">
                                {{ __('Arquivo') }}
                            </label>
                            <input type="file"
                                   class="form-control form-control-lg"
                                   id="torrent_file"
                                   name="torrent_file"
                                   accept=".torrent,.zip"
                                   required>
                            <div class="form-text">
                                {{ __('.torrent ou .zip — até :n torrents por envio.', ['n' => $maxEntries]) }}
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-lg rounded-pill px-4">
                            <i class="bi bi-upload me-1"></i>{{ __('Enviar') }}
                        </button>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 mt-4">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3">{{ __('Como funciona a validação') }}</h6>
                    <ul class="text-muted small mb-0 ps-3">
                        <li>{{ __('O arquivo precisa ser um torrent legítimo — o servidor lê o metainfo e calcula o infohash.') }}</li>
                        <li>{{ __('Torrent que já existe na biblioteca é ignorado, sem problema nenhum.') }}</li>
                        <li>{{ __('Identificamos o jogo pelo nome do arquivo e pelas nossas bases de dados. O que não dá para identificar não entra.') }}</li>
                        <li>{{ __('Torrents validados contam para os selos de contribuição no seu perfil.') }}</li>
                    </ul>
                    <hr class="my-3">
                    <p class="text-muted small mb-0">
                        {{ __('Como os arquivos ficam com o pessoal do swarm e não conosco, não temos controle sobre velocidade ou qualidade. É por isso que a curadoria da comunidade faz diferença.') }}
                    </p>
                </div>
            </div>

        </div>
    </div>
@endsection
