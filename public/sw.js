/* وصال service worker.
   Safe by design: pages (which hold private, logged-in content) are NEVER cached.
   Only static files are cached; a failed page load falls back to /offline.html. */
const VERSION = 'wasal-v1';
const STATIC = ['/offline.html', '/icons/icon-192.png', '/icons/icon-512.png', '/manifest.webmanifest'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    // Pages: always the network. Offline: the friendly offline page.
    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
        return;
    }

    // Static files only: icons and the stylesheet, served from cache and refreshed behind.
    if (url.pathname.startsWith('/icons/') || url.pathname.startsWith('/css/')) {
        event.respondWith(
            caches.open(VERSION).then((cache) =>
                cache.match(req).then((hit) => {
                    const net = fetch(req).then((res) => { if (res.ok) cache.put(req, res.clone()); return res; }).catch(() => hit);
                    return hit || net;
                })
            )
        );
    }
    // Everything else (API calls, uploads, media, websocket) goes straight to the network.
});

// Push-ready: shows a notification when a push message arrives (a server that sends Web Push is a later step).
self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = {body: event.data && event.data.text()}; }
    event.waitUntil(self.registration.showNotification(data.title || 'وصال', {
        body: data.body || '',
        icon: '/icons/icon-192.png',
        badge: '/icons/icon-192.png',
        dir: 'rtl', lang: 'ar',
        data: {url: data.url || '/'},
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = (event.notification.data && event.notification.data.url) || '/';
    event.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then((list) => {
        for (const c of list) { if ('focus' in c) { c.navigate(target); return c.focus(); } }
        return self.clients.openWindow(target);
    }));
});
