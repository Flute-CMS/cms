// @ts-check
/* Worker caches; loaded by sw.js before its listeners. */
// Cache names are deliberately unversioned. Assets are already addressed by
// `?v=<filemtime>` (see AssetResolution::buildPublicAssetUrl), so freshness is a
// property of the URL, not of the cache name. The old scheme required bumping
// CACHE_NAME/ASSET_CACHE by hand on every asset change — during development that
// ran to v46/v75 while a first-time visitor only ever sees the current one, and a
// forgotten bump served stale JS. Instead: one entry per asset path (older
// `?v=` copies are evicted on write) plus a hard entry cap, so the caches stay
// current and bounded without a version to maintain.
const sw = /** @type {ServiceWorkerGlobalScope} */ (/** @type {unknown} */ (self));

const OFFLINE_URL = '/offline';

const OFFLINE_CACHE = 'flute-offline';
const ASSET_CACHE = 'flute-assets';
const FONT_CACHE = 'flute-fonts';
const PAGE_PREFETCH_CACHE = 'flute-page-prefetch';
const KEEP_CACHES = [OFFLINE_CACHE, ASSET_CACHE, FONT_CACHE, PAGE_PREFETCH_CACHE];

const ASSET_CACHE_MAX_ENTRIES = 160;
const FONT_CACHE_MAX_ENTRIES = 40;

const PAGE_PREFETCH_TTL = 300000;
const PAGE_PREFETCH_MAX_ENTRIES = 24;
const PAGE_PREFETCH_MAX_BYTES = 2 * 1024 * 1024;
/** @type {Map<string, { body: string, headers: [string, string][], status: number, statusText: string, time: number, ttl: number }>} */
const pagePrefetchCache = new Map();

