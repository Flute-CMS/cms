// @ts-check
// Snapshots are taken in the browser so no server-side renderer is needed; only visited pages get one.

(function () {
    'use strict';

    if (!('indexedDB' in window)) {
        return;
    }

    const DB_NAME = 'flute-search-thumbs';
    const STORE = 'thumbs';
    const MAX_ENTRIES = 60;

    const cfg = document.getElementById('global-search')?.dataset || {};
    const TTL_MS = (parseInt(cfg.thumbsTtl || '7', 10) || 7) * 86400000;
    const WIDTH = parseInt(cfg.thumbsWidth || '640', 10) || 640;
    // A 1x1 transparent gif stands in for images that fail to inline (cross-origin
    // avatars/icons) so one bad asset doesn't abort the whole snapshot.
    const IMG_PLACEHOLDER = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
    const LIB_URL = (typeof window.u === 'function')
        ? window.u('assets/js/libs/html-to-image.js')
        : '/assets/js/libs/html-to-image.js';

    /** @typedef {{ path: string, t: number, img: string|null }} ThumbRecord */

    /** @type {Promise<IDBDatabase>|null} */
    let dbPromise = null;

    /** @returns {Promise<IDBDatabase>} */
    function openDb() {
        if (dbPromise) return dbPromise;
        dbPromise = new Promise((resolve, reject) => {
            const req = indexedDB.open(DB_NAME, 1);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains(STORE)) {
                    db.createObjectStore(STORE, { keyPath: 'path' });
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
        return dbPromise;
    }

    /** @param {string} path @returns {Promise<ThumbRecord|null>} */
    async function idbGet(path) {
        try {
            const db = await openDb();
            return await new Promise((/** @type {(rec: ThumbRecord|null) => void} */ resolve) => {
                const req = db.transaction(STORE, 'readonly').objectStore(STORE).get(path);
                req.onsuccess = () => resolve(req.result || null);
                req.onerror = () => resolve(null);
            });
        } catch (e) {
            return null;
        }
    }

    /** @param {ThumbRecord} record */
    async function idbPut(record) {
        try {
            const db = await openDb();
            const store = db.transaction(STORE, 'readwrite').objectStore(STORE);
            store.put(record);
            prune(store);
        } catch (e) { /* storage unavailable/full */ }
    }

    /** @param {IDBObjectStore} store */
    function prune(store) {
        const countReq = store.count();
        countReq.onsuccess = () => {
            let over = countReq.result - MAX_ENTRIES;
            if (over <= 0) return;
            /** @type {Array<{ path: string, t: number }>} */
            const rows = [];
            const cursorReq = store.openCursor();
            cursorReq.onsuccess = () => {
                const cursor = cursorReq.result;
                if (cursor) {
                    rows.push({ path: cursor.value.path, t: cursor.value.t || 0 });
                    cursor.continue();
                    return;
                }
                rows.sort((a, b) => a.t - b.t);
                for (let i = 0; i < over && i < rows.length; i++) {
                    store.delete(rows[i].path);
                }
            };
        };
    }

    /** @returns {Promise<FluteHtmlToImage|undefined>} */
    function loadLib() {
        if (window.htmlToImage) return Promise.resolve(window.htmlToImage);
        return new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = LIB_URL;
            s.async = true;
            s.onload = () => resolve(window.htmlToImage);
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    function captureWorthy() {
        // The preview pane is hidden at this breakpoint in main.scss.
        if (window.matchMedia('(max-width: 980px)').matches || document.hidden) return false;
        const p = location.pathname;
        if (p.startsWith('/admin') || p.startsWith('/api')) return false;
        return !!document.body && document.body.scrollHeight > 200;
    }

    // Clone budget: html-to-image copies every computed style of every node on the
    // main thread; past this many nodes the thumbnail is not worth the jank.
    const MAX_NODES = 600;
    const MAX_DOM = 5000;
    // Copy only what shows at thumbnail size, not all ~400 computed properties per node.
    const STYLE_PROPS = [
        'display', 'position', 'top', 'right', 'bottom', 'left', 'z-index', 'float', 'clear', 'box-sizing',
        'width', 'height', 'min-width', 'min-height', 'max-width', 'max-height', 'aspect-ratio',
        'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
        'border-top-style', 'border-right-style', 'border-bottom-style', 'border-left-style',
        'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color',
        'border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius',
        'overflow-x', 'overflow-y', 'visibility', 'opacity', 'transform', 'transform-origin', 'clip-path', 'filter',
        'flex-direction', 'flex-wrap', 'flex-grow', 'flex-shrink', 'flex-basis', 'order',
        'justify-content', 'justify-items', 'justify-self', 'align-items', 'align-content', 'align-self',
        'row-gap', 'column-gap', 'grid-template-columns', 'grid-template-rows', 'grid-template-areas', 'grid-area',
        'grid-column-start', 'grid-column-end', 'grid-row-start', 'grid-row-end',
        'grid-auto-flow', 'grid-auto-columns', 'grid-auto-rows',
        'color', 'background-color', 'background-image', 'background-size', 'background-position',
        'background-repeat', 'background-clip', 'box-shadow', 'text-shadow',
        'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'letter-spacing',
        'text-align', 'text-transform', 'text-decoration-line', 'text-overflow', 'white-space', 'word-break',
        'overflow-wrap', 'vertical-align', 'list-style-type', 'object-fit', 'object-position',
        '-webkit-line-clamp', '-webkit-box-orient', 'fill', 'stroke', 'stroke-width', 'border-collapse',
        'text-wrap-mode', 'text-wrap-style', 'content', 'column-count', 'column-width', 'break-inside',
        'appearance', '-webkit-text-fill-color', '-webkit-background-clip', 'background-origin', 'isolation',
        'mix-blend-mode', 'stroke-linecap', 'stroke-linejoin', 'mask-image', 'mask-size', 'mask-position',
        'mask-repeat', '-webkit-mask-image', '-webkit-mask-size', '-webkit-mask-position', '-webkit-mask-repeat',
    ];

    // An attribute that is not a valid XML name (`hx-on::x`, `@click`, `:class`,
    // `x-on:click`) makes the serialized SVG unparseable, so the whole capture fails.
    /** @param {Element} el @returns {boolean} */
    function xmlUnsafe(el) {
        return el.getAttributeNames().some((n) => /[^\w.:-]|^[^A-Za-z_]/.test(n)
            || (n.includes(':') && !/^(xml|xlink|xmlns):[\w.-]+$/.test(n)));
    }

    // Inlining an image means fetching it; another host without CORS headers refuses,
    // and every refusal is a console error on the visitor's page. Such images are left out.
    /** @param {Element} el @returns {boolean} */
    function foreignImage(el) {
        if (!(el instanceof HTMLImageElement)) return false;
        const src = el.currentSrc || el.getAttribute('src') || '';
        if (src === '' || /^(data|blob):/i.test(src)) return false;
        try {
            return new URL(src, location.href).origin !== location.origin;
        } catch (e) {
            return true;
        }
    }

    // Fixed overlays / the search UI itself must not bleed into the snapshot; nodes
    // outside the captured box are never cloned.
    /** @param {{ bottom: number, right: number }} box @returns {(node: Node) => boolean} */
    function nodeFilter(box) {
        let budget = MAX_NODES;
        return function (node) {
            if (!(node instanceof Element)) return true;
            if (node.tagName === 'SCRIPT' || node.tagName === 'NOSCRIPT') return false;
            const cl = node.classList;
            if (cl && (cl.contains('global-search') || cl.contains('flute-cb') || cl.contains('flute-cmdk'))) {
                return false;
            }
            const r = node.getBoundingClientRect();
            if (r.top >= box.bottom || r.left >= box.right || xmlUnsafe(node)) return false;
            if (foreignImage(node)) return false;
            // An <img> with no source draws nothing, and the library would read its empty address: the whole page again.
            if (node instanceof HTMLImageElement && !node.currentSrc) return false;
            return budget-- > 0;
        };
    }

    /** @param {string} url @returns {Promise<string|null>} */
    async function inline(url) {
        try {
            const res = await fetch(url, { cache: 'force-cache' });
            if (!res.ok) return null;
            const blob = await res.blob();
            return await new Promise((resolve) => {
                const reader = new FileReader();
                reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : null);
                reader.onerror = () => resolve(null);
                reader.readAsDataURL(blob);
            });
        } catch (e) {
            return null;
        }
    }

    async function capture() {
        if (!captureWorthy()) return;

        const path = location.pathname;
        const existing = await idbGet(path);
        if (existing && (Date.now() - existing.t) < TTL_MS) return;

        let lib;
        try {
            lib = await loadLib();
        } catch (e) {
            return;
        }
        if (!lib || typeof lib.toJpeg !== 'function') return;

        try {
            // The full <body> (navbar/footer/overlays, often with cross-origin
            // media) reliably breaks the foreignObject render; the main content
            // node is both the meaningful thumbnail and small enough to succeed.
            const node = /** @type {HTMLElement} */ (document.querySelector('#main') || document.querySelector('main') || document.body);
            if (node.getElementsByTagName('*').length > MAX_DOM) throw new Error('dom too large');
            const w = Math.min(node.clientWidth || window.innerWidth, 1600);
            const h = Math.min(node.clientHeight || window.innerHeight, 900);
            const rect = node.getBoundingClientRect();
            const canvasH = Math.round((h * WIDTH) / w);
            const bg = getComputedStyle(document.body).backgroundColor;

            // The library fetches a picture once per <img>, so a list repeating one emblem fires dozens of identical
            // requests at once. Each address is read once here and handed over inline; a picture drawn from srcset
            // is read at the size shown.
            /** @type {Array<[HTMLImageElement, string]>} */
            const shown = [];
            /** @type {Map<string, Promise<string|null>>} */
            const inlined = new Map();
            const imgs = Array.from(node.getElementsByTagName('img')).filter((img) => {
                const src = img.getAttribute('src');
                return src !== null && img.currentSrc !== '' && !foreignImage(img) && !/^(data|blob):/i.test(img.currentSrc)
                    && img.getBoundingClientRect().top < rect.top + h;
            });
            imgs.forEach((img) => {
                if (!inlined.has(img.currentSrc)) inlined.set(img.currentSrc, inline(img.currentSrc));
            });
            await Promise.all(imgs.map(async (img) => {
                const data = await inlined.get(img.currentSrc);
                shown.push([img, /** @type {string} */ (img.getAttribute('src'))]);
                img.setAttribute('src', data || IMG_PLACEHOLDER);
            }));

            const dataUrl = await lib.toJpeg(node, {
                quality: 0.72,
                backgroundColor: (bg && bg !== 'rgba(0, 0, 0, 0)') ? bg : '#0b0b0b',
                width: w,
                height: h,
                canvasWidth: WIDTH,
                canvasHeight: canvasH,
                pixelRatio: 1,
                cacheBust: false,
                filter: nodeFilter({ bottom: rect.top + h, right: rect.left + w }),
                includeStyleProperties: STYLE_PROPS,
                imagePlaceholder: IMG_PLACEHOLDER,
                skipFonts: true,
            }).finally(() => shown.forEach(([img, src]) => img.setAttribute('src', src)));

            if (dataUrl && dataUrl.length > 1500) {
                await idbPut({ path: path, t: Date.now(), img: dataUrl });
                return;
            }
        } catch (e) { /* capture failed — leave the fallback icon */ }

        // Remember the miss too, so a page that cannot be captured is not re-cloned
        // on every visit. Retried after TTL.
        await idbPut({ path: path, t: Date.now(), img: null });
    }

    window.FluteSearchThumbs = {
        get: async (/** @type {string} */ path) => {
            const rec = await idbGet(path);
            return rec && rec.img && (Date.now() - rec.t) < TTL_MS ? rec.img : null;
        },
    };

    function schedule() {
        const run = () => capture();
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(run, { timeout: 4000 });
        } else {
            setTimeout(run, 1500);
        }
    }

    if (document.readyState === 'complete') {
        schedule();
    } else {
        window.addEventListener('load', schedule, { once: true });
    }
})();
