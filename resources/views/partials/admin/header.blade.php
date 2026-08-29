@php
	$users = \Auth::user();
	$profileFallback = asset('storage/upload/profile/avatar.png');
	$profile = optional($users)->avatar_url ?: $profileFallback;
	$logo = url('assets/logo.png');
    $pushNotificationItems = collect();
    $systemNoticeItems = collect();
    $unreadNotificationCount = 0;
    $systemNoticeCount = 0;
    $directMessageUnreadCount = 0;
    $routeSettings = route('settings.index', [], false);
    $currentHost = strtolower((string) request()->getHost());
    $normalizeHost = static function (?string $host): string {
        $value = strtolower(trim((string) $host));
        return preg_replace('/^www\./', '', $value) ?? $value;
    };
    $normalizeInternalUrl = static function (?string $rawUrl, string $fallback = '/') use ($currentHost, $normalizeHost): string {
        $url = trim((string) $rawUrl);
        if ($url === '') {
            return $fallback;
        }

        if (str_starts_with($url, '/')) {
            return $url;
        }

        if (str_starts_with($url, '?')) {
            return '/' . $url;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return $fallback;
        }

        $host = (string) ($parts['host'] ?? '');
        if ($host !== '' && $normalizeHost($host) !== $normalizeHost($currentHost)) {
            return $fallback;
        }

        $path = (string) ($parts['path'] ?? '/');
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
        return ($path !== '' ? $path : '/') . $query . $fragment;
    };

    if ($users) {
        $directMessageUnreadCount = \App\Models\DirectMessage::query()
            ->where('recipient_id', (int) $users->id)
            ->whereNull('read_at')
            ->count();

        $newsTypes = ['news', 'release', 'feature', 'library'];

        $pushItems = \App\Models\UserPushNotification::query()
            ->where('user_id', (int) $users->id)
            ->where(function ($q) use ($users, $newsTypes) {
                if (!($users->notify_push_news ?? true)) {
                    $q->whereNotIn('type', $newsTypes);
                }
                if (!($users->notify_push_system ?? true)) {
                    $q->whereIn('type', $newsTypes);
                }
            })
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->limit(8)
            ->get(['id', 'type', 'title', 'message', 'action_url', 'is_read', 'created_at']);

        $announcementItems = \App\Models\Post::query()
            ->where(function ($q) use ($users) {
                $q->where('is_announcement', true)
                    ->orWhere('is_admin_broadcast', true);
            })
            ->where(function ($q) use ($users) {
                $q->where('is_public', true)
                    ->orWhere('user_id', (int) $users->id)
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('type', 'super admin'));
            })
            ->latest('created_at')
            ->limit(4)
            ->get(['id', 'title', 'body', 'created_at']);

        $announcementReadMap = \App\Models\UserAnnouncementRead::query()
            ->where('user_id', (int) $users->id)
            ->whereIn('post_id', $announcementItems->pluck('id')->all())
            ->pluck('read_at', 'post_id');

        $pushNotificationItems = $pushItems->map(function ($item) use ($newsTypes, $normalizeInternalUrl, $routeSettings) {
            return (object) [
                'key' => 'push-' . $item->id,
                'kind' => 'push',
                'title' => $item->title,
                'message' => $item->message,
                'created_at' => $item->created_at,
                'url' => $normalizeInternalUrl($item->action_url, $routeSettings),
                'read_url' => route('push.read', $item->id, false),
                'open_url' => route('push.go', ['id' => $item->id, 'redirect_to' => $normalizeInternalUrl($item->action_url, $routeSettings)], false),
                'is_unread' => !(bool) $item->is_read,
                'icon' => in_array((string) $item->type, $newsTypes, true) ? 'radio' : 'bell',
                'tag' => in_array((string) $item->type, $newsTypes, true) ? __('Novidade') : __('Sistema'),
            ];
        })->values();

        $systemNoticeItems = $announcementItems->map(function ($item) use ($announcementReadMap) {
            $isUnread = !$announcementReadMap->has($item->id);
            return (object) [
                'key' => 'announcement-' . $item->id,
                'kind' => 'announcement',
                'title' => $item->title,
                'message' => \Illuminate\Support\Str::limit(strip_tags((string) $item->body), 120),
                'created_at' => $item->created_at,
                'url' => route('notifications.announcements.open', ['id' => $item->id, 'redirect_to' => route('posts.show', $item, false)], false),
                'icon' => 'mail',
                'tag' => __('Aviso'),
                'is_unread' => $isUnread,
            ];
        })->values();

        $unreadNotificationCount = (int) $pushItems->where('is_read', false)->count();
        $systemNoticeCount = (int) $announcementItems->filter(fn ($item) => !$announcementReadMap->has($item->id))->count();
    }
