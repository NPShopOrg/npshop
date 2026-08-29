@php
    $users  = \Auth::user();
    $profileFallback = asset('storage/upload/profile/avatar.png');
    $profile = optional($users)->avatar_url ?: $profileFallback;
    $logo    = url('assets/logo.png');
    $adminSections = \App\Support\AdminGovernance::sectionsForUser($users);
    $linkClass = static function (bool $active): string {
        return 'sidebar-link waves-effect waves-dark sidebar-link' . ($active ? ' active' : '');
    };
    $routeExists = static fn (string $name): bool => \Illuminate\Support\Facades\Route::has($name);
@endphp

<aside class="left-sidebar">
    <div class="scroll-sidebar">
        <div class="nps-sidebar-brand px-3 pt-3 pb-2">
            <a href="{{ route('dashboard') }}" class="nps-sidebar-brand-link">
                <img src="{{ $logo }}" alt="NPShop" width="34" height="34"/>
                <span>NPShop</span>
            </a>
        </div>
        <nav class="sidebar-nav">
            <ul id="sidebarnav">
                @if($adminSections->isNotEmpty())
                    <li class="nav-small-cap">
                        <i class="mdi mdi-dots-horizontal"></i> <span class="hide-menu">{{ __('Administração') }}</span>
                    </li>
                    {{-- Admin colapsado numa única tela: o Dashboard agrega os módulos por permissão do usuário. --}}
                    <li class="sidebar-item">
                        <a class="{{ $linkClass(request()->routeIs('admin.dashboard')) }}"
                           href="{{ route('admin.dashboard') }}"
                           aria-expanded="false">
                            <i data-feather="grid" class="feather-icon"></i><span class="hide-menu">{{ __('Dashboard') }}</span>
                        </a>
                    </li>
                @endif

                <li class="nav-small-cap">
                    <i class="mdi mdi-dots-horizontal"></i> <span class="hide-menu">{{ __('Pessoal') }}</span>
                </li>

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('dashboard')) }}" href="{{ route('dashboard') }}"
                       aria-expanded="false">
                        <i data-feather="home" class="feather-icon"></i><span class="hide-menu">{{ __('Home') }}</span>
                    </a>
                </li>

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('settings.*')) }}" href="{{ route('settings.index') }}"
                       aria-expanded="false">
                        <i data-feather="settings" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Configurações') }}</span>
                    </a>
                </li>

                @if($users && ($users->isDivulgador() || $users->isSuperAdmin()))
                    <li class="sidebar-item">
                        <a class="{{ $linkClass(request()->routeIs('creator.dashboard')) }}" href="{{ route('creator.dashboard') }}"
                           aria-expanded="false">
                            <i data-feather="mic" class="feather-icon"></i><span
                                    class="hide-menu">{{ __('Painel Divulgador') }}</span>
                        </a>
                    </li>
                @endif

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('profile')) }}" href="{{ route('profile') }}"
                       aria-expanded="false">
                        <i data-feather="user" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Meu Perfil') }}</span>
                    </a>
                </li>

                @php $nphAllowed = (array) config('services.nphome.allowed_uids', []); @endphp
                @if(empty($nphAllowed) || in_array((int) (optional($users)->id ?? auth()->id()), $nphAllowed, true))
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('nphome.*')) }}" href="{{ route('nphome.index') }}"
                       aria-expanded="false">
                        <i data-feather="box" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Pokémon Home') }}</span>
                    </a>
                </li>
                @endif

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('devices.*')) }}" href="{{ route('devices.index') }}"
                       aria-expanded="false">
                        <i data-feather="monitor" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Meus Consoles') }}</span>
                    </a>
                </li>
                {{-- "Minha Banda" removido: a distribuição é por torrent, os bytes
                     não passam por nós e não existe mais franquia de download para
                     o usuário acompanhar. --}}
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('app-updates.*')) }}" href="{{ route('app-updates.index') }}"
                       aria-expanded="false">
                        <i data-feather="download-cloud" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Atualizações do App') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('support.tickets.*')) }}" href="{{ route('support.tickets.index') }}"
                       aria-expanded="false">
                        <i data-feather="life-buoy" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Meus Tickets') }}</span>
                    </a>
                </li>

                <li class="nav-small-cap">
                    <i class="mdi mdi-dots-horizontal"></i> <span class="hide-menu">{{ __('Meus arquivos') }}</span>
                </li>

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('game.*')) }}" href="{{ route('game.index') }}"
                       aria-expanded="false">
                        <i data-feather="tv" class="feather-icon"></i><span class="hide-menu">{{ __('Jogos') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('shares.community') || request()->routeIs('shares.premium')) }}" href="{{ route('shares.community') }}"
                       aria-expanded="false">
                        <i data-feather="book" class="feather-icon" style="color: #0d6efd;"></i><span class="hide-menu">{{ __('Catálogo') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('discover.index')) }}" href="{{ route('discover.index') }}"
                       aria-expanded="false">
                        <i data-feather="compass" class="feather-icon" style="color: #e60012;"></i><span class="hide-menu">{{ __('Descobrir') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('wishlist.index')) }}" href="{{ route('wishlist.index') }}"
                       aria-expanded="false">
                        <i data-feather="heart" class="feather-icon" style="color: #e60012;"></i><span class="hide-menu">{{ __('Lista de desejos') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('upcoming.index')) }}" href="{{ route('upcoming.index') }}"
                       aria-expanded="false">
                        <i data-feather="calendar" class="feather-icon" style="color: #e60012;"></i><span class="hide-menu">{{ __('Em breve') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('friends.index')) }}" href="{{ route('friends.index') }}"
                       aria-expanded="false">
                        <i data-feather="user-plus" class="feather-icon" style="color: #e60012;"></i><span class="hide-menu">{{ __('Amigos') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('save.*')) }}" href="{{ route('save.index') }}"
                       aria-expanded="false">
                        <i data-feather="save" class="feather-icon"></i><span class="hide-menu">{{ __('Saves') }}</span>
                    </a>
                </li>

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('posts.*')) }}" href="{{ route('posts.index') }}"
                       aria-expanded="false">
                        <i data-feather="message-square" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Mural') }}</span>
                    </a>
                </li>

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('inbox.*')) }}" href="{{ route('inbox.index') }}"
                       aria-expanded="false">
                        <i data-feather="send" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Inbox') }}</span>
                    </a>
                </li>

                @if(auth()->check() && auth()->user()->isSuperAdmin())
                    <li class="sidebar-item">
                        <a class="{{ $linkClass(request()->routeIs('admin.social.*')) }}" href="{{ route('admin.social.dashboard') }}"
                           aria-expanded="false">
                            <i data-feather="trending-up" class="feather-icon"></i><span
                                    class="hide-menu">{{ __('Painel Social') }}</span>
                        </a>
                    </li>
                @endif

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('cheats.*')) }}" href="{{ route('cheats.index') }}"
                       aria-expanded="false">
                        <i data-feather="zap" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Cheats') }}</span>
                    </a>
                </li>

                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('mods.public')) }}" href="{{ route('mods.public') }}"
                       aria-expanded="false">
                        <i data-feather="box" class="feather-icon"></i><span
                                class="hide-menu">{{ __('Mods') }}</span>
                    </a>
                </li>

                @if(auth()->check() && auth()->user()->isSuperAdmin())
                    <li class="sidebar-item">
                        <a class="{{ $linkClass(request()->routeIs('translations.*')) }}" href="{{ route('translations.index') }}"
                           aria-expanded="false">
                            <i data-feather="globe" class="feather-icon"></i><span
                                    class="hide-menu">{{ __('Traduções') }}</span>
                        </a>
                    </li>
                @endif

                <li class="nav-small-cap">
                    <i class="mdi mdi-dots-horizontal"></i> <span class="hide-menu">{{ __('Outros') }}</span>
                </li>
                <li class="sidebar-item">
                    <a id="donate"
                       class="{{ $linkClass(request()->routeIs('donate.*') || request()->routeIs('plans.*')) }}"
                       href="{{route('donate.public')}}"
                       aria-expanded="false">
                        <i data-feather="gift" class="feather-icon"></i>
                        <span class="hide-menu">{{ __('Doação') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('site.transparency')) }}"
                       href="{{ route('site.transparency') }}"
                       aria-expanded="false">
                        <i data-feather="file-text" class="feather-icon"></i>
                        <span class="hide-menu">{{ __('Transparência') }}</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a class="{{ $linkClass(request()->routeIs('tutorials.switch.app')) }}"
                       href="{{ route('tutorials.switch.app') }}"
                       aria-expanded="false">
                        <i data-feather="download" class="feather-icon"></i>
                        <span class="hide-menu">{{ __('App para Switch') }}</span>
                    </a>
                </li>

                <li class="sidebar-item">
                    <a class="{{ $linkClass(false) }}"
                       href="https://discord.gg/tPGBesvz5G"
                       target="_blank"
                       aria-expanded="false">
                        <i data-feather="message-circle" class="feather-icon"></i>
                        <span class="hide-menu">{{ __('Servidor do Discord') }}</span>
                    </a>
                </li>
                {{-- SEGUNDO SAIR: logout direto (mantido) --}}
                <li class="sidebar-item">
                    <a class="{{ $linkClass(false) }}"
                       href="{{ route('logout') }}"
                       onclick="event.preventDefault(); document.getElementById('frm-logout').submit();"
                       aria-expanded="false">
                        <i data-feather="log-out" class="feather-icon"></i>
                        <span class="hide-menu">{{ __('Sair') }}</span>
                    </a>
                </li>

                <form id="frm-logout" action="{{ route('logout') }}" method="POST" class="d-none">
                    {{ csrf_field() }}
                </form>
            </ul>
        </nav>
    </div>
</aside>
