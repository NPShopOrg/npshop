(function () {
    if (window.__NPS_PWA_RUNTIME__) return;
    window.__NPS_PWA_RUNTIME__ = true;
    window.NPS = window.NPS || {};
    window.NPS.swRegistrationPromise = window.NPS.swRegistrationPromise || null;

    // PWA page caching stays disabled (the SW has a no-op fetch handler), but we
    // keep a registered service worker so Web Push (notifications) can work.
    async function ensureServiceWorker() {
        if (!('serviceWorker' in navigator)) return null;

        // Drop any stale caches left behind by older SW versions.
        try {
            if ('caches' in window) {
                const keys = await caches.keys();
                await Promise.all(keys.map((key) => caches.delete(key).catch(() => false)));
            }
        } catch (_) {
        }

        try {
            const registration = await navigator.serviceWorker.register('/service-worker.js', {scope: '/'});
            return registration;
        } catch (_) {
            return null;
        }
    }

    window.NPS.swRegistrationPromise = ensureServiceWorker();
    window.NPS.ensureServiceWorker = function () {
        if (!window.NPS.swRegistrationPromise) {
            window.NPS.swRegistrationPromise = ensureServiceWorker();
        }
        return window.NPS.swRegistrationPromise;
    };
    // Backward-compatible alias: callers expect a Promise resolving to the registration.
    window.NPS.disableServiceWorkerCaching = window.NPS.ensureServiceWorker;

    const doc = document.documentElement;
    const isStandalone = Boolean(
        (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
        window.navigator.standalone
    );
    const isIOS = /iphone|ipad|ipod/i.test(navigator.userAgent || '');
    const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent || '');
    const canInstall = typeof window.canInstallPwa === 'function' && window.canInstallPwa();
    const iosInstallHintKey = 'nps:pwa:ios-install-hint:v1';
    const lastRouteKey = 'nps:pwa:last-route:v1';
    const routeFreshnessMs = 1000 * 60 * 60 * 8; // 8h
    const scrollKeyPrefix = 'nps:pwa:scroll:v1:';
    const blockedRoutePattern = /^\/(?:logout|login|register|password|device)(?:\/|$)/i;
    const offlineQueueKey = 'nps:pwa:offline-actions:v1';
    const offlineQueueMax = 40;

    doc.classList.toggle('nps-standalone', isStandalone);

    function currentPath() {
        return `${window.location.pathname || '/'}${window.location.search || ''}${window.location.hash || ''}`;
    }

    function isRestorablePath(path) {
        if (!path || typeof path !== 'string') return false;
        if (!path.startsWith('/')) return false;
        return !blockedRoutePattern.test(path);
    }

    function saveCurrentRoute() {
        const path = currentPath();
        if (!isRestorablePath(path)) return;
        try {
            localStorage.setItem(lastRouteKey, JSON.stringify({path, ts: Date.now()}));
        } catch (_) {
        }
    }

    function maybeResumeLastRoute() {
        if (!isStandalone) return;
        const sourcePwa = /[?&]source=pwa\b/.test(window.location.search || '');
        const startLikePath = window.location.pathname === '/' || window.location.pathname === '/dashboard';
        if (!sourcePwa || !startLikePath) return;

        try {
            const raw = localStorage.getItem(lastRouteKey);
            if (!raw) return;
            const payload = JSON.parse(raw);
            const lastPath = String(payload && payload.path ? payload.path : '');
            const ts = Number(payload && payload.ts ? payload.ts : 0);
            if (!isRestorablePath(lastPath)) return;
            if (!ts || (Date.now() - ts) > routeFreshnessMs) return;
            if (lastPath === currentPath()) return;
            window.location.replace(lastPath);
        } catch (_) {
        }
    }

    let scrollTicking = false;
    function scrollStorageKey() {
        return `${scrollKeyPrefix}${window.location.pathname || '/'}`;
    }

    function persistScrollPosition() {
        if (!isStandalone) return;
        try {
            sessionStorage.setItem(scrollStorageKey(), String(window.scrollY || 0));
        } catch (_) {
        }
    }

    function restoreScrollPosition() {
        if (!isStandalone) return;
        try {
            const raw = sessionStorage.getItem(scrollStorageKey());
            if (!raw) return;
            const y = Math.max(0, Number(raw) || 0);
            requestAnimationFrame(() => window.scrollTo(0, y));
        } catch (_) {
        }
    }

    maybeResumeLastRoute();

    function notify(type, message) {
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
        }
    }

    function getOfflineQueue() {
        try {
            const raw = localStorage.getItem(offlineQueueKey);
            if (!raw) return [];
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    }

    function setOfflineQueue(queue) {
        try {
            const normalized = Array.isArray(queue) ? queue.slice(-offlineQueueMax) : [];
            localStorage.setItem(offlineQueueKey, JSON.stringify(normalized));
            window.dispatchEvent(new CustomEvent('nps:pwa-offline-queue-change', {
                detail: {count: normalized.length},
            }));
        } catch (_) {
        }
    }

    function enqueueOfflineAction(action) {
        if (!action || typeof action !== 'object') return 0;
        const queue = getOfflineQueue();
        queue.push({
            id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
            url: String(action.url || ''),
            method: String(action.method || 'POST').toUpperCase(),
            headers: action.headers && typeof action.headers === 'object' ? action.headers : {},
            body: typeof action.body === 'string' ? action.body : '',
            credentials: 'same-origin',
            createdAt: Date.now(),
            retries: 0,
        });
        setOfflineQueue(queue);
        return queue.length;
    }

    async function flushOfflineQueue() {
        if (!navigator.onLine) return {processed: 0, remaining: getOfflineQueue().length};
        const queue = getOfflineQueue();
        if (!queue.length) return {processed: 0, remaining: 0};

        const keep = [];
        let processed = 0;

        for (const item of queue) {
            if (!item || !item.url) continue;
            const method = String(item.method || 'POST').toUpperCase();
            if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) continue;

            try {
                const response = await fetch(item.url, {
                    method,
                    headers: item.headers || {},
                    body: item.body || undefined,
                    credentials: 'same-origin',
                });
                if (!response.ok) {
                    if (response.status >= 500 || response.status === 429 || response.status === 408) {
                        item.retries = Number(item.retries || 0) + 1;
                        if (item.retries < 3) keep.push(item);
                    }
                    continue;
                }
                processed += 1;
            } catch (_) {
                item.retries = Number(item.retries || 0) + 1;
                if (item.retries < 3) keep.push(item);
            }
        }

        setOfflineQueue(keep);
        return {processed, remaining: keep.length};
    }

    const style = document.createElement('style');
    style.textContent = `
        .nps-offline-banner, .nps-update-banner {
            position: fixed;
            left: 50%;
            transform: translateX(-50%) translateY(16px);
            background: rgba(17, 24, 39, .94);
            color: #f8fafc;
            border: 1px solid rgba(148, 163, 184, .35);
            border-radius: 999px;
            padding: 8px 14px;
            font-size: .82rem;
            font-weight: 700;
            box-shadow: 0 10px 30px rgba(2, 6, 23, .35);
            opacity: 0;
            pointer-events: none;
            transition: opacity .2s ease, transform .2s ease;
            z-index: 2147483600;
            max-width: calc(100vw - 24px);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .nps-offline-banner {
            bottom: calc(14px + env(safe-area-inset-bottom));
        }

        .nps-update-banner {
            top: calc(12px + env(safe-area-inset-top));
            transform: translateX(-50%) translateY(-12px);
            white-space: normal;
            display: flex;
            align-items: center;
            gap: .6rem;
            max-width: min(520px, calc(100vw - 24px));
            border-radius: 14px;
            padding: 9px 12px;
        }

        .nps-offline-banner.is-visible,
        .nps-update-banner.is-visible {
            opacity: 1;
            pointer-events: auto;
            transform: translateX(-50%) translateY(0);
        }

        .nps-update-banner .btn,
        .nps-install-card .btn {
            border: 0;
            border-radius: 999px;
            padding: 6px 10px;
            font-size: .75rem;
            font-weight: 700;
            cursor: pointer;
        }

        .nps-update-banner .btn-primary,
        .nps-install-card .btn-primary {
            background: #2563eb;
            color: #fff;
        }

        .nps-update-banner .btn-ghost,
        .nps-install-card .btn-ghost {
            background: rgba(148, 163, 184, .2);
            color: #f8fafc;
        }

        .nps-install-card {
            position: fixed;
            right: 12px;
            bottom: calc(16px + env(safe-area-inset-bottom));
            z-index: 2147483599;
            width: min(320px, calc(100vw - 24px));
            background: rgba(15, 23, 42, .97);
            color: #f8fafc;
            border: 1px solid rgba(148, 163, 184, .26);
            border-radius: 16px;
            box-shadow: 0 14px 34px rgba(2, 6, 23, .42);
            padding: 12px;
            display: none;
        }

        .nps-install-card.is-visible {
            display: block;
        }

        .nps-install-card h6 {
            margin: 0 0 4px;
            font-size: .88rem;
            font-weight: 800;
        }

        .nps-install-card p {
            margin: 0;
            font-size: .78rem;
            line-height: 1.4;
            color: #cbd5e1;
        }

        .nps-install-card .actions {
            margin-top: 10px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .nps-offline-queue-pill {
            position: fixed;
            right: 12px;
            bottom: calc(84px + env(safe-area-inset-bottom));
            z-index: 2147483598;
            display: none;
            align-items: center;
            gap: .4rem;
            border: 1px solid rgba(148, 163, 184, .35);
            border-radius: 999px;
            padding: 8px 11px;
            font-size: .76rem;
            font-weight: 800;
            background: rgba(30, 41, 59, .96);
            color: #f8fafc;
            box-shadow: 0 12px 28px rgba(2, 6, 23, .36);
            cursor: pointer;
            user-select: none;
        }

        .nps-offline-queue-pill.is-visible {
            display: inline-flex;
        }

        .nps-offline-queue-pill .dot {
            width: .5rem;
            height: .5rem;
            border-radius: 999px;
            background: #f59e0b;
            box-shadow: 0 0 0 4px rgba(245, 158, 11, .24);
        }
    `;
    document.head.appendChild(style);

    const offlineBanner = document.createElement('div');
    offlineBanner.className = 'nps-offline-banner';
    offlineBanner.textContent = 'Sem conexão. Algumas ações ficarão indisponíveis.';
    document.body.appendChild(offlineBanner);

    const updateBanner = document.createElement('div');
    updateBanner.className = 'nps-update-banner';
    updateBanner.innerHTML = `
        <span>Nova versão do app disponível.</span>
        <button class="btn btn-primary" type="button" data-nps-update="apply">Atualizar</button>
        <button class="btn btn-ghost" type="button" data-nps-update="dismiss">Depois</button>
    `;
    document.body.appendChild(updateBanner);

    const installCard = document.createElement('div');
    installCard.className = 'nps-install-card';
    installCard.innerHTML = `
        <h6>Instalar NPShop</h6>
        <p data-nps-install-text>Use como app nativo com tela cheia e abertura mais rápida.</p>
        <div class="actions">
            <button class="btn btn-primary" type="button" data-nps-install="action">Instalar</button>
            <button class="btn btn-ghost" type="button" data-nps-install="dismiss">Agora não</button>
        </div>
    `;
    document.body.appendChild(installCard);

    const queuePill = document.createElement('button');
    queuePill.type = 'button';
    queuePill.className = 'nps-offline-queue-pill';
    queuePill.innerHTML = '<span class="dot" aria-hidden="true"></span><span data-nps-queue-label>Pendentes: 0</span>';
    document.body.appendChild(queuePill);

    function renderQueuePill() {
        const count = getOfflineQueue().length;
        const label = queuePill.querySelector('[data-nps-queue-label]');
        if (label) {
            label.textContent = count === 1 ? '1 ação pendente' : `${count} ações pendentes`;
        }
        queuePill.classList.toggle('is-visible', count > 0);
        queuePill.setAttribute('aria-label', count > 0
            ? `Existem ${count} ações pendentes para envio`
            : 'Sem ações pendentes'
        );
    }

    function updateOnlineState() {
        const online = navigator.onLine;
        doc.classList.toggle('nps-offline', !online);
        offlineBanner.classList.toggle('is-visible', !online);
    }

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? String(meta.content || '') : '';
    }

    function toUrlEncodedBody(form) {
        const formData = new FormData(form);
        const params = new URLSearchParams();
        formData.forEach((value, key) => {
            if (typeof value === 'string') {
                params.append(key, value);
            }
        });
        return params.toString();
    }

    function showInstallCard(kind) {
        if (isStandalone) return;
        if (kind === 'ios') {
            if (!isIOS || !isSafari || localStorage.getItem(iosInstallHintKey)) return;
            installCard.querySelector('[data-nps-install-text]').textContent =
                'No iPhone: toque em Compartilhar e depois em "Adicionar à Tela de Início".';
            installCard.querySelector('[data-nps-install="action"]').textContent = 'Como instalar';
            installCard.dataset.kind = 'ios';
            installCard.classList.add('is-visible');
            return;
        }

        if (kind === 'android' && canInstall) {
            installCard.querySelector('[data-nps-install-text]').textContent =
                'Use como app nativo com tela cheia e abertura mais rápida.';
            installCard.querySelector('[data-nps-install="action"]').textContent = 'Instalar';
            installCard.dataset.kind = 'android';
            installCard.classList.add('is-visible');
        }
    }

    function hideInstallCard() {
        installCard.classList.remove('is-visible');
    }

    updateOnlineState();
    window.addEventListener('online', updateOnlineState, {passive: true});
    window.addEventListener('offline', updateOnlineState, {passive: true});
    window.addEventListener('online', () => {
        flushOfflineQueue().then((result) => {
            if (result && result.processed > 0) {
                notify('success', `Ações pendentes enviadas: ${result.processed}.`);
            }
            if (result && result.remaining > 0) {
                notify('warning', `Ainda restam ${result.remaining} ações pendentes.`);
            }
            renderQueuePill();
        }).catch(() => {});
    }, {passive: true});
    window.addEventListener('pageshow', () => {
        restoreScrollPosition();
    }, {passive: true});
    window.addEventListener('pagehide', () => {
        persistScrollPosition();
        saveCurrentRoute();
    }, {passive: true});
    window.addEventListener('beforeunload', saveCurrentRoute, {passive: true});
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            persistScrollPosition();
            saveCurrentRoute();
        }
    }, {passive: true});
    window.addEventListener('scroll', () => {
        if (scrollTicking) return;
        scrollTicking = true;
        requestAnimationFrame(() => {
            persistScrollPosition();
            scrollTicking = false;
        });
    }, {passive: true});

    queuePill.addEventListener('click', () => {
        if (!navigator.onLine) {
            notify('warning', 'Sem conexão. As ações serão enviadas quando a internet voltar.');
            return;
        }
        flushOfflineQueue().then((result) => {
            if (result && result.processed > 0) {
                notify('success', `Ações pendentes enviadas: ${result.processed}.`);
            } else {
                notify('info', 'Nenhuma ação pendente para sincronizar.');
            }
            renderQueuePill();
        }).catch(() => {
            notify('error', 'Não foi possível sincronizar as ações pendentes agora.');
        });
    });

    window.addEventListener('nps:pwa-offline-queue-change', renderQueuePill, {passive: true});
    window.addEventListener('storage', (event) => {
        if (event.key === offlineQueueKey) {
            renderQueuePill();
        }
    }, {passive: true});

    window.addEventListener('nps:pwa-install-available', () => {
        showInstallCard('android');
    });
    window.addEventListener('nps:pwa-installed', hideInstallCard);
    window.addEventListener('nps:pwa-install-dismissed', hideInstallCard);

    if (!canInstall) {
        showInstallCard('ios');
    }

    installCard.addEventListener('click', async (event) => {
        const action = event.target && event.target.getAttribute ? event.target.getAttribute('data-nps-install') : '';
        if (!action) return;

        if (action === 'dismiss') {
            if (installCard.dataset.kind === 'ios') {
                localStorage.setItem(iosInstallHintKey, '1');
            }
            hideInstallCard();
            return;
        }

        if (installCard.dataset.kind === 'android' && typeof window.showPwaInstall === 'function') {
            const installed = await window.showPwaInstall();
            if (installed) {
                hideInstallCard();
            }
            return;
        }

        if (installCard.dataset.kind === 'ios') {
            localStorage.setItem(iosInstallHintKey, '1');
            hideInstallCard();
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.getAttribute('data-offline-queue') !== '1') return;
        if (navigator.onLine) return;

        const method = String((form.getAttribute('method') || 'POST')).toUpperCase();
        if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) return;
        const enctype = String(form.getAttribute('enctype') || '').toLowerCase();
        if (enctype.includes('multipart/form-data')) {
            notify('warning', 'Sem conexão. Este envio com arquivo não pode ser enfileirado.');
            event.preventDefault();
            return;
        }

        const action = form.getAttribute('action') || window.location.href;
        const headers = {
            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
            'Accept': 'application/json, text/plain, */*',
        };
        const csrf = getCsrfToken();
        if (csrf) headers['X-CSRF-TOKEN'] = csrf;

        const body = toUrlEncodedBody(form);
        event.preventDefault();
        const count = enqueueOfflineAction({url: action, method, headers, body});
        notify('info', `Sem conexão. Ação salva para envio automático (${count} pendente(s)).`);
    }, true);

    window.NPS.offlineQueue = {
        enqueue(action) {
            return enqueueOfflineAction(action);
        },
        flush() {
            return flushOfflineQueue();
        },
        size() {
            return getOfflineQueue().length;
        },
        list() {
            return getOfflineQueue();
        },
        clear() {
            setOfflineQueue([]);
            return 0;
        },
    };

    if (navigator.onLine) {
        setTimeout(() => {
            flushOfflineQueue().then(() => renderQueuePill()).catch(() => {});
        }, 1200);
    }
    renderQueuePill();

    function isEligibleLink(anchor) {
        if (!anchor) return false;
        if (anchor.target && anchor.target !== '_self') return false;
        if (anchor.hasAttribute('download')) return false;
        if ((anchor.getAttribute('rel') || '').includes('external')) return false;
        if (anchor.dataset.noTransition === '1') return false;
        if (!anchor.href) return false;

        const target = new URL(anchor.href, window.location.href);
        if (target.origin !== window.location.origin) return false;
        if (target.pathname === window.location.pathname && target.search === window.location.search) return false;
        if (target.pathname.startsWith('/logout')) return false;
        return true;
    }

    function isInternalUrl(href) {
        if (!href) return false;
        try {
            const target = new URL(href, window.location.href);
            return target.origin === window.location.origin;
        } catch (_) {
            return false;
        }
    }

    const prefetched = new Set();
    function postToSw(message) {
        if (!message || typeof message !== 'object') return;
        if (!('serviceWorker' in navigator)) return;
        const controller = navigator.serviceWorker.controller;
        if (controller && controller.postMessage) {
            controller.postMessage(message);
        }
    }

    function maybePrefetch(anchor) {
        if (!isEligibleLink(anchor)) return;
        const href = anchor.getAttribute('href');
        if (!href || href.startsWith('#') || prefetched.has(href)) return;
        prefetched.add(href);
        const link = document.createElement('link');
        link.rel = 'prefetch';
        link.href = href;
        link.as = 'document';
        document.head.appendChild(link);

        postToSw({type: 'PREFETCH_ROUTE', route: href});
    }

    function normalizePath(path) {
        if (!path) return '';
        try {
            const u = new URL(path, window.location.origin);
            if (u.origin !== window.location.origin) return '';
            return `${u.pathname || '/'}${u.search || ''}${u.hash || ''}`;
        } catch (_) {
            return '';
        }
    }

    function warmVisibleRoutes() {
        const routes = new Set(['/dashboard', '/game', '/save', '/support/tickets']);
        const anchors = document.querySelectorAll(
            '.mobile-bottom-nav a[href], .sidebar-nav a[href], .topbar a[href], a[data-pwa-warm]'
        );
        anchors.forEach((anchor) => {
            const href = anchor.getAttribute('href') || '';
            if (!href || href.startsWith('#')) return;
            const path = normalizePath(href);
            if (path) routes.add(path);
        });
        postToSw({type: 'WARM_ROUTES', routes: Array.from(routes).slice(0, 24)});
    }

    let warmVisibleTimer = null;
    function setupWarmVisibleTimer() {
        if (!('serviceWorker' in navigator)) return;
        const schedule = () => {
            if (warmVisibleTimer) {
                clearInterval(warmVisibleTimer);
                warmVisibleTimer = null;
            }
            if (document.visibilityState !== 'visible') return;
            warmVisibleTimer = setInterval(() => {
                warmVisibleRoutes();
            }, 5 * 60 * 1000);
        };
        document.addEventListener('visibilitychange', schedule, {passive: true});
        schedule();
    }

    document.addEventListener('mouseover', (event) => {
        const anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
        maybePrefetch(anchor);
    }, {passive: true});

    document.addEventListener('touchstart', (event) => {
        const anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
        maybePrefetch(anchor);
    }, {passive: true});

    if (document.startViewTransition) {
        document.addEventListener('click', (event) => {
            if (event.defaultPrevented) return;
            if (event.button !== 0) return;
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            const anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
            if (!isEligibleLink(anchor)) return;

            const nextUrl = anchor.href;
            event.preventDefault();
            document.startViewTransition(() => {
                window.location.assign(nextUrl);
            });
        });
    }

    if (isStandalone) {
        // Keep internal links inside the app context on iOS/Android standalone mode.
        document.addEventListener('click', (event) => {
            if (event.defaultPrevented) return;
            if (event.button !== 0) return;
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            const anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
            if (!anchor) return;
            if (!isInternalUrl(anchor.href)) return;

            const target = (anchor.getAttribute('target') || '').toLowerCase();
            if (target !== '_blank') return;

            event.preventDefault();
            window.location.assign(anchor.href);
        });
    }

    if ('serviceWorker' in navigator) {
        let refreshing = false;
        let shouldForceReload = false;
        const debugEnabled = /[?&]pwa_debug=1\b/.test(location.search) || localStorage.getItem('nps:pwa:debug') === '1';

        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (refreshing) return;
            if (!shouldForceReload) return;
            refreshing = true;
            notify('info', 'Atualização aplicada. Recarregando...');
            window.location.reload();
        });

        navigator.serviceWorker.addEventListener('message', (event) => {
            if (event.data && event.data.type === 'NPS_SW_ACTIVATED') {
                const version = String(event.data.version || '');
                const key = 'nps-sw-version';
                const last = sessionStorage.getItem(key);
                if (last && version && last !== version) {
                    updateBanner.classList.add('is-visible');
                }
                if (version) {
                    sessionStorage.setItem(key, version);
                }
            }

            if (event.data && event.data.type === 'NPS_SW_METRICS' && debugEnabled) {
                const payload = event.data.metrics || {};
                console.log('[NPS PWA] SW metrics', event.data.version, payload);
            }
        });

        updateBanner.addEventListener('click', (event) => {
            const action = event.target && event.target.getAttribute ? event.target.getAttribute('data-nps-update') : '';
            if (!action) return;
            if (action === 'dismiss') {
                updateBanner.classList.remove('is-visible');
                return;
            }

            navigator.serviceWorker.getRegistration().then((registration) => {
                const waiting = registration && registration.waiting;
                if (waiting) {
                    shouldForceReload = true;
                    waiting.postMessage({type: 'SKIP_WAITING'});
                    return;
                }
                window.location.reload();
            }).catch(() => window.location.reload());
        });
    }

    document.addEventListener('click', (event) => {
        if (navigator.onLine) return;
        if (event.defaultPrevented) return;
        if (event.button !== 0) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        const anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
        if (!isEligibleLink(anchor)) return;

        event.preventDefault();
        const targetUrl = anchor.href;

        if (!('caches' in window)) {
            notify('warning', 'Sem conexão. Tente novamente quando a internet voltar.');
            return;
        }

        caches.match(targetUrl, {ignoreSearch: true}).then((cached) => {
            if (cached) {
                window.location.assign(targetUrl);
                return;
            }
            notify('warning', 'Sem conexão e esta página ainda não está disponível offline.');
        }).catch(() => {
            notify('warning', 'Sem conexão. Tente novamente quando a internet voltar.');
        });
    }, true);
})();
