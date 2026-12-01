// @ts-check
/* Page prefetch cache and its invalidation; loaded by sw.js before its listeners. */

function trimMemoryPrefetch() {
    const now = Date.now();

    for (const [key, entry] of pagePrefetchCache.entries()) {
        if (now - entry.time > entry.ttl) {
            pagePrefetchCache.delete(key);
        }
    }

    while (pagePrefetchCache.size > PAGE_PREFETCH_MAX_ENTRIES) {
        const oldest = pagePrefetchCache.keys().next();
        if (oldest.done) break;
        pagePrefetchCache.delete(oldest.value);
    }
}

async function prunePagePrefetchCache() {
    trimMemoryPrefetch();

    const now = Date.now();
    const cache = await caches.open(PAGE_PREFETCH_CACHE);
    const keys = await cache.keys();
    const overflow = Math.max(0, keys.length - PAGE_PREFETCH_MAX_ENTRIES);

    await Promise.all(keys.map(async (request, index) => {
        if (index < overflow) {
            await cache.delete(request);
            return;
        }

        const response = await cache.match(request);
        const storedAt = Number(response?.headers.get('X-Flute-Prefetch-Stored-At') || 0);
        const ttl = Number(response?.headers.get('X-Flute-Prefetch-Ttl') || 0);

        if (!response || !storedAt || !ttl || now - storedAt > ttl) {
            await cache.delete(request);
        }
    }));
}

async function clearPagePrefetchCache() {
    pagePrefetchCache.clear();
    await caches.delete(PAGE_PREFETCH_CACHE);

    const clientsList = await sw.clients.matchAll({ type: 'window', includeUncontrolled: true });
    clientsList.forEach((client) => {
        client.postMessage({ type: 'flute-prefetch-cleared' });
    });
}

/** @param {unknown} value */
function hasMutationHint(value) {
    const hint = String(value || '');
    if (!hint || readOnlyActionHint.test(hint)) {
        return false;
    }

    return mutationActionHint.test(hint);
}

/** @param {Request} request */
async function getMutationPayloadHint(request) {
    const contentType = request.headers.get('content-type') || '';

    try {
        if (/json/i.test(contentType)) {
            const data = await request.clone().json();
            return data?.component || data?.action || data?.method || data?.event || '';
        }

        if (/form|urlencoded|multipart/i.test(contentType)) {
            const formData = await request.clone().formData();
            return formData.get('component') ||
                formData.get('action') ||
                formData.get('method') ||
                formData.get('event') ||
                '';
        }

        const text = await request.clone().text();
        if (!text) {
            return '';
        }

        const params = new URLSearchParams(text);
        return params.get('component') ||
            params.get('action') ||
            params.get('method') ||
            params.get('event') ||
            text;
    } catch {
        return '';
    }
}

/** @param {Request} request @param {URL} url */
async function shouldClearPagePrefetchForMutation(request, url) {
    if (mutationInvalidationSkip.has(url.pathname)) {
        return false;
    }

    if (mutationPathHint.test(url.pathname)) {
        return true;
    }

    for (const value of url.searchParams.values()) {
        if (hasMutationHint(value)) {
            return true;
        }
    }

    if (request.headers.get('HX-Request') === 'true') {
        return hasMutationHint(await getMutationPayloadHint(request));
    }

    return true;
}
