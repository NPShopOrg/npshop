@extends('layouts.admin')
@section('title', __('Novidades e amigos'))

@section('content')
    <style>
        .social-page { max-width: 900px; margin: 0 auto; }
        .social-hero { border-radius: 24px; color: #fff; padding: 1.4rem 1.5rem; margin-bottom: 1.4rem;
            background: radial-gradient(130% 150% at 0% 0%, #e60012 0%, #7a0a13 45%, #0f172a 100%);
            box-shadow: 0 22px 50px rgba(15, 23, 42, .22); display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .social-hero h1 { font-size: 1.5rem; font-weight: 800; margin: 0; letter-spacing: -.02em; display: flex; align-items: center; gap: .55rem; }
        .social-hero p { opacity: .85; margin: .2rem 0 0; font-size: .9rem; }
        .social-hero .social-actions { margin-left: auto; display: flex; gap: .5rem; flex-wrap: wrap; }
        .social-hero .social-actions a { background: rgba(255, 255, 255, .16); border: 1px solid rgba(255, 255, 255, .22);
            color: #fff; border-radius: 999px; padding: .45rem 1rem; font-weight: 700; font-size: .85rem; text-decoration: none;
            display: inline-flex; align-items: center; gap: .4rem; transition: background .15s ease; }
        .social-hero .social-actions a:hover { background: rgba(255, 255, 255, .28); }
        @media (max-width: 575px) { .social-hero h1 { font-size: 1.25rem; } .social-hero .social-actions { width: 100%; margin-left: 0; } }
    </style>

    <div class="social-page">
        <div class="social-hero">
            <div>
                <h1><i class="bi bi-rss-fill"></i>{{ __('Novidades e amigos') }}</h1>
                <p>{{ __('Notícias da NPShop e o que a sua rede andou jogando e conquistando.') }}</p>
            </div>
            <div class="social-actions">
                <a href="{{ route('friends.index') }}"><i class="bi bi-people-fill"></i>{{ __('Amigos') }}</a>
                <a href="{{ route('posts.index') }}"><i class="bi bi-chat-square-text-fill"></i>{{ __('Mural') }}</a>
            </div>
        </div>

        @include('home.partials.social_activity')
    </div>
@endsection
