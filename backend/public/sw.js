/* Service worker for نقشه گروهی (group map PWA).
   Strategy: static assets cache-first, pages network-first with offline fallback, and
   OpenStreetMap tiles cache-first with a bounded LRU so the area a member already looked
   at still paints when their connection drops.
   The /sync, /route and /audio endpoints are never cached — live positions, route revisions
   and new voice messages must always come from the network. */
const VERSION = 'gmap-v6';
const TILES = VERSION + '-tiles';
const TILE_MAX = 900;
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
    '/vendor/qrcode/qrcode.min.js',
    '/vendor/jsqr/jsQR.min.js',
];

let tileWrites = 0;

self.addEventListener('install', (e) => {
    e.waitUntil(
        caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== VERSION && k !== TILES).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);

    // تنها منبع خارجیِ کش‌شده کاشی‌های نقشه‌اند؛ هر چیز دیگری مستقیم به شبکه می‌رود.
    if (/^https:\/\/[abc]\.tile\.openstreetmap\.org\/\d+\/\d+\/\d+\.png$/.test(url.href)) {
        e.respondWith(fromTiles(req));
        return;
    }

    if (url.origin !== self.location.origin) return;
    if (url.pathname.includes('/sync')
        || url.pathname.includes('/route')
        || url.pathname.includes('/audio')
        || url.pathname.startsWith('/location-history/')) return;

    const accept = req.headers.get('Accept') || '';
    if (req.mode === 'navigate' || accept.includes('text/html')) {
        e.respondWith(
            fetch(req)
                .then((res) => {
                    const copy = res.clone();
                    caches.open(VERSION).then((c) => c.put(url.pathname + url.search, copy));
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

async function fromTiles(req) {
    const cache = await caches.open(TILES);
    const hit = await cache.match(req);
    if (hit) return hit;

    try {
        const res = await fetch(req);
        // Leaflet کاشی‌ها را بدون crossOrigin می‌گیرد، پس پاسخ opaque است و res.ok دروغ می‌گوید.
        if (res && (res.ok || res.type === 'opaque')) {
            await cache.put(req, res.clone());
            if (++tileWrites % 32 === 0) await sweepTiles(cache);
        }
        return res;
    } catch (e) {
        return new Response('tile unavailable', { status: 503 });
    }
}

async function sweepTiles(cache) {
    const keys = await cache.keys();
    if (keys.length <= TILE_MAX) return;
    // CacheStorage زمانِ دسترسی را نگه نمی‌دارد، پس ترتیب keys تقریبی از LRU است.
    await Promise.all(keys.slice(0, keys.length - TILE_MAX).map((k) => cache.delete(k)));
}
