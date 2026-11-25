const CACHE = 'convenios-shell-next-v2';
self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(cache => cache.add('/')));
    self.skipWaiting();
});
self.addEventListener('activate', event => {
    event.waitUntil(Promise.all([self.clients.claim(), caches.keys().then(keys => Promise.all(keys.filter(key => key.startsWith('convenios-shell-') && key !== CACHE).map(key => caches.delete(key))))]));
});
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin || url.pathname.startsWith('/api/')) return;
    if (event.request.mode === 'navigate' && url.pathname === '/') {
        event.respondWith(fetch(event.request).then(response => {
            if (response.ok) { const copy = response.clone(); event.waitUntil(caches.open(CACHE).then(cache => cache.put('/', copy))); }
            return response;
        }).catch(() => caches.match('/')));
    } else if (url.pathname.startsWith('/_next/static/')) {
        event.respondWith(caches.match(event.request).then(cached => cached || fetch(event.request).then(response => {
            if (response.ok) { const copy = response.clone(); event.waitUntil(caches.open(CACHE).then(cache => cache.put(event.request, copy))); }
            return response;
        })));
    }
});
self.addEventListener('message', event => {
    if (event.data?.type !== 'CACHE_ASSETS') return;
    const urls = (event.data.urls || []).filter(value => {
        const url = new URL(value, self.location.origin);
        return url.origin === self.location.origin && url.pathname.startsWith('/_next/static/');
    });
    event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(urls)));
});