@endphp
<header class="topbar">
	<nav class="navbar top-navbar navbar-expand-md navbar-dark">
		<div class="navbar-header w-100 d-flex justify-content-between align-items-center d-md-block">
			<!-- This is for the sidebar toggle which is visible on mobile only -->
			<a class="nav-toggler waves-effect waves-light d-block d-md-none" href="javascript:void(0)">
				<i class="ri-close-line fs-6 ri-menu-2-line"></i> </a>
			<!-- -------------------------------------------------------------- -->
			<!-- Logo -->
			<!-- -------------------------------------------------------------- -->
			<a class="navbar-brand d-flex align-items-center" href="{{ route('dashboard', [], false) }}">
                <b class="logo-icon">
					<img src="{{$logo}}" alt="NPShop" class="brand-logo-single" width="40"/>
                </b>
                <span class="logo-text ms-2">
                    <h3 class="text-white mb-0 fw-bold" style="letter-spacing: -0.5px;">NPShop</h3>
                </span>
            </a>
			<!-- -------------------------------------------------------------- -->
			<!-- End Logo -->
			<!-- -------------------------------------------------------------- -->
            <div class="header-mobile-actions d-flex d-md-none align-items-center ms-auto">
                <a class="nav-link waves-effect waves-dark theme-toggle-btn" href="javascript:void(0)" title="{{ __('Alternar Tema') }}">
                    <i data-feather="moon" data-theme-icon class="feather-sm"></i>
                </a>
                <a class="nav-link waves-effect waves-dark header-icon-link header-icon-link-dm" href="{{ route('inbox.index') }}" title="{{ __('Inbox e DMs') }}">
                    <i data-feather="send" class="feather-sm"></i>
                    @if($directMessageUnreadCount > 0)
                        <span class="notification-badge notification-badge-user">{{ min($directMessageUnreadCount, 99) }}</span>
                    @endif
                </a>
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle waves-effect waves-dark position-relative header-icon-link header-icon-link-system" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{{ __('Avisos do sistema') }}">
                        <i data-feather="mail" class="feather-sm"></i>
                        @if($systemNoticeCount > 0)
                            <span class="notification-badge notification-badge-system">{{ min($systemNoticeCount, 99) }}</span>
                        @endif
                    </a>
                    <div class="dropdown-menu dropdown-menu-end notification-menu animated flipInY p-0">
                        <div class="notification-menu-head">
                            <div>
                                <strong>{{ __('Avisos do sistema') }}</strong>
                                <span>{{ __('Mensagens e avisos ativos da equipe e do sistema') }}</span>
                            </div>
                            @if($systemNoticeCount > 0)
                                <span class="notification-pill">{{ $systemNoticeCount }}</span>
                            @endif
                        </div>

                        <div class="notification-menu-list">
                            @forelse($systemNoticeItems as $item)
                                <a href="{{ $item->url }}" class="notification-item {{ $item->is_unread ? 'is-unread' : '' }}">
                                    <span class="notification-item-icon">
                                        <i data-feather="{{ $item->icon }}" class="feather-sm"></i>
                                    </span>
                                    <span class="notification-item-copy">
                                        <span class="notification-item-meta">
                                            <span class="notification-item-tag">{{ $item->tag }}</span>
                                            <small>{{ optional($item->created_at)->diffForHumans() }}</small>
                                        </span>
                                        <strong>{{ $item->title }}</strong>
                                        <span>{{ $item->message }}</span>
                                    </span>
                                </a>
                            @empty
                                <div class="notification-empty">
                                    <strong>{{ __('Sem avisos do sistema') }}</strong>
                                    <span>{{ __('Quando houver mensagens importantes do sistema, elas aparecem aqui.') }}</span>
                                </div>
                            @endforelse
                        </div>

                        <div class="notification-menu-footer">
                            <a href="{{ route('notifications.index', ['filter' => 'announcements'], false) }}">{{ __('Ver avisos') }}</a>
                        </div>
                    </div>
                </div>
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle waves-effect waves-dark position-relative header-icon-link header-icon-link-user" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{{ __('Notificações do usuário') }}">
                        <i data-feather="bell" class="feather-sm"></i>
                        @if($unreadNotificationCount > 0)
                            <span class="notification-badge notification-badge-user">{{ min($unreadNotificationCount, 99) }}</span>
                        @endif
                    </a>
                    <div class="dropdown-menu dropdown-menu-end notification-menu animated flipInY p-0">
                        <div class="notification-menu-head">
                            <div>
                                <strong>{{ __('Notificações') }}</strong>
                                <span>{{ __('Avisos e push enviados para sua conta') }}</span>
                            </div>
                            @if($unreadNotificationCount > 0)
                                <span class="notification-pill">{{ $unreadNotificationCount }}</span>
                            @endif
                        </div>

                        <div class="notification-menu-list">
                            @forelse($pushNotificationItems as $item)
                                <a href="{{ $item->open_url }}" class="notification-item {{ $item->is_unread ? 'is-unread' : '' }}">
                                    <span class="notification-item-icon">
                                        <i data-feather="{{ $item->icon }}" class="feather-sm"></i>
                                    </span>
                                    <span class="notification-item-copy">
                                        <span class="notification-item-meta">
                                            <span class="notification-item-tag">{{ $item->tag }}</span>
                                            <small>{{ optional($item->created_at)->diffForHumans() }}</small>
                                        </span>
                                        <strong>{{ $item->title }}</strong>
                                        <span>{{ $item->message }}</span>
                                    </span>
                                </a>
                            @empty
                                <div class="notification-empty">
                                    <strong>{{ __('Sem notificações do usuário') }}</strong>
                                    <span>{{ __('Quando houver pushes para sua conta, elas aparecem aqui.') }}</span>
                                </div>
                            @endforelse
                        </div>

                        <div class="notification-menu-footer">
                            <a href="{{ route('notifications.index', [], false) }}">{{ __('Abrir central de notificações') }}</a>
                        </div>
                    </div>
                </div>
            </div>
		</div>
		<!-- -------------------------------------------------------------- -->
		<!-- End Logo -->
		<!-- -------------------------------------------------------------- -->
		<div class="navbar-collapse collapse" id="navbarSupportedContent">
			<!-- -------------------------------------------------------------- -->
			<!-- toggle and nav items -->
			<!-- -------------------------------------------------------------- -->
			<ul class="navbar-nav me-auto">
				<!-- This is  -->
				<li class="nav-item">
					<a class="nav-link sidebartoggler d-none d-md-block waves-effect waves-dark" href="javascript:void(0)">
						<i data-feather="menu" class="feather-sm"></i> </a>
				</li>
			</ul>
			<!-- -------------------------------------------------------------- -->
			<!-- Right side toggle and nav items -->
			<!-- -------------------------------------------------------------- -->
			<ul class="navbar-nav justify-content-end">
                <!-- Dark Mode Toggle -->
                <li class="nav-item d-none d-md-block">
                    <a class="nav-link waves-effect waves-dark theme-toggle-btn" href="javascript:void(0)" title="{{ __('Alternar Tema') }}">
                        <i data-feather="moon" data-theme-icon class="feather-sm"></i>
                    </a>
                </li>
                <li class="nav-item d-none d-md-block">
                    <a class="nav-link waves-effect waves-dark header-icon-link header-icon-link-dm" href="{{ route('inbox.index') }}" title="{{ __('Inbox e DMs') }}">
                        <i data-feather="send" class="feather-sm"></i>
                        @if($directMessageUnreadCount > 0)
                            <span class="notification-badge notification-badge-user">{{ min($directMessageUnreadCount, 99) }}</span>
                        @endif
                    </a>
                </li>
                <li class="nav-item dropdown d-none d-md-block">
                    <a class="nav-link dropdown-toggle waves-effect waves-dark position-relative header-icon-link header-icon-link-system" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{{ __('Avisos do sistema') }}">
                        <i data-feather="mail" class="feather-sm"></i>
                        @if($systemNoticeCount > 0)
                            <span class="notification-badge notification-badge-system">{{ min($systemNoticeCount, 99) }}</span>
                        @endif
                    </a>
                    <div class="dropdown-menu dropdown-menu-end notification-menu animated flipInY p-0">
                        <div class="notification-menu-head">
                            <div>
                                <strong>{{ __('Avisos do sistema') }}</strong>
                                <span>{{ __('Mensagens e avisos ativos da equipe e do sistema') }}</span>
                            </div>
                            @if($systemNoticeCount > 0)
                                <span class="notification-pill">{{ $systemNoticeCount }}</span>
                            @endif
                        </div>

                        <div class="notification-menu-list">
                            @forelse($systemNoticeItems as $item)
                                <a href="{{ $item->url }}" class="notification-item {{ $item->is_unread ? 'is-unread' : '' }}">
                                    <span class="notification-item-icon">
                                        <i data-feather="{{ $item->icon }}" class="feather-sm"></i>
                                    </span>
                                    <span class="notification-item-copy">
                                        <span class="notification-item-meta">
                                            <span class="notification-item-tag">{{ $item->tag }}</span>
                                            <small>{{ optional($item->created_at)->diffForHumans() }}</small>
                                        </span>
                                        <strong>{{ $item->title }}</strong>
                                        <span>{{ $item->message }}</span>
                                    </span>
                                </a>
                            @empty
                                <div class="notification-empty">
                                    <strong>{{ __('Sem avisos do sistema') }}</strong>
                                    <span>{{ __('Quando houver mensagens importantes do sistema, elas aparecem aqui.') }}</span>
                                </div>
                            @endforelse
                        </div>

                        <div class="notification-menu-footer">
                            <a href="{{ route('notifications.index', ['filter' => 'announcements'], false) }}">{{ __('Ver avisos') }}</a>
                        </div>
                    </div>
                </li>
                <li class="nav-item dropdown d-none d-md-block">
                    <a class="nav-link dropdown-toggle waves-effect waves-dark position-relative header-icon-link header-icon-link-user" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{{ __('Notificações do usuário') }}">
                        <i data-feather="bell" class="feather-sm"></i>
                        @if($unreadNotificationCount > 0)
                            <span class="notification-badge notification-badge-user">{{ min($unreadNotificationCount, 99) }}</span>
                        @endif
                    </a>
                    <div class="dropdown-menu dropdown-menu-end notification-menu animated flipInY p-0">
                        <div class="notification-menu-head">
                            <div>
                                <strong>{{ __('Notificações') }}</strong>
                                <span>{{ __('Avisos e push enviados para sua conta') }}</span>
                            </div>
                            @if($unreadNotificationCount > 0)
                                <span class="notification-pill">{{ $unreadNotificationCount }}</span>
                            @endif
                        </div>

                        <div class="notification-menu-list">
                            @forelse($pushNotificationItems as $item)
                                <a href="{{ $item->open_url }}" class="notification-item {{ $item->is_unread ? 'is-unread' : '' }}">
                                    <span class="notification-item-icon">
                                        <i data-feather="{{ $item->icon }}" class="feather-sm"></i>
                                    </span>
                                    <span class="notification-item-copy">
                                        <span class="notification-item-meta">
                                            <span class="notification-item-tag">{{ $item->tag }}</span>
                                            <small>{{ optional($item->created_at)->diffForHumans() }}</small>
                                        </span>
                                        <strong>{{ $item->title }}</strong>
                                        <span>{{ $item->message }}</span>
                                    </span>
                                </a>
                            @empty
                                <div class="notification-empty">
                                    <strong>{{ __('Sem notificações do usuário') }}</strong>
                                    <span>{{ __('Quando houver pushes para sua conta, elas aparecem aqui.') }}</span>
                                </div>
                            @endforelse
                        </div>

                        <div class="notification-menu-footer">
                            <a href="{{ route('notifications.index', [], false) }}">{{ __('Abrir central de notificações') }}</a>
                        </div>
                    </div>
                </li>
				<!-- -------------------------------------------------------------- -->
				<!-- Profile -->
				<!-- -------------------------------------------------------------- -->
				<li class="nav-item dropdown">
					<a class="nav-link dropdown-toggle waves-effect waves-dark" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
						<img src="{{$profile}}" alt="{{ $users->name ?? __('Usuário') }}" width="30" class="profile-pic rounded-circle" onerror="this.onerror=null;this.src='{{ $profileFallback }}';"/>
					</a>
					<div class="dropdown-menu dropdown-menu-end user-dd animated flipInY">
						<div class="d-flex no-block align-items-center p-3 bg-primary text-white mb-2">
							<div class="">
								<img src="{{$profile}}" alt="{{ $users->name ?? __('Usuário') }}" class="rounded-circle" width="60" onerror="this.onerror=null;this.src='{{ $profileFallback }}';"/>
							</div>
							<div class="ms-2">
								<h4 class="mb-0 text-white">
                                    {{ $users->name ?? __('Usuário') }}
                                    @if($users && $users->plan)
                                        <span class="badge {{ $users->plan == 'Yoshi' ? 'bg-success' : ($users->plan == 'Mario' ? 'danger' : 'warning text-dark') }} ms-1" style="font-size: 0.65rem; vertical-align: middle;">
                                            {{ strtoupper($users->plan) }}
                                        </span>
                                    @endif
                                </h4>
								<p class="mb-0">{{ $users->email ?? '' }}</p>
							</div>

						</div>
						<a class="dropdown-item" href="{{route('profile')}}">
							<i data-feather="user" class="feather-sm text-info me-1 ms-1"></i> {{ __('Meu perfil') }}</a>
							<div class="dropdown-divider"></div>
							<h6 class="dropdown-header py-1"><i data-feather="globe" class="feather-sm me-1 ms-1"></i> {{ __('Idioma') }}</h6>
							@foreach(['pt' => 'Português', 'en' => 'English', 'es' => 'Español', 'fr' => 'Français', 'de' => 'Deutsch', 'it' => 'Italiano'] as $lc => $lname)
								<a class="dropdown-item d-flex align-items-center justify-content-between {{ app()->getLocale() === $lc ? 'active' : '' }}" href="{{ route('change.lang', $lc) }}">
									<span>{{ $lname }}</span>
									@if(app()->getLocale() === $lc)<i data-feather="check" class="feather-sm text-success"></i>@endif
								</a>
							@endforeach
						<div class="dropdown-divider"></div>
						<a class="dropdown-item" href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('frm-logoutheader').submit();">
							<i data-feather="log-out" class="feather-sm text-danger me-1 ms-1"></i> {{ __('Sair') }}</a>
					</div>
					<form id="frm-logoutheader" action="{{ route('logout') }}" method="POST" class="d-none">
						{{ csrf_field() }}
					</form>
				</li>
			</ul>
		</div>
	</nav>
