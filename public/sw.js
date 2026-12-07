// PT MSN Portal - Unified PWA & Background Web Push Service Worker (v12)
const CACHE_NAME = 'msn-portal-v12-shell';
const OFFLINE_ASSETS = [
    '/',
    '/login',
    '/manifest.webmanifest?v=2026112308',
    '/assets/logo/icon-192.png',
    '/assets/logo/favicon-32x32.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(OFFLINE_ASSETS))
            .catch(() => {})
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;
    // Never cache sw.js or firebase-messaging-sw.js
    if (event.request.url.includes('sw.js')) return;
    event.respondWith(
        fetch(event.request).catch(() => caches.match(event.request))
    );
});

// ==========================================
// Background & Lock-Screen Web Push Handler
// ==========================================
self.addEventListener('push', (event) => {
    let raw = {};
    if (event.data) {
        try {
            raw = event.data.json();
        } catch (e) {
            raw = { data: { title: 'Portal MSN', body: event.data.text() } };
        }
    }

    const d = raw.data || {};
    const n = raw.notification || {};

    const title = d.title || n.title || 'Portal MSN';
    const body = d.body || n.body || 'Anda menerima pembaruan baru.';
    const deepLink = d.deep_link || d.click_action || n.click_action || '/';
    const tag = d.tag || n.tag || ((d.type || 'gomsn') + '-' + (d.reference_id || Date.now()));
    const timestamp = d.timestamp ? Number(d.timestamp) : Date.now();

    const options = {
        body: body,
        icon: '/assets/logo/icon-192.png',
        badge: '/assets/logo/favicon-32x32.png',
        vibrate: d.action === 'CLOSE_ACTIVE_JOB' ? [] : [200, 100, 200],
        tag: tag,
        renotify: d.renotify === 'false' ? false : true,
        silent: d.action === 'CLOSE_ACTIVE_JOB' || d.renotify === 'false',
        requireInteraction: d.action !== 'CLOSE_ACTIVE_JOB',
        timestamp: Number.isFinite(timestamp) ? timestamp : Date.now(),
        data: {
            deep_link: deepLink,
            ...d
        }
    };

    if (d.is_active_job === '1' && d.action !== 'CLOSE_ACTIVE_JOB') {
        options.actions = [
            { action: 'open_ticket', title: 'Buka Tiket' }
        ];
    }

    // Always fulfill userVisibleOnly: true contract and reliably show/update background notification
    event.waitUntil(
        (async () => {
            if (d.action === 'CLOSE_ACTIVE_JOB') {
                const existing = await self.registration.getNotifications({ tag });
                existing.forEach((item) => item.close());
            }
            try {
                await self.registration.showNotification(title, options);
            } catch (err) {
                // Fallback with minimal standard options (e.g. iOS Safari strict mode)
                await self.registration.showNotification(title, {
                    body: body,
                    icon: '/assets/logo/icon-192.png',
                    tag: tag,
                    data: { deep_link: deepLink }
                });
            }
            if (d.action === 'CLOSE_ACTIVE_JOB') {
                setTimeout(() => {
                    self.registration.getNotifications({ tag }).then((list) => list.forEach((item) => item.close())).catch(() => {});
                }, 4000);
            }
        })()
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const rawDeepLink = event.notification.data?.deep_link || '/';
    const targetUrl = new URL(rawDeepLink, self.location.origin).href;

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            // Prioritize an already-open installed PWA window (?source=pwa)
            const pwaClient = clientList.find(
                (c) => c.url.startsWith(self.location.origin) && c.url.includes('source=pwa') && 'focus' in c
            );
            if (pwaClient) {
                return pwaClient.focus().then((focused) => {
                    if (focused && 'navigate' in focused) {
                        return focused.navigate(targetUrl).catch(() => focused);
                    }
                    return focused;
                });
            }

            // Use openWindow so the OS/browser launches the installed PWA (WebAPK) if present,
            // instead of hijacking an existing regular browser tab.
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }

            const fallbackClient = clientList.find(
                (c) => c.url.startsWith(self.location.origin) && 'focus' in c
            );
            if (fallbackClient) {
                return fallbackClient.focus().then((focused) => {
                    if (focused && 'navigate' in focused) {
                        return focused.navigate(targetUrl).catch(() => focused);
                    }
                    return focused;
                });
            }
        })
    );
});
