const VERSION = 'pwa-v16';
const STATIC_CACHE = `${VERSION}-static`;
const RUNTIME_CACHE = `${VERSION}-runtime`;
const OFFLINE_URL = '/offline.html';
const MAX_RUNTIME_ENTRIES = 80;
const MAX_MODEL_ENTRIES = 20;

const STATIC_ASSETS = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icon-512-maskable.png',
    '/icons/badge-96.png',
    '/js/pwa.js',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(STATIC_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key.startsWith('pwa-') && key !== STATIC_CACHE && key !== RUNTIME_CACHE)
                    .map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

function isSafeStaticRequest(request) {
    if (request.method !== 'GET') return false;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return false;
    return url.pathname.startsWith('/css/')
        || url.pathname.startsWith('/js/')
        || url.pathname.startsWith('/models/')
        || url.pathname.startsWith('/icons/');
}

function isCriticalBiometricRequest(request) {
    if (request.method !== 'GET') return false;
    const url = new URL(request.url);
    return url.origin === self.location.origin
        && (url.pathname === '/js/attendance.js' || url.pathname === '/js/liveness.js');
}

function networkFirst(request, fallbackMessage) {
    return fetch(request).then((response) => {
        if (response.ok && response.type === 'basic') {
            return caches.open(RUNTIME_CACHE).then((cache) => {
                cache.put(request, response.clone());
                return response;
            });
        }
        return response;
    }).catch(() => caches.match(request).then((cached) => cached || new Response(fallbackMessage, {
        status: 503,
        headers: { 'Content-Type': 'text/plain; charset=utf-8' },
    })));
}

async function trimCache(cacheName, maxEntries) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    await Promise.all(keys.slice(0, Math.max(0, keys.length - maxEntries)).map((key) => cache.delete(key)));
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (isCriticalBiometricRequest(request)) {
        event.respondWith(networkFirst(request, 'Pengenal wajah belum selesai dimuat. Muat ulang halaman.'));
        return;
    }

    if (isSafeStaticRequest(request)) {
        const network = fetch(request);
        const cacheUpdate = network.then((response) => {
            if (!response.ok || response.type !== 'basic') return;
            const copy = response.clone();
            return caches.open(RUNTIME_CACHE)
                .then((cache) => cache.put(request, copy))
                .then(() => trimCache(RUNTIME_CACHE, url.pathname.startsWith('/models/') ? MAX_MODEL_ENTRIES : MAX_RUNTIME_ENTRIES));
        }).catch(() => undefined);
        event.waitUntil(cacheUpdate);
        event.respondWith(
            caches.match(request).then((cached) => cached || network.catch(() => new Response('Internet terputus. Sambungkan dulu, lalu coba lagi.', {
                status: 503,
                headers: { 'Content-Type': 'text/plain; charset=utf-8' },
            })))
        );
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
    }
});

self.addEventListener('push', (event) => {
    let payload = {};
    try {
        payload = event.data ? event.data.json() : {};
    } catch (_) {
        payload = {};
    }

    const requestedUrl = typeof payload.data?.url === 'string'
        ? payload.data.url
        : (typeof payload.url === 'string' ? payload.url : '/dashboard');
    let targetUrl = '/dashboard';
    try {
        const candidate = new URL(requestedUrl, self.location.origin);
        if (candidate.origin === self.location.origin) targetUrl = candidate.href;
    } catch (_) {
        // Keep safe fallback for malformed notification payloads.
    }

    const title = payload.title || 'Absensi MI Lantaburo';
    const options = {
        body: payload.body || 'Ada kabar baru dari aplikasi absensi.',
        icon: payload.icon || '/icons/icon-192.png',
        badge: payload.badge || '/icons/badge-96.png',
        tag: payload.tag || 'app-notification',
        renotify: payload.renotify === true,
        data: { url: targetUrl },
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    event.waitUntil(
        (async () => {
            let target = new URL('/dashboard', self.location.origin);
            try {
                const candidate = new URL(event.notification.data?.url || '/dashboard', self.location.origin);
                if (candidate.origin === self.location.origin) target = candidate;
            } catch (_) {
                // Keep safe fallback for malformed notification data.
            }

            const windows = await clients.matchAll({ type: 'window', includeUncontrolled: true });
            const existing = windows.find((client) => client.url === target.href)
                || windows.find((client) => 'focus' in client);
            if (existing) {
                if ('navigate' in existing && existing.url !== target.href) {
                    await existing.navigate(target.href);
                }
                return existing.focus();
            }
            return clients.openWindow(target.href);
        })()
    );
});
