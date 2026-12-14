const version = 'lms2-shell-v1'
const offline = '/lms-offline.html'

self.addEventListener('install', event => {
    event.waitUntil(caches.open(version).then(cache => cache.add(offline)))
})

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const keys = await caches.keys()
        await Promise.all(keys.filter(key => key.startsWith('lms2-shell-') && key !== version)
            .map(key => caches.delete(key)))
        await self.clients.claim()
    })())
})

// Never persist real pages, form bodies, signed downloads or API responses.
self.addEventListener('fetch', event => {
    const request = event.request
    if (request.mode !== 'navigate' || request.method !== 'GET' ||
        new URL(request.url).origin !== self.location.origin) return
    event.respondWith(fetch(request).catch(async () => {
        const cache = await caches.open(version)
        return (await cache.match(offline)) || Response.error()
    }))
})
