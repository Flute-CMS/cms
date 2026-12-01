// @ts-check
/**
 * FluteStore: a small reactive layer for Blade pages. Expressions run through a tokenizer and interpreter, never eval or new Function (CSP-safe).
 * Typed via JSDoc against types/flute-stores.d.ts, generated from the PHP StoreSchema classes.
 * The server stays the source of truth: `@store` hydrates, `$wire()` posts to /wire, flute:store.patch folds server state back in.
 * Entry point: its chunks (flute-store-reactive, -parse, -eval, -dom) load first, in `ui::partials.store-scripts` order.
 */
(function (global) {
    var doc = global.document;
    if (global.FluteStore && global.FluteStore.__version) {
        return;
    }

    var parts = global.__fluteStoreParts;
    if (!parts) {
        if (global.console) console.error('[FluteStore] chunks missing: load ui::partials.store-scripts, not flute-store.js alone');
        return;
    }
    var reactive = parts.reactive;
    var stores = parts.stores;
    var walk = parts.walk;
    var warn = parts.warn;

    /** @type {Record<string, any>} */
    var pending = {};

    /**
     * @param {string} name @param {Record<string, any>} def @returns {any}
     */
    function define(name, def) {
        var store = reactive(def || {});
        stores[name] = store;
        if (pending[name]) {
            applyState(store, pending[name]);
            delete pending[name];
        }
        return store;
    }

    /** @param {any} store @param {Record<string, any>} data */
    function applyState(store, data) {
        Object.keys(data || {}).forEach(function (k) {
            if (typeof store[k] !== 'function') {
                store[k] = data[k];
            }
        });
    }

    function hydrateFromDom() {
        var nodes = doc.querySelectorAll('script[type="application/json"][data-flute-store]');
        Array.prototype.forEach.call(nodes, function (sc) {
            try {
                var name = sc.getAttribute('data-flute-store');
                var data = JSON.parse(sc.textContent || '{}');
                if (stores[name]) {
                    applyState(stores[name], data);
                } else {
                    pending[name] = data;
                }
            } catch (e) {
                /* malformed hydration island — ignore */
            }
        });
    }

    /**
     * Posts a server action to /wire; server `flute:store.patch` events fold back in via wireServerPatches().
     * @param {string} surface @param {string} action @param {Record<string, any>} [data]
     */
    function $wire(surface, action, data) {
        var ui = global.FluteUI;
        if (ui && typeof ui.dispatch === 'function') {
            return ui.dispatch(surface, action, data || {});
        }
        if (global.Flute && typeof global.Flute.dispatch === 'function') {
            return global.Flute.dispatch(surface, action, data || {});
        }
        warn('Wire transport (FluteUI) not loaded — include flute-ui.js to use $wire');
        return undefined;
    }

    function wireServerPatches() {
        if (!doc.body || doc.body.__fluteStorePatched) {
            return;
        }
        doc.body.__fluteStorePatched = true;
        doc.body.addEventListener('flute:store.patch', function (/** @type {any} */ e) {
            var p = (e && e.detail) || {};
            var s = p.store && stores[p.store];
            if (s && p.patch) {
                applyState(s, p.patch);
            }
        });
    }

    /** @param {any} [root] */
    function start(root) {
        hydrateFromDom();
        walk(root || doc.body, [stores]);
        wireServerPatches();
    }

    var FluteStore = {
        __version: 3,
        signal: parts.signal,
        computed: parts.computed,
        effect: parts.effect,
        reactive: reactive,
        define: define,
        store: function (/** @type {string} */ name) {
            return stores[name];
        },
        start: start,
        $wire: $wire,
        __internal: { parse: parts.parse, evalNode: parts.evalNode, run: parts.run, reactive: reactive, stores: stores },
    };
    global.FluteStore = FluteStore;
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = FluteStore;
    }

    if (doc) {
        doc.dispatchEvent(new CustomEvent('flute:store-ready', { detail: FluteStore }));
        if (doc.readyState === 'loading') {
            doc.addEventListener('DOMContentLoaded', function () {
                start();
            });
        } else {
            setTimeout(function () {
                start();
            }, 0);
        }
    }
})(typeof window !== 'undefined' ? window : /** @type {Window & typeof globalThis} */ (globalThis));
