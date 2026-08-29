@extends('layouts.admin')
@section('title', __('Central de notificações'))

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Notificações') }}</li>
@endsection

@section('content')
    <style>
        .notifications-page {
            display: grid;
            gap: 1rem;
            padding-bottom: 1rem;
        }

        .notifications-hero,
        .notifications-panel {
            border-radius: 22px;
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            border: 1px solid #e7ecf3;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
        }

        .notifications-hero {
            padding: 1.15rem;
        }

        .notifications-hero-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .notifications-hero h2 {
            margin: 0;
            color: #111827;
            font-size: clamp(1.45rem, 2.5vw, 2rem);
            font-weight: 800;
            letter-spacing: -.03em;
        }

        .notifications-hero p {
            margin: .35rem 0 0;
            color: #667085;
            max-width: 56ch;
        }

        .notifications-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .9rem;
        }

        .notifications-stat {
            padding: .95rem 1rem;
            border-radius: 18px;
            background: #f8fafc;
            border: 1px solid #e7ecf3;
        }

        .notifications-stat span {
            display: block;
            color: #667085;
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .08em;
            font-weight: 700;
        }

        .notifications-stat strong {
            display: block;
            color: #111827;
            font-size: 1.55rem;
            font-weight: 800;
            margin-top: .28rem;
        }

        .notifications-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .notification-filters {
            display: flex;
            flex-wrap: wrap;
            gap: .55rem;
        }

        .notification-filter {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
            padding: .5rem .85rem;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #dbe4f1;
            color: #334155;
            text-decoration: none;
            font-weight: 700;
            font-size: .84rem;
        }

        .notification-filter.is-active {
            background: rgba(230, 0, 18, .08);
            border-color: rgba(230, 0, 18, .22);
            color: #e60012;
        }

        .notifications-panel {
            padding: 1.15rem;
        }

        .notifications-panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .notifications-panel-head h3 {
            margin: 0;
            color: #111827;
            font-size: 1.1rem;
            font-weight: 800;
            letter-spacing: -.02em;
        }

        .notifications-panel-head p {
            margin: .25rem 0 0;
            color: #667085;
            font-size: .9rem;
        }

        .notification-list {
            display: grid;
            gap: .85rem;
        }

        .notification-card {
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: .85rem;
            align-items: center;
            padding: .95rem 1rem;
            border-radius: 18px;
            background: #f8fafc;
            border: 1px solid #e7ecf3;
        }

        .notification-card.is-unread {
            background: #fff;
            border-color: #dbe4f1;
            box-shadow: 0 10px 22px rgba(15, 23, 42, 0.05);
        }

        .notification-card-icon {
            width: 42px;
            height: 42px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            background: #eef4ff;
            color: #1d4ed8;
        }

        .notification-card-copy {
            min-width: 0;
        }

        .notification-card-meta {
            display: flex;
            align-items: center;
            gap: .55rem;
            flex-wrap: wrap;
            margin-bottom: .3rem;
        }

        .notification-tag {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: .2rem .5rem;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #dbe4f1;
            color: #475467;
            font-size: .7rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
        }

        .notification-source,
        .notification-date {
            color: #98a2b3;
            font-size: .78rem;
        }

        .notification-card-copy strong {
            display: block;
            color: #111827;
            font-size: .94rem;
            line-height: 1.35;
        }

        .notification-card-copy p {
            margin: .2rem 0 0;
            color: #667085;
            font-size: .86rem;
            line-height: 1.5;
        }

        .notification-card-actions {
            display: flex;
            align-items: center;
            gap: .55rem;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .notification-empty {
            padding: 1rem;
            border-radius: 18px;
            background: #f8fafc;
            border: 1px dashed #d7e1ee;
            color: #667085;
        }

        .notification-empty strong {
            display: block;
            color: #111827;
            margin-bottom: .2rem;
        }

        @media (max-width: 767.98px) {
            .notifications-stats {
                grid-template-columns: 1fr;
            }

            .notification-card {
                grid-template-columns: auto 1fr;
            }

            .notification-card-actions {
                grid-column: 1 / -1;
                justify-content: flex-start;
                padding-left: calc(42px + .85rem);
            }
        }
    </style>

    <div class="notifications-page">
        <section class="notifications-hero">
            <div class="notifications-hero-head">
                <div>
                    <h2>{{ __('Central de notificações') }}</h2>
                    <p>{{ __('Avisos ativos do sistema e histórico dos pushes enviados para sua conta, sempre com link para o que está acontecendo.') }}</p>
                </div>
                @if(($stats['unread_push'] ?? 0) > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="btn btn-light border">{{ __('Marcar pushes como lidos') }}</button>
                    </form>
                @endif
            </div>

            <div class="notifications-stats">
                <div class="notifications-stat">
                    <span>{{ __('Ativas') }}</span>
                    <strong>{{ (int) ($stats['active'] ?? 0) }}</strong>
                </div>
                <div class="notifications-stat">
                    <span>{{ __('Histórico') }}</span>
                    <strong>{{ (int) ($stats['history'] ?? 0) }}</strong>
                </div>
                <div class="notifications-stat">
                    <span>{{ __('Push não lidas') }}</span>
                    <strong>{{ (int) ($stats['unread_push'] ?? 0) }}</strong>
                </div>
            </div>
        </section>

        <section class="notifications-panel">
            <div class="notifications-toolbar">
                <div class="notification-filters">
                    @php
                        $filters = [
                            'all' => __('Todas'),
                            'unread' => __('Não lidas'),
                            'system' => __('Sistema'),
                            'news' => __('Novidades'),
                            'announcements' => __('Avisos'),
                        ];
                    @endphp
                    @foreach($filters as $key => $label)
                        <a href="{{ route('notifications.index', ['filter' => $key]) }}"
                           class="notification-filter {{ $filter === $key ? 'is-active' : '' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="notifications-panel">
            <div class="notifications-panel-head">
                <div>
                    <h3>{{ __('Ativas') }}</h3>
                    <p>{{ __('Avisos correntes e pushes ainda não lidas.') }}</p>
                </div>
            </div>

            @if($activeItems->isNotEmpty())
                <div class="notification-list">
                    @foreach($activeItems as $item)
                        <div class="notification-card {{ $item->is_unread ? 'is-unread' : '' }}">
                            <span class="notification-card-icon">
                                <i data-feather="{{ $item->icon }}" class="feather-sm"></i>
                            </span>
                            <div class="notification-card-copy">
                                <div class="notification-card-meta">
                                    <span class="notification-tag">{{ $item->tag }}</span>
                                    <span class="notification-source">{{ $item->source }}</span>
                                    <span class="notification-date">{{ optional($item->created_at)->diffForHumans() }}</span>
                                </div>
                                <strong>{{ $item->title }}</strong>
                                <p>{{ $item->message }}</p>
                            </div>
                            <div class="notification-card-actions">
                                @if($item->read_url)
                                    @if($item->kind === 'push')
                                        <a href="{{ route('push.go', ['id' => (int) str_replace('push-', '', $item->key), 'redirect_to' => $item->url]) }}" class="btn btn-sm btn-primary">{{ __('Abrir') }}</a>
                                    @else
                                        <a href="{{ $item->url }}" class="btn btn-sm btn-primary">{{ __('Abrir') }}</a>
                                    @endif
                                    <form method="POST" action="{{ $item->read_url }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-light border">{{ __('Marcar lida') }}</button>
                                    </form>
                                @else
                                    <a href="{{ $item->url }}" class="btn btn-sm btn-primary">{{ __('Abrir') }}</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="notification-empty">
                    <strong>{{ __('Nenhuma notificação ativa') }}</strong>
                    <span>{{ __('Quando houver avisos do sistema ou pushes novas, elas aparecem aqui.') }}</span>
                </div>
            @endif
        </section>

        <section class="notifications-panel">
            <div class="notifications-panel-head">
                <div>
                    <h3>{{ __('Histórico') }}</h3>
                    <p>{{ __('Pushes já visualizadas, ainda com acesso rápido ao destino original.') }}</p>
                </div>
            </div>

            @if($historyItems->isNotEmpty())
                <div class="notification-list">
                    @foreach($historyItems as $item)
                        <div class="notification-card">
                            <span class="notification-card-icon">
                                <i data-feather="{{ $item->icon }}" class="feather-sm"></i>
                            </span>
                            <div class="notification-card-copy">
                                <div class="notification-card-meta">
                                    <span class="notification-tag">{{ $item->tag }}</span>
                                    <span class="notification-source">{{ $item->source }}</span>
                                    <span class="notification-date">{{ optional($item->created_at)->diffForHumans() }}</span>
                                </div>
                                <strong>{{ $item->title }}</strong>
                                <p>{{ $item->message }}</p>
                            </div>
                            <div class="notification-card-actions">
                                <a href="{{ $item->url }}" class="btn btn-sm btn-light border">{{ __('Abrir') }}</a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="notification-empty">
                    <strong>{{ __('Sem histórico para este filtro') }}</strong>
                    <span>{{ __('As notificações já lidas aparecem aqui para consulta posterior.') }}</span>
                </div>
            @endif
        </section>
    </div>
@endsection
