@if (!empty($pinnedAnnouncement))
    <style>
        .nps-global-announcement-wrap {
            padding: 1rem 1rem 0;
        }

        .nps-global-announcement {
            max-width: 1480px;
            margin: 0 auto;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem 1.1rem;
            border: 1px solid rgba(146, 64, 14, 0.18);
            border-radius: 18px;
            background: linear-gradient(135deg, #fff7ed 0%, #fffbeb 100%);
            box-shadow: 0 16px 40px rgba(120, 53, 15, 0.08);
            color: #7c2d12;
        }

        .nps-global-announcement__copy {
            min-width: 0;
        }

        .nps-global-announcement__eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            margin-bottom: 0.55rem;
            padding: 0.3rem 0.65rem;
            border-radius: 999px;
            background: rgba(251, 191, 36, 0.18);
            color: #9a3412;
            font-size: 0.76rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .nps-global-announcement__title {
            margin: 0 0 0.45rem;
            font-size: 1.05rem;
            font-weight: 800;
            color: #7c2d12;
        }

        .nps-global-announcement__message,
        .nps-global-announcement__details {
            margin: 0;
            max-width: 900px;
            line-height: 1.55;
        }

        .nps-global-announcement__message {
            font-weight: 700;
            color: #7c2d12;
        }

        .nps-global-announcement__details {
            margin-top: 0.35rem;
            color: rgba(124, 45, 18, 0.92);
        }

        .nps-global-announcement__action {
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0.8rem 1rem;
            border-radius: 999px;
            background: #9a3412;
            color: #fff;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            transition: transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
        }

        .nps-global-announcement__action:hover,
        .nps-global-announcement__action:focus {
            color: #fff;
            background: #7c2d12;
            transform: translateY(-1px);
            box-shadow: 0 12px 24px rgba(124, 45, 18, 0.22);
            text-decoration: none;
        }

        @media (max-width: 767.98px) {
            .nps-global-announcement-wrap {
                padding: 0.8rem 0.8rem 0;
            }

            .nps-global-announcement {
                flex-direction: column;
                padding: 0.95rem;
                border-radius: 16px;
            }

            .nps-global-announcement__action {
                width: 100%;
            }
        }
    </style>

    <div class="nps-global-announcement-wrap">
        <section class="nps-global-announcement" role="region" aria-label="{{ __('Comunicado importante') }}">
            <div class="nps-global-announcement__copy">
                <span class="nps-global-announcement__eyebrow">{{ __('Comunicado fixo') }}</span>
                <h2 class="nps-global-announcement__title">{{ $pinnedAnnouncement['title'] }}</h2>
                <p class="nps-global-announcement__message">{{ $pinnedAnnouncement['message'] }}</p>
                <p class="nps-global-announcement__details">{{ $pinnedAnnouncement['details'] }}</p>
            </div>

            @if (!empty($pinnedAnnouncement['url']))
                <a href="{{ $pinnedAnnouncement['url'] }}" class="nps-global-announcement__action">
                    {{ $pinnedAnnouncement['cta'] }}
                </a>
            @endif
        </section>
    </div>
@endif
