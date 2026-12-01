// @ts-check
importScripts('assets/js/sw/cache.js', 'assets/js/sw/prefetch.js', 'assets/js/sw/push.js');

sw.addEventListener('install', (event) => {
    // Only the offline page is precached. The previous list also pulled a dozen
    // asset URLs *without* their `?v=` query — the page never requests those, so
    // they were downloaded and never served, and one 404 among them failed the
    // whole install and left the worker unregistered.
    event.waitUntil(
        caches
            .open(OFFLINE_CACHE)
            .then((cache) => cache.add(new Request(OFFLINE_URL, { cache: 'reload' })))
            .catch(() => {})
            .then(() => sw.skipWaiting()),
    );
});

sw.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((cacheNames) =>
                Promise.all(
                    cacheNames
                        .filter((name) => !KEEP_CACHES.includes(name))
                        .map((name) => caches.delete(name)),
                ),
            )
            .then(() => sw.clients.claim()),
    );
});

sw.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        event.waitUntil(sw.skipWaiting());
    }
    // Client-driven prefetch flush. Auth transitions (login/logout) change what
    // every page renders (guest navbar vs. profile), but the page-prefetch cache is
    // keyed only by URL — a guest copy of "/" prefetched moments earlier would be
    // served on the post-login redirect, showing a stale guest navbar to a
    // logged-in user. flute-ui posts this right before its flute:redirect so the
    // following navigation always hits the network for a fresh, auth-correct page.
    if (event.data && event.data.type === 'flute-clear-prefetch') {
        event.waitUntil(clearPagePrefetchCache());
    }
});

sw.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    if (
        url.origin === sw.location.origin &&
        !['GET', 'HEAD', 'OPTIONS'].includes(event.request.method)
    ) {
        event.waitUntil((async () => {
            if (await shouldClearPagePrefetchForMutation(event.request, url)) {
                await clearPagePrefetchCache();
            }
        })());
        return;
    }

    if (url.searchParams.has('studio') || event.request.headers.get('X-Flute-Studio') === '1') {
        event.respondWith(fetch(event.request));
        return;
    }

    if (canCachePagePrefetch(event.request, url)) {
        const key = pagePrefetchKey(event.request, url);
        const isPrefetch = event.request.headers.get('X-Flute-Prefetch') === 'true';

        if (isPrefetch) {
            event.respondWith(
                fetch(event.request).then(async (response) => {
                    const contentType = response.headers.get('content-type') || '';
                    const cacheControl = response.headers.get('cache-control') || '';
                    const contentLength = Number(response.headers.get('content-length') || 0);
                    const isUncacheable = /(?:^|,)\s*(?:private|no-cache|no-store)\s*(?:,|$)/i.test(cacheControl);
                    const ttl = PAGE_PREFETCH_TTL;

                    if (
                        response.ok &&
                        !response.redirected &&
                        !isUncacheable &&
                        contentType.includes('text/html') &&
                        (!contentLength || contentLength <= PAGE_PREFETCH_MAX_BYTES)
                    ) {
                        const body = await response.clone().text();
                        if (body.length > PAGE_PREFETCH_MAX_BYTES) {
                            return response;
                        }

                        const headers = makeSyntheticHeaders(response.headers);
                        headers.set('X-Flute-Prefetch-Stored-At', String(Date.now()));
                        headers.set('X-Flute-Prefetch-Ttl', String(ttl));

                        const cache = await caches.open(PAGE_PREFETCH_CACHE);
                        await cache.put(key, new Response(body, {
                            status: response.status,
                            statusText: response.statusText,
                            headers,
                        }));

                        pagePrefetchCache.set(key, {
                            body,
                            headers: Array.from(headers.entries()),
                            status: response.status,
                            statusText: response.statusText,
                            time: Date.now(),
                            ttl,
                        });

                        await prunePagePrefetchCache();
                    }

                    return response;
                }),
            );
            return;
        }

        event.respondWith((async () => {
            trimMemoryPrefetch();

            const memoryHit = pagePrefetchCache.get(key);
            if (memoryHit && Date.now() - memoryHit.time <= memoryHit.ttl) {
                const headers = makeSyntheticHeaders(memoryHit.headers);
                headers.set('X-Flute-Prefetch-Cache', 'HIT');

                return new Response(memoryHit.body, {
                    status: memoryHit.status,
                    statusText: memoryHit.statusText,
                    headers,
                });
            }

            if (memoryHit) {
                pagePrefetchCache.delete(key);
            }

            const cache = await caches.open(PAGE_PREFETCH_CACHE);
            const cached = await cache.match(key);

            if (cached) {
                const storedAt = Number(cached.headers.get('X-Flute-Prefetch-Stored-At') || 0);
                const ttl = Number(cached.headers.get('X-Flute-Prefetch-Ttl') || 0);

                // The disk copy carries its own timestamp; without this check a
                // hit older than the TTL was still served as fresh.
                if (storedAt && ttl && Date.now() - storedAt <= ttl) {
                    const headers = makeSyntheticHeaders(cached.headers);
                    headers.set('X-Flute-Prefetch-Cache', 'HIT');

                    return new Response(await cached.text(), {
                        status: cached.status,
                        statusText: cached.statusText,
                        headers,
                    });
                }

                await cache.delete(key);
            }

            return fetch(event.request);
        })());
        return;
    }

    // Fonts — cache-first, same-origin only (cross-origin responses are opaque
    // and would sit in the cache unverifiable).
    if (url.origin === sw.location.origin && fontPath.test(url.pathname)) {
        event.respondWith(cacheFirst(event, FONT_CACHE, FONT_CACHE_MAX_ENTRIES));
        return;
    }

    // Static assets. Older revisions of the same path are evicted as the new one
    // is stored, so either strategy keeps exactly one copy per asset.
    if (url.origin === sw.location.origin && assetPath.test(url.pathname)) {
        event.respondWith(
            url.search === ''
                ? staleWhileRevalidate(event, ASSET_CACHE, ASSET_CACHE_MAX_ENTRIES)
                : cacheFirst(event, ASSET_CACHE, ASSET_CACHE_MAX_ENTRIES),
        );
        return;
    }

    // Navigation — network-first with offline fallback
    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request).catch(async () => {
                const cache = await caches.open(OFFLINE_CACHE);
                const offline = await cache.match(OFFLINE_URL);

                return offline || new Response(
                    '<!doctype html><meta charset="utf-8"><title>Offline</title><h1>Offline</h1>',
                    {
                        status: 503,
                        statusText: 'Service Unavailable',
                        headers: { 'Content-Type': 'text/html; charset=utf-8' },
                    },
                );
            }),
        );
    }
});
