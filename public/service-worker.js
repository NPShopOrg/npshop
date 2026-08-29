const SW_VERSION = 'v14-push';

self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.map((key) => caches.delete(key)));
        await self.clients.claim();

        const clientList = await self.clients.matchAll({type: 'window', includeUncontrolled: true});
        clientList.forEach((client) => {
            client.postMessage({type: 'NPS_SW_ACTIVATED', version: SW_VERSION});
        });
    })());
});

self.addEventListener('fetch', () => {
    // PWA cache intentionally disabled.
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('push', (event) => {
    let payload = {};
    try {
        payload = event.data ? event.data.json() : {};
    } catch (_) {
        payload = {title: 'NPShop', body: event.data ? event.data.text() : ''};
    }

    const title = (payload && payload.title) || 'NPShop';
    const options = {
        body: (payload && payload.body) || '',
        icon: (payload && payload.icon) || '/assets/logo.png',
        badge: (payload && payload.badge) || '/assets/logo.png',
        tag: (payload && payload.tag) || 'npshop',
        renotify: Boolean(payload && payload.renotify),
        requireInteraction: Boolean(payload && payload.requireInteraction),
        data: (payload && payload.data) || {},
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const data = event.notification.data || {};
    const targetUrl = data.url || '/dashboard';

    event.waitUntil((async () => {
        let url;
        try {
            url = new URL(targetUrl, self.location.origin).href;
        } catch (_) {
            url = new URL('/dashboard', self.location.origin).href;
        }

        const clientList = await self.clients.matchAll({type: 'window', includeUncontrolled: true});
        for (const client of clientList) {
            if (!('focus' in client)) continue;
            try {
                await client.focus();
                if ('navigate' in client && client.url !== url) {
                    await client.navigate(url);
                }
                return;
            } catch (_) {
            }
        }

        if (self.clients.openWindow) {
            await self.clients.openWindow(url);
        }
    })());
});

self.addEventListener('pushsubscriptionchange', (event) => {
    // Re-subscribe in place so the browser keeps a valid subscription.
    // The page-side script re-syncs the endpoint with the server on next visit.
    event.waitUntil((async () => {
        try {
            const applicationServerKey = event.oldSubscription
                && event.oldSubscription.options
                && event.oldSubscription.options.applicationServerKey;
            if (!applicationServerKey) return;
            await self.registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey,
            });
        } catch (_) {
        }
    })());
});