</header>

<style>
    .brand-logo-single {
        display: block;
    }

    .header-mobile-actions {
        gap: .15rem;
    }

    .header-mobile-actions .nav-link {
        color: #fff;
        padding: .5rem .55rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: transparent !important;
    }

    .header-icon-link {
        border-radius: 999px;
        background: transparent !important;
        transition: background-color .18s ease, transform .18s ease, opacity .18s ease;
    }

    .header-icon-link:hover,
    .header-icon-link:focus {
        background: rgba(255, 255, 255, 0.12) !important;
        transform: translateY(-1px);
    }

    .header-mobile-actions .dropdown-toggle::after {
        display: none;
    }

    .notification-badge {
        position: absolute;
        top: 8px;
        right: 4px;
        min-width: 18px;
        height: 18px;
        padding: 0 5px;
        border-radius: 999px;
        background: #ffedf0;
        color: #b42318;
        border: 1px solid rgba(255,255,255,.65);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: .68rem;
        font-weight: 800;
        line-height: 1;
    }

    .notification-badge-system {
        background: #fff7ed;
        color: #c2410c;
    }

    .notification-badge-user {
        background: #ffedf0;
        color: #b42318;
    }

    .notification-menu {
        width: min(380px, calc(100vw - 1rem));
        border-radius: 18px;
        overflow: hidden;
        border: 1px solid #e7ecf3;
        box-shadow: 0 20px 48px rgba(15, 23, 42, 0.16);
        z-index: 10080;
    }

    .topbar,
    .topbar .top-navbar,
    .topbar .navbar-header,
    .topbar .navbar-collapse,
    .topbar .navbar-nav,
    .topbar .nav-item.dropdown {
        overflow: visible !important;
    }

    .topbar .nav-item.dropdown {
        position: relative;
    }

    .notification-menu-head,
    .notification-menu-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        padding: .95rem 1rem;
        background: #fff;
    }

    .notification-menu-head {
        border-bottom: 1px solid #edf1f7;
    }

    .notification-menu-head strong {
        display: block;
        color: #111827;
        font-size: .96rem;
    }

    .notification-menu-head span {
        display: block;
        color: #667085;
        font-size: .8rem;
        margin-top: .15rem;
    }

    .notification-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 28px;
        height: 28px;
        padding: 0 .45rem;
        border-radius: 999px;
        background: rgba(230, 0, 18, .08);
        color: #e60012;
        font-size: .78rem;
        font-weight: 800;
    }

    .notification-menu-list {
        max-height: min(70vh, 460px);
        overflow-y: auto;
        background: #fbfcff;
    }

    .notification-item {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: .8rem;
        padding: .9rem 1rem;
        text-decoration: none;
        border-bottom: 1px solid #edf1f7;
        color: inherit;
        background: transparent;
    }

    .notification-item:hover {
        background: #f6f9ff;
    }

    .notification-item.is-unread {
        background: #fff;
    }

    .notification-item-icon {
        width: 36px;
        height: 36px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        background: #eef4ff;
        color: #1d4ed8;
    }

    .notification-item-copy {
        min-width: 0;
        display: block;
    }

    .notification-item-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        margin-bottom: .2rem;
    }

    .notification-item-tag {
        display: inline-flex;
        align-items: center;
        min-height: 22px;
        padding: .18rem .45rem;
        border-radius: 999px;
        background: #fff;
        border: 1px solid #e3eaf4;
        color: #475467;
        font-size: .68rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .06em;
    }

    .notification-item-meta small {
        color: #98a2b3;
        white-space: nowrap;
    }

    .notification-item-copy strong {
        display: block;
        color: #111827;
        font-size: .9rem;
        line-height: 1.35;
    }

    .notification-item-copy > span:last-child {
        display: block;
        color: #667085;
        font-size: .82rem;
        line-height: 1.45;
        margin-top: .15rem;
    }

    .notification-empty {
        padding: 1rem;
        display: grid;
        gap: .25rem;
        color: #667085;
    }

    .notification-empty strong {
        color: #111827;
    }

    .notification-menu-footer {
        border-top: 1px solid #edf1f7;
    }

    .notification-menu-footer a {
        font-size: .84rem;
        font-weight: 700;
        color: #e60012;
        text-decoration: none;
    }

    body[data-theme="dark"] .notification-menu,
    body[data-theme="dark"] .notification-menu-head,
    body[data-theme="dark"] .notification-menu-footer,
    body[data-theme="dark"] .notification-menu-list,
    body[data-theme="dark"] .notification-item.is-unread {
        background: #162131;
        border-color: #2a394e;
    }

    body[data-theme="dark"] .notification-item {
        border-bottom-color: #243246;
    }

    body[data-theme="dark"] .notification-item:hover {
        background: #1b2a3d;
    }

    body[data-theme="dark"] .notification-menu-head strong,
    body[data-theme="dark"] .notification-item-copy strong,
    body[data-theme="dark"] .notification-empty strong {
        color: #ecf3ff;
    }

    body[data-theme="dark"] .notification-menu-head span,
    body[data-theme="dark"] .notification-item-copy > span:last-child,
    body[data-theme="dark"] .notification-empty,
    body[data-theme="dark"] .notification-item-meta small {
        color: #b7c6da;
    }

    body[data-theme="dark"] .notification-item-tag {
        background: #1f2f45;
        border-color: #31445b;
        color: #d5e2f5;
    }

    @media (max-width: 767.98px) {
        .topbar,
        header.topbar,
        .topbar .top-navbar,
        .topbar .navbar-header {
            position: relative !important;
            z-index: 10100 !important;
        }

        .topbar,
        .topbar .top-navbar,
        .topbar .navbar-header,
        .header-mobile-actions,
        .header-mobile-actions .dropdown {
            overflow: visible !important;
        }

        .header-mobile-actions .dropdown-toggle {
            position: relative;
            z-index: 2;
        }

        .header-mobile-actions .notification-menu {
            position: fixed !important;
            inset: 64px .5rem auto .5rem !important;
            width: auto !important;
            max-width: none !important;
            margin: 0;
            transform: none !important;
            z-index: 10120 !important;
        }

        .header-mobile-actions .notification-menu-list {
            max-height: min(65vh, 420px);
        }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const toggleButtons = Array.from(document.querySelectorAll('.theme-toggle-btn'));
        const themeIcons = Array.from(document.querySelectorAll('[data-theme-icon]'));
        const body = document.body;
        const modeKey = 'npshop_theme_mode';
        const legacyKey = 'npshop_theme';
        const forceAutoKey = 'npshop_theme_forced_auto_v1';
        const media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

        function normalizeMode(mode) {
            if (mode === 'dark' || mode === 'light' || mode === 'auto') return mode;
            return 'auto';
        }

        function getThemeMode() {
            if (!localStorage.getItem(forceAutoKey)) {
                localStorage.setItem(modeKey, 'auto');
                localStorage.setItem(forceAutoKey, '1');
            }
            const mode = localStorage.getItem(modeKey);
            if (mode) return normalizeMode(mode);
            const legacy = localStorage.getItem(legacyKey);
            return (legacy === 'dark' || legacy === 'light') ? legacy : 'auto';
        }

        function getSystemTheme() {
            return media && media.matches ? 'dark' : 'light';
        }

        function resolveTheme(mode) {
            return mode === 'auto' ? getSystemTheme() : mode;
        }

        function syncThemeIcons(effectiveTheme) {
            themeIcons.forEach(function (icon) {
                icon.setAttribute('data-feather', effectiveTheme === 'dark' ? 'sun' : 'moon');
            });
            if (window.feather) feather.replace();
        }

        function applyTheme(mode, persist = true) {
            const normalizedMode = normalizeMode(mode);
            const effectiveTheme = resolveTheme(normalizedMode);
            const root = document.documentElement;
            const bgColor = effectiveTheme === 'dark' ? '#121820' : '#f6f8fc';
            const themeMeta = document.getElementById('nps-theme-color-meta');

            body.setAttribute('data-theme-mode', normalizedMode);
            body.setAttribute('data-theme', effectiveTheme);
            body.setAttribute('data-bs-theme', effectiveTheme);
            body.classList.toggle('dark', effectiveTheme === 'dark');
            root.setAttribute('data-theme-mode', normalizedMode);
            root.setAttribute('data-theme', effectiveTheme);
            root.setAttribute('data-bs-theme', effectiveTheme);
            root.style.backgroundColor = bgColor;
            if (themeMeta) {
                themeMeta.setAttribute('content', bgColor);
            }

            if (persist) {
                localStorage.setItem(modeKey, normalizedMode);
                // legacy key remains with resolved theme for backwards compatibility
                localStorage.setItem(legacyKey, effectiveTheme);
            }

            syncThemeIcons(effectiveTheme);
            document.dispatchEvent(new CustomEvent('npshop:theme-changed', {
                detail: { mode: normalizedMode, theme: effectiveTheme }
            }));
            return { mode: normalizedMode, theme: effectiveTheme };
        }

        const initialMode = getThemeMode();
        applyTheme(initialMode, false);

        if (media && typeof media.addEventListener === 'function') {
            media.addEventListener('change', function () {
                if (getThemeMode() === 'auto') {
                    applyTheme('auto', false);
                }
            });
        } else if (media && typeof media.addListener === 'function') {
            media.addListener(function () {
                if (getThemeMode() === 'auto') {
                    applyTheme('auto', false);
                }
            });
        }

        window.NPS = window.NPS || {};
        window.NPS.theme = {
            apply: function (mode) { return applyTheme(mode, true); },
            getMode: getThemeMode,
            getResolvedTheme: function () { return resolveTheme(getThemeMode()); },
        };

        toggleButtons.forEach(function (toggleBtn) {
            toggleBtn.addEventListener('click', function() {
                const currentResolved = resolveTheme(getThemeMode());
                const next = currentResolved === 'dark' ? 'light' : 'dark';
                applyTheme(next, true);
            });
        });

    });
</script>
