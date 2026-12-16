/*
 * Service worker: keeps the 2FA codes page usable offline.
 *
 * Pages: network first, falling back to the last copy. Built assets and
 * fonts: cache first. API calls are never cached here (the codes page keeps
 * its own encrypted copy in localStorage).
 */
const CACHE = 'hideroll-v1';
const SHELL = ['/codes', '/favicon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(SHELL).catch(() => {})).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;

    if (request.mode === 'navigate') {
        if (url.pathname !== '/codes') return;
        event.respondWith(fetch(request).then((response) => {
            if (response.ok) caches.open(CACHE).then((cache) => cache.put(request, response.clone()));
            return response;
        }).catch(() => caches.match(request).then((hit) => hit || caches.match('/codes'))));
        return;
    }

    if (/^\/(build|vendor|livewire)\//.test(url.pathname) || url.pathname === '/favicon.svg') {
        event.respondWith(caches.match(request).then((hit) => hit || fetch(request).then((response) => {
            if (response.ok) caches.open(CACHE).then((cache) => cache.put(request, response.clone()));
            return response;
        })));
    }
});

/* The page tells us which scripts and styles it loaded, so a later visit works offline. */
self.addEventListener('message', (event) => {
    if (event.data?.type !== 'cache' || !Array.isArray(event.data.urls)) return;
    const urls = event.data.urls.filter((u) => {
        try { return new URL(u, location.origin).origin === location.origin; } catch (e) { return false; }
    });
    event.waitUntil(caches.open(CACHE).then((cache) => Promise.all(urls.map((u) => cache.add(u).catch(() => {})))));
});
