// @ts-check
// Dev indicator state: current page, background requests, per-tab history (sessionStorage) and cached summaries.
(function () {
    /** @type {any} */
    var NS = (window.__fluteDevbar = window.__fluteDevbar || {});
    var HISTORY = 'flute-devbar-history';
    var MAX = 30;
    // A polling page keeps adding requests: only the latest ones stay listed and cached.
    var KEEP = 200;

    NS.cache = NS.cache || {};
    NS.subs = NS.subs || [];
    NS.listeners = NS.listeners || [];

    /** @param {Storage} store @param {string} key */
    NS.read = function (store, key) {
        try { return store.getItem(key); } catch (e) { return null; }
    };
    /** @param {Storage} store @param {string} key @param {string|null} value */
    NS.write = function (store, key, value) {
        try {
            if (value === null) store.removeItem(key);
            else store.setItem(key, value);
        } catch (e) { /* private mode */ }
    };

    NS.history = function () {
        try { return JSON.parse(NS.read(sessionStorage, HISTORY) || '[]') || []; } catch (e) { return []; }
    };

    /** @param {any} entry */
    function remember(entry) {
        var list = NS.history().filter(function (/** @type {any} */ e) { return e.t !== entry.t; });
        list.push(entry);
        NS.write(sessionStorage, HISTORY, JSON.stringify(list.slice(-MAX)));
    }

    NS.changed = function () {
        NS.listeners.forEach(function (/** @type {Function} */ fn) {
            try { fn(); } catch (e) { /* a broken view never breaks capture */ }
        });
    };

    /** A full page (first load, live reload or boosted navigation). @param {any} entry */
    NS.setPage = function (entry) {
        if (NS.page && NS.page.t === entry.t) return;
        entry.k = 'page';
        NS.page = entry;
        NS.subs = [];
        NS.view = entry.t;
        remember(entry);
        NS.changed();
    };

    /** @param {any} entry */
    NS.addSub = function (entry) {
        for (var i = 0; i < NS.subs.length; i++) {
            if (NS.subs[i].t === entry.t) return;
        }
        if (NS.page && NS.page.t === entry.t) return;
        NS.subs.push(entry);
        if (NS.subs.length > KEEP) NS.subs.shift();
        remember(entry);
        NS.changed();
    };

    /** @param {string} t */
    NS.find = function (t) {
        if (NS.page && NS.page.t === t) return NS.page;
        var all = NS.subs.concat(NS.history());
        for (var i = 0; i < all.length; i++) if (all[i].t === t) return all[i];
        return null;
    };

    /** Issues across the page and its background requests, for the pill. */
    NS.totals = function () {
        var p = NS.page || { i: 0, l: 'ok' };
        var count = p.i || 0;
        var level = count ? p.l : 'ok';
        NS.subs.forEach(function (/** @type {any} */ s) {
            if (!(s.i > 0)) return;
            count += s.i;
            if (s.l === 'error') level = 'error';
            else if (level === 'ok') level = 'warn';
        });
        return { count: count, level: level };
    };

    /** @param {string} key @param {Object<string, any>} [args] */
    NS.t = function (key, args) {
        var text = (NS.strings && NS.strings[key]) || key;
        Object.keys(args || {}).forEach(function (k) {
            text = text.split(':' + k).join(String(/** @type {any} */ (args)[k]));
        });
        return text;
    };

    /** Keys are `base_one|few|many|other`, for the page locale. @param {string} base @param {number} n */
    NS.plural = function (base, n) {
        var form = 'other';
        try { form = new Intl.PluralRules(NS.locale || 'en').select(n); } catch (e) { /* old browser */ }
        var key = NS.strings && NS.strings[base + '_' + form] ? base + '_' + form : base + '_other';
        return NS.t(key, { count: n });
    };

    /** @param {string} t @returns {Promise<any>} */
    NS.summary = function (t) {
        if (NS.cache[t]) return Promise.resolve(NS.cache[t]);
        return fetch(NS.base + '/' + encodeURIComponent(t) + '/summary', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        }).then(function (r) {
            if (r.ok) return r.json().then(function (d) {
                var keys = Object.keys(NS.cache);
                if (keys.length >= KEEP) delete NS.cache[keys[0]];
                return (NS.cache[t] = d);
            });
            return r.text().then(function (body) {
                throw new Error(body.indexOf('not_found') !== -1 ? 'gone' : 'denied');
            });
        });
    };

    /** @param {number} ms */
    NS.ms = function (ms) {
        ms = Number(ms) || 0;
        if (ms >= 1000) return (ms / 1000).toFixed(ms >= 10000 ? 0 : 1) + ' ' + NS.t('s');
        return (ms >= 10 ? Math.round(ms) : ms.toFixed(1)) + ' ' + NS.t('ms');
    };

    /** @param {number} bytes */
    NS.mb = function (bytes) {
        return (bytes / 1048576).toFixed(bytes >= 10485760 ? 0 : 1) + ' ' + NS.t('mb');
    };

    /** <wbr>, so a copied path stays clean. @param {string} text */
    NS.breakable = function (text) {
        var f = document.createDocumentFragment();
        String(text).split(/(?<=[\\/])/).forEach(function (part, i) {
            if (i) f.append(document.createElement('wbr'));
            f.append(part);
        });
        return f;
    };

    NS.reduced = function () {
        return !!(typeof window.matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches);
    };

    /** @param {HTMLElement} node @param {string} cls */
    NS.replay = function (node, cls) {
        node.classList.remove(cls);
        void node.offsetWidth; // ponytail: one forced reflow per open, only to restart the keyframes
        node.classList.add(cls);
    };

    /** @param {HTMLElement} node */
    NS.countUp = function (node) {
        var text = node.textContent || '';
        var m = text.match(/^(\d+(?:[.,]\d+)?)(.*)$/);
        if (!m || NS.reduced()) return;
        var target = parseFloat(m[1].replace(',', '.'));
        var decimals = (m[1].split(/[.,]/)[1] || '').length;
        var suffix = m[2];
        var start = performance.now();
        /** @param {number} now */
        function frame(now) {
            var k = Math.min(1, (now - start) / 250);
            var eased = 1 - Math.pow(1 - k, 3);
            node.textContent = (target * eased).toFixed(decimals) + suffix;
            if (k < 1) requestAnimationFrame(frame);
            else node.textContent = text;
        }
        requestAnimationFrame(frame);
    };

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    NS.el = function (tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    };
})();
