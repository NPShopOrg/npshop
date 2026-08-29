@php
    $hero = url('landing/dist/images/banner.jpg');
    $screens = [
        url('landing/dist/images/app/screen-1.jpg'),
        url('landing/dist/images/app/screen-2.jpg'),
        url('landing/dist/images/app/screen-3.jpg'),
    ];
@endphp
<section class="section">
    <div class="container-fluid px-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-6">
                <span class="nintendo-pill mb-3">{{ __('Central NPShop') }}</span>
                <h1 class="display-6 fw-bold mb-3">
                    {{ __('Biblioteca, saves e consoles no mesmo padrão do painel') }}
                </h1>
                <p class="lead text-muted mb-4">
                    {{ __('Gerencie sincronização, restauração e recursos públicos com a mesma experiência visual usada na área administrativa.') }}
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('register') }}" class="btn btn-nintendo px-4">{{ __('Criar conta gratuita') }}</a>
                    <a href="{{ route('site.how-it-works') }}" class="btn btn-nintendo-soft px-4">{{ __('Como funciona') }}</a>
                </div>
                <div class="row g-3 mt-4">
                    <div class="col-sm-4">
                        <div class="landing-card h-100">
                            <small class="text-muted d-block">{{ __('Nuvem') }}</small>
                            <strong>{{ __('Drive e OneDrive') }}</strong>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="landing-card h-100">
                            <small class="text-muted d-block">{{ __('Console') }}</small>
                            <strong>{{ __('Acesso autorizado') }}</strong>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="landing-card h-100">
                            <small class="text-muted d-block">{{ __('Suporte') }}</small>
                            <strong>{{ __('Fluxo rastreável') }}</strong>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="nintendo-card p-2">
                    <img src="{{ $hero }}" class="img-fluid rounded-3" alt="NPShop Dashboard">
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-sm bg-light">
    <div class="container-fluid px-4">
        <div class="mb-4">
            <span class="nintendo-pill mb-2">{{ __('Operação') }}</span>
            <h2 class="fw-bold mb-0">{{ __('Como funciona') }}</h2>
        </div>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="nintendo-card p-4 h-100">
                    <h5>{{ __('1. Conecte seu Google Drive') }}</h5>
                    <p class="text-muted mb-0">{{ __('Autorize o acesso de forma segura.') }}</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="nintendo-card p-4 h-100">
                    <h5>{{ __('2. Sincronize seus saves') }}</h5>
                    <p class="text-muted mb-0">{{ __('Arquivos enviados e versionados automaticamente.') }}</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="nintendo-card p-4 h-100">
                    <h5>{{ __('3. Restaure quando precisar') }}</h5>
                    <p class="text-muted mb-0">{{ __('Recupere dados em dispositivos autorizados.') }}</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="container-fluid px-4">
        <div class="mb-4">
            <span class="nintendo-pill mb-2">{{ __('Governança') }}</span>
            <h2 class="fw-bold">{{ __('Privacidade e segurança') }}</h2>
        </div>
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="landing-card h-100">
                    <h3 class="h5 fw-bold">{{ __('Permissão explícita') }}</h3>
                    <p class="text-muted mb-0">{{ __('O NPShop usa APIs oficiais para sincronizar somente o que você autorizar.') }}</p>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="landing-card h-100">
                    <h3 class="h5 fw-bold">{{ __('Revogação simples') }}</h3>
                    <p class="text-muted mb-0">{{ __('Você pode revogar o acesso a qualquer momento no provedor de nuvem.') }}</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container-fluid px-4 text-center">
        <h2 class="fw-bold mb-5">{{ __('Interface consistente em todas as áreas') }}</h2>
        <div class="row g-4 justify-content-center">
            @foreach($screens as $src)
                <div class="col-6 col-md-4">
                    <div class="nintendo-card p-2">
                        <img src="{{ $src }}" class="img-fluid rounded" alt="App Screen">
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="section-sm bg-light" id="switch-links">
    <div class="container-fluid px-4">
        <div class="text-center mb-4">
            <h2 class="fw-bold">{{ __('Central Switch') }}</h2>
            <p class="text-muted mb-0">{{ __('Links selecionados para acompanhar o ecossistema Nintendo Switch.') }}</p>
        </div>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="nintendo-card p-4 h-100">
                    <h5 class="fw-bold mb-3">{{ __('Guia editorial seguro') }}</h5>
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2"><a href="{{ route('site.switch.hub') }}">{{ __('Central Nintendo Switch segura') }}</a></li>
                        <li class="mb-2"><a href="{{ route('site.switch.history') }}">{{ __('História do Nintendo Switch') }}</a></li>
                        <li><a href="{{ route('site.switch.stats') }}">{{ __('Estatísticas com data-base') }}</a></li>
                    </ul>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="nintendo-card p-4 h-100">
                    <h5 class="fw-bold mb-3">{{ __('Recursos oficiais Nintendo') }}</h5>
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2"><a href="https://www.nintendo.com/us/switch/" target="_blank" rel="noopener noreferrer">{{ __('Página oficial do Nintendo Switch') }}</a></li>
                        <li class="mb-2"><a href="https://en-americas-support.nintendo.com/" target="_blank" rel="noopener noreferrer">{{ __('Suporte oficial Nintendo') }}</a></li>
                        <li><a href="https://accounts.nintendo.com/" target="_blank" rel="noopener noreferrer">Nintendo Account</a></li>
                    </ul>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="nintendo-card p-4 h-100">
                    <h5 class="fw-bold mb-3">{{ __('Privacidade e família') }}</h5>
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2"><a href="https://www.nintendo.com/us/switch/parental-controls/" target="_blank" rel="noopener noreferrer">{{ __('Parental Controls oficial') }}</a></li>
                        <li class="mb-2"><a href="https://www.nintendo.com/us/privacy-policy/" target="_blank" rel="noopener noreferrer">{{ __('Política de privacidade Nintendo') }}</a></li>
                        <li><a href="{{ route('site.switch.safe-links') }}">{{ __('Lista completa de links seguros') }}</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="container-fluid px-4">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="nintendo-card">
                    <div class="card-body p-4 p-lg-5">
                        <h3 class="fw-bold mb-3">{{ __('Guia rápido de microSD para Nintendo Switch') }}</h3>
                        <p class="text-muted mb-4">
                            {{ __('Resumo para escolher um cartão compatível e evitar erros de formato e desempenho.') }}
                        </p>

                        <div class="table-responsive mb-4">
                            <table class="table align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>{{ __('Item') }}</th>
                                    <th>{{ __('Informação') }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td>{{ __('Tipos aceitos') }}</td>
                                    <td>{{ __('microSD, microSDHC e microSDXC') }}</td>
                                </tr>
                                <tr>
                                    <td>{{ __('Capacidade máxima') }}</td>
                                    <td>{{ __('Até 2 TB (limite de especificação suportado pelo console)') }}</td>
                                </tr>
                                <tr>
                                    <td>{{ __('Velocidade recomendada') }}</td>
                                    <td>{{ __('UHS-I, Classe 10 ou superior') }}</td>
                                </tr>
                                <tr>
                                    <td>{{ __('Formato comum') }}</td>
                                    <td>{{ __('microSDXC normalmente em exFAT (pode exigir atualização do console)') }}</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <h6 class="fw-bold">{{ __('Capacidades práticas') }}</h6>
                                    <ul class="mb-0 small text-muted ps-3">
                                        <li>{{ __('128 GB: biblioteca menor e foco em jogos principais.') }}</li>
                                        <li>{{ __('256 GB: equilíbrio entre custo e espaço.') }}</li>
                                        <li>{{ __('512 GB ou mais: melhor para biblioteca grande e downloads frequentes.') }}</li>
                                    </ul>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <h6 class="fw-bold">{{ __('Boas práticas') }}</h6>
                                    <ul class="mb-0 small text-muted ps-3">
                                        <li>{{ __('Prefira marcas confiaveis e vendedores oficiais.') }}</li>
                                        <li>{{ __('Evite cartões falsificados com capacidade "maquiada".') }}</li>
                                        <li>{{ __('Mantenha espaço livre para atualizações e cache de jogos.') }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4">
                            <a href="https://www.nintendo.com/us/support/nintendo-switch/" target="_blank" rel="noopener noreferrer" class="btn btn-nintendo-soft btn-sm">
                                {{ __('Ver suporte oficial da Nintendo') }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
