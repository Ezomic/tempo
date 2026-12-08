// Only fingerprinted build assets are cached. Pages, Inertia JSON and exports carry
// health and location data and must never land in Cache Storage. The name was bumped
// from app-v1 so activate drops what older workers stored.
const CACHE = 'app-v2';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))));
    self.clients.claim();
});
self.addEventListener('fetch', (e) => {
    const { request } = e; const url = new URL(request.url);
    if (request.method === 'GET' && url.origin === self.location.origin && url.pathname.startsWith('/build/')) {
        e.respondWith(caches.match(request).then((c) => c ?? fetch(request).then((r) => { if (r.ok) { const cl = r.clone(); caches.open(CACHE).then((ca) => ca.put(request, cl)); } return r; })));
    }
});