const assetPath = /^\/assets\/.+\.(?:css|js|mjs)$/;
const fontPath = /\.(?:woff2?|ttf|eot)$/;
const blockedPrefetchPath = /\/(?:logout|delete|destroy|remove|clear|reset|install|uninstall|enable|disable|activate|deactivate|download|export)(?:\/|$)/i;
const blockedPrefetchExt = /\.(?:7z|zip|rar|tar|gz|pdf|docx?|xlsx?|csv|xml|json|png|jpe?g|gif|webp|svg|ico|css|js|mjs|map|woff2?|ttf|eot|mp4|webm|mp3|wav)(?:[?#]|$)/i;
const mutationInvalidationSkip = new Set([
    '/api/analytics',
    '/chat/api/heartbeat',
]);
const mutationPathHint = /\/(?:save|store|create|update|edit|delete|destroy|remove|clear|reset|install|uninstall|enable|disable|activate|deactivate|upload|import|restore|backup|send|execute|publish|unpublish|rollback)(?:\/|$)/i;
const mutationActionHint = /(?:save|store|create|update|edit|delete|destroy|remove|clear|reset|install|uninstall|enable|disable|activate|deactivate|upload|import|restore|backup|send|execute|publish|unpublish|rollback)/i;
const readOnlyActionHint = /(?:handleFilters|clearFilters|setViewMode|switchChannel|handleCheckUpdates)$/i;

/** @param {string|null} target */
function normalizePrefetchTarget(target) {
    return String(target || '').trim().replace(/^#/, '');
}

/** @param {Request} request @param {URL} url */
function pagePrefetchKey(request, url) {
    const target = normalizePrefetchTarget(request.headers.get('HX-Target'));
    const boosted = request.headers.get('HX-Boosted') === 'true' ? '1' : '0';
    return `${sw.location.origin}/__flute_prefetch__?u=${encodeURIComponent(url.href)}&t=${encodeURIComponent(target)}&b=${boosted}`;
}

/** @param {Request} request @param {URL} url */
function canCachePagePrefetch(request, url) {
    if (request.method !== 'GET' || url.origin !== sw.location.origin) {
        return false;
    }

    if (request.headers.get('HX-Request') !== 'true') {
        return false;
    }

    if (url.pathname === '/api' || url.pathname.startsWith('/api/')) {
        return false;
    }

    // Admin surfaces must NEVER be served from the page-prefetch cache. Authors
    // edit and republish here; a cached copy would show a stale, pre-publish
    // snapshot. These always go to the network. Visitor-facing published pages
    // stay cacheable but are invalidated on republish (see mutationPathHint below).
    if (url.pathname === '/admin' || url.pathname.startsWith('/admin/')) {
        return false;
    }

    if (url.searchParams.has('studio')) {
        return false;
    }

    if (blockedPrefetchPath.test(url.pathname) || blockedPrefetchExt.test(url.pathname)) {
        return false;
    }

    if (url.search && /(?:^|[?&])(?:export|download|token|signature|key)=/i.test(url.search)) {
        return false;
    }

    return true;
}

/** @param {HeadersInit} headers */
function makeSyntheticHeaders(headers) {
    const synthetic = new Headers(headers);
    synthetic.delete('content-encoding');
    synthetic.delete('content-length');
    synthetic.delete('transfer-encoding');
    synthetic.delete('connection');

    return synthetic;
}

/** @param {Cache} cache @param {number} maxEntries */
async function trimCache(cache, maxEntries) {
    const keys = await cache.keys();
    if (keys.length <= maxEntries) {
        return;
    }

    await Promise.all(
        keys.slice(0, keys.length - maxEntries).map((key) => cache.delete(key)),
    );
}

/**
 * Stores one response and drops every previously cached revision of the same
 * path — that is what keeps `?v=` churn from growing the cache without bound
 * and removes the need for a manual cache-name bump.
 *
 * @param {string} cacheName @param {Request} request @param {Response} response @param {number} maxEntries
 */
async function storeVersionedAsset(cacheName, request, response, maxEntries) {
    const cache = await caches.open(cacheName);
    const url = new URL(request.url);

    const stale = (await cache.keys()).filter((key) => {
        const keyUrl = new URL(key.url);
        return keyUrl.pathname === url.pathname && keyUrl.search !== url.search;
    });

    await Promise.all(stale.map((key) => cache.delete(key)));
    await cache.put(request, response);
    await trimCache(cache, maxEntries);
}

/** @param {FetchEvent} event @param {string} cacheName @param {number} maxEntries @param {RequestInit} [init] */
function fetchAndStore(event, cacheName, maxEntries, init) {
    return fetch(event.request, init).then((response) => {
        if (response.ok && response.type === 'basic') {
            const copy = response.clone();
            event.waitUntil(storeVersionedAsset(cacheName, event.request, copy, maxEntries));
        }

        return response;
    });
}

// Unversioned URLs must bypass the browser's own HTTP cache, which happily
// answers from a copy older than the file on disk (heuristic freshness, or the
// year-long immutable header assets get). Without this the worker stores what
// that stale cache handed it and every layer below agrees on the wrong bytes.
/** @type {RequestInit} */
const REVALIDATE = { cache: 'no-cache' };

/**
 * For URLs that carry their own version (`?v=<filemtime>` from @asset, or a
 * content hash in the filename): the bytes behind this exact URL never change,
 * so a hit is always correct and never needs revalidating.
 *
 * @param {FetchEvent} event @param {string} cacheName @param {number} maxEntries
 */
function cacheFirst(event, cacheName, maxEntries) {
    return caches.open(cacheName).then((cache) =>
        cache.match(event.request).then(
            (cached) => cached || fetchAndStore(event, cacheName, maxEntries),
        ),
    );
}

/**
 * For URLs with no version at all — @asset does not add ?v= to files it merely
 * passes through (assets/js/app/*, htmx/*, libs/*), so a plain cache-first hit
 * would pin those forever. That is exactly what the manual ASSET_CACHE bump used
 * to work around. Serve the cached copy for speed, refresh it in the background,
 * and the next load has the new file — no version to maintain either way.
 *
 * @param {FetchEvent} event @param {string} cacheName @param {number} maxEntries
 */
function staleWhileRevalidate(event, cacheName, maxEntries) {
    return caches.open(cacheName).then((cache) =>
        cache.match(event.request).then((cached) => {
            if (!cached) {
                return fetchAndStore(event, cacheName, maxEntries, REVALIDATE);
            }

            event.waitUntil(
                fetch(event.request, REVALIDATE)
                    .then((response) => {
                        if (response.ok && response.type === 'basic') {
                            return storeVersionedAsset(cacheName, event.request, response, maxEntries);
                        }
                    })
                    .catch(() => {}),
            );

            return cached;
        }),
    );
}
