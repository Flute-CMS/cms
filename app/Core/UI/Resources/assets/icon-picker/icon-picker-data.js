// @ts-check
/**
 * Icon picker data: config, icon index, search, recents, lazy SVG cache. Shared via `window.__fluteIcons`.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var raw = (global.__fluteIcons = global.__fluteIcons || {});

    if (!doc || raw.load) return;

    var ns = /** @type {FluteIconsNs} */ (raw);

    var RECENT_KEY = 'flute.icon-picker.recent';
    var RECENT_MAX = 16;
    var BATCH = 100;

    /** @type {FluteIconConfig | null} */
    var cfg = null;

    ns.config = function () {
        if (cfg) return cfg;
        var tag = doc.getElementById('flute-icon-picker-config');
        /** @type {Partial<FluteIconConfig>} */
        var c;
        try {
            c = JSON.parse((tag && tag.textContent) || '{}');
        } catch (e) {
            c = {};
        }
        c.urls = c.urls || {};
        c.text = c.text || {};
        c.styles = c.styles || {};
        c.packStyles = c.packStyles || {};
        cfg = /** @type {FluteIconConfig} */ (c);
        return cfg;
    };

    /** @param {string} key @param {Object<string, string|number>} [repl] */
    ns.t = function (key, repl) {
        var s = ns.config().text[key];
        if (typeof s !== 'string' || s === '') s = key;
        if (repl) {
            Object.keys(repl).forEach(function (k) { s = s.split(':' + k).join(String(repl[k])); });
        }
        return s;
    };

    /**
     * "1 512 иконок" — the plural form the locale asks for.
     * @param {number} n
     * @param {string} [prefix]
     */
    ns.count = function (n, prefix) {
        var locale = ns.config().locale || 'en';
        var cat = 'other';
        try { cat = new Intl.PluralRules(locale).select(n); } catch (e) { /* default */ }
        var key = (prefix || 'count') + '_' + cat;
        var text = ns.config().text[key] ? key : (prefix || 'count') + '_other';
        return ns.t(text, { count: n.toLocaleString(locale) });
    };

    /** @param {string} tag @param {string} [cls] @param {string} [text] @returns {HTMLElement} */
    ns.el = function (tag, cls, text) {
        var node = doc.createElement(tag);
        if (cls) node.className = cls;
        if (text != null) node.textContent = text;
        return node;
    };

    /**
     * A server-rendered <x-icon> from the partial's templates (chrome glyphs).
     * @param {string} name
     */
    ns.glyph = function (name) {
        var span = ns.el('span', 'flute-ip__glyph');
        span.setAttribute('aria-hidden', 'true');
        var tpl = doc.querySelector('template[data-flute-icon-picker-icon="' + name + '"]');
        if (tpl instanceof HTMLTemplateElement) span.appendChild(tpl.content.cloneNode(true));
        return span;
    };

    /** @param {string} prefix @param {string} style */
    ns.styleLabel = function (prefix, style) {
        var c = ns.config();
        return (c.packStyles[prefix] && c.packStyles[prefix][style]) || c.styles[style] || style;
    };

    /** @type {Promise<FluteIconIndex> | null} */
    var loading = null;
    /** @type {FluteIconIndex | null} */
    var index = null;
    /** @type {Map<string, FluteIconItem[]>} */
    var lists = new Map();

    /**
     * @param {string} prefix
     * @param {string} raw
     * @param {boolean} hasStyles
     * @returns {FluteIconItem}
     */
    function makeItem(prefix, raw, hasStyles) {
        var dot = raw.indexOf('.');
        var style = hasStyles && dot > 0 ? raw.slice(0, dot) : '';
        var base = style ? raw.slice(dot + 1) : raw;
        if (prefix === 'ph' && style && style !== 'regular' && base.slice(-(style.length + 1)) === '-' + style) {
            base = base.slice(0, -(style.length + 1));
        }
        return { key: prefix + '.' + raw, prefix: prefix, style: style, base: base, words: base.split('-') };
    }

    /** @returns {Promise<FluteIconIndex>} */
    ns.load = function () {
        if (index) return Promise.resolve(index);
        if (loading) return loading;
        loading = global
            .fetch(ns.config().urls.all, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (data) {
                /** @type {Map<string, FluteIconItem>} */
                var byKey = new Map();
                /** @type {FluteIconPack[]} */
                var packs = (Array.isArray(data) ? data : []).map(function (p) {
                    var styles = Array.isArray(p.categories) ? p.categories.slice() : [];
                    // Spelled-out logos stay resolvable (a stored value) but out of every grid and search.
                    var wordmarks = new Set(p.wordmarks || []);
                    /** @type {FluteIconItem[]} */
                    var items = [];
                    (p.icons || []).forEach(/** @param {unknown} raw */ function (raw) {
                        var item = makeItem(p.prefix, String(raw), styles.length > 0);
                        byKey.set(item.key, item);
                        if (!wordmarks.has(raw)) items.push(item);
                    });
                    return { prefix: p.prefix, name: p.name || p.prefix, styles: styles, items: items };
                });
                packs.sort(function (a, b) { return a.name.localeCompare(b.name); });
                index = { packs: packs, byKey: byKey };
                return index;
            })
            .catch(function (e) {
                loading = null; // a retry fetches again
                throw e;
            });
        return loading;
    };

    ns.pack = function (prefix) {
        return index ? index.packs.filter(function (p) { return p.prefix === prefix; })[0] || null : null;
    };

    ns.item = function (key) {
        return index ? index.byKey.get(key) || null : null;
    };

    /** A key the index does not know (removed pack, legacy value): still shown as "current". */
    ns.itemFor = function (key) {
        var known = ns.item(key);
        if (known) return known;
        var parts = String(key).split('.');
        return makeItem(parts[0], parts.slice(1).join('.'), parts.length > 2);
    };

    ns.defaultStyle = function (pack) {
        if (!pack || !pack.styles.length) return '';
        var pref = ns.stylePreference || [];
        for (var i = 0; i < pref.length; i++) {
            if (pack.styles.indexOf(pref[i]) >= 0) return pref[i];
        }
        return pack.styles[0];
    };

    /** Every icon of one pack style (or of a pack without styles). */
    ns.list = function (prefix, style) {
        var id = prefix + '|' + style;
        var cached = lists.get(id);
        if (cached) return cached;
        var pack = ns.pack(prefix);
        var out = pack ? pack.items.filter(function (it) { return !style || it.style === style; }) : [];
        lists.set(id, out);
        return out;
    };

    /** One icon per name across a pack's styles, in style preference: the "all packs" view. */
    ns.canonical = function (prefix) {
        var id = prefix + '|*';
        var cached = lists.get(id);
        if (cached) return cached;
        var pack = ns.pack(prefix);
        /** @type {FluteIconItem[]} */
        var out = [];
        if (pack) {
            var pref = (ns.stylePreference || []).concat(pack.styles);
            var seen = new Map();
            pack.items.forEach(function (it) {
                var had = seen.get(it.base);
                if (!had || pref.indexOf(it.style) < pref.indexOf(had.style)) seen.set(it.base, it);
            });
            out = Array.from(seen.values()).sort(function (a, b) { return a.base.localeCompare(b.base); });
        }
        lists.set(id, out);
        return out;
    };

    ns.label = function (item) {
        var s = String(item.base || '').replace(/-/g, ' ');
        return s.charAt(0).toUpperCase() + s.slice(1);
    };

    ns.recent = function () {
        try {
            var list = JSON.parse(global.localStorage.getItem(RECENT_KEY) || '[]');
            return Array.isArray(list) ? list.filter(function (k) { return typeof k === 'string'; }) : [];
        } catch (e) {
            return [];
        }
    };

    ns.remember = function (key) {
        if (!key) return;
        try {
            var list = ns.recent().filter(function (k) { return k !== key; });
            list.unshift(key);
            global.localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
        } catch (e) { /* storage off: no recents, nothing breaks */ }
    };

    var svgs = new Map();
    var queue = new Set();
    var listeners = new Set();
    var flushTimer = 0;
    var busy = false;

    /** @param {unknown} markup */
    function parseSvg(markup) {
        try {
            var root = new global.DOMParser().parseFromString(String(markup), 'image/svg+xml').documentElement;
            if (root && root.nodeName.toLowerCase() === 'svg') return doc.importNode(root, true);
        } catch (e) { /* not an svg */ }
        return null;
    }

    /** A fresh <svg> node for a key, or null (not loaded yet, or missing → false). */
    ns.svg = function (key) {
        var node = svgs.get(key);
        if (node === undefined) return null;
        return node ? node.cloneNode(true) : false;
    };

    ns.svgMarkup = function (key) {
        var node = svgs.get(key);
        return node ? node.outerHTML : '';
    };

    /** @param {(keys: string[]) => void} fn */
    ns.onSvg = function (fn) {
        listeners.add(fn);
        return function () { listeners.delete(fn); };
    };

    /** Ask for SVGs; they arrive in batches and every listener hears which keys landed. */
    ns.want = function (keys) {
        keys.forEach(function (k) { if (k && !svgs.has(k)) queue.add(k); });
        if (queue.size && !flushTimer) flushTimer = global.setTimeout(flush, 30);
    };

    function flush() {
        flushTimer = 0;
        if (busy || !queue.size) return;
        var keys = Array.from(queue).slice(0, BATCH);
        keys.forEach(function (k) { queue.delete(k); });
        busy = true;
        var base = ns.config().urls.batch;
        var url = base + (base.indexOf('?') < 0 ? '?' : '&') + keys.map(function (k) { return 'paths[]=' + encodeURIComponent(k); }).join('&');
        global
            .fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : { icons: [] }; })
            .catch(function () { return null; })
            .then(function (data) {
                busy = false;
                if (!data) {
                    // Nothing is cached, so waiting callers settle on '' and the next demand asks again.
                    listeners.forEach(function (fn) { fn(keys); });
                    if (queue.size) flushTimer = global.setTimeout(flush, 400);
                    return;
                }
                (data.icons || []).forEach(/** @param {{path: string, svg: string}} icon */ function (icon) { svgs.set(icon.path, parseSvg(icon.svg)); });
                keys.forEach(function (k) { if (!svgs.has(k)) svgs.set(k, false); });
                listeners.forEach(function (fn) { fn(keys); });
                if (queue.size) flush();
            });
    }

    /** Resolve once one key's SVG markup is known ('' when it does not exist). */
    ns.svgFor = function (key) {
        if (svgs.has(key)) return Promise.resolve(ns.svgMarkup(key));
        return new Promise(function (resolve) {
            var off = ns.onSvg(function (keys) {
                if (keys.indexOf(key) >= 0) {
                    off();
                    resolve(ns.svgMarkup(key));
                }
            });
            ns.want([key]);
        });
    };
})(window);
