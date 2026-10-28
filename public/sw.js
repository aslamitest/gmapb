/* Service worker for نقشه گروهی (group map PWA).
   Strategy: static assets cache-first, pages network-first with offline fallback.
   The /sync endpoint and map tiles are never cached — live positions must not come from cache. */
const VERSION = 'gmap-v1';
const SHELL = [
    '/',
    '/login',
    '/groups/create',
    '/manifest.json',
    '/offline.html',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/maskable-192.png',
    '/icons/maskable-512.png',
    '/icons/apple-touch-icon.png',
    '/vendor/leaflet/leaflet.css',
    '/vendor/leaflet/leaflet.js',
];

self.addEventListener('install', (e) => {
    e.waitUntil(
        caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return; // OSM tiles etc. go straight to network
    if (url.pathname.includes('/sync')) return;

    const accept = req.headers.get('Accept') || '';
    if (req.mode === 'navigate' || accept.includes('text/html')) {
        e.respondWith(
            fetch(req)
                .then((res) => {
                    const copy = res.clone();
                    caches.open(VERSION).then((c) => c.put('/' + url.pathname.replace(/^\/+/, ''), copy));
                    return res;
                })
                .catch(() => caches.match('/offline.html'))
        );
        return;
    }

    // Static same-origin assets: cache-first.
    e.respondWith(
        caches.match(req).then(
            (hit) =>
                hit ||
                fetch(req).then((res) => {
                    if (res.ok) {
                        const copy = res.clone();
                        caches.open(VERSION).then((c) => c.put(req, copy));
                    }
                    return res;
                })
        )
    );
});
