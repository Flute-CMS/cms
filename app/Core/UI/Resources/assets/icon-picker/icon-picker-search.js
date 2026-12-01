// @ts-check
/**
 * Icon picker search: typed words (ru or en) expand via icon-picker-words.js and score icon names; every query word must match.
 */
(function (global) {
    'use strict';

    var found = global.__fluteIcons;

    if (!found || found.search) return;

    var ns = /** @type {FluteIconsNs} */ (found);

    var CYRILLIC = /[а-я]/;

    /** @param {unknown} q */
    function norm(q) {
        return String(q || '').toLowerCase().replace(/ё/g, 'е').trim();
    }

    /**
     * @param {string} token
     * @returns {Array<{alt: string, w: number, exact?: boolean}>} what one typed word may mean
     */
    function expand(token) {
        /** @type {Array<{alt: string, w: number, exact?: boolean}>} */
        var out = [];
        if (CYRILLIC.test(token)) {
            Object.keys(ns.ru || {}).forEach(function (stem) {
                var hit = stem === token
                    || (token.length >= 2 && stem.indexOf(token) === 0)
                    || (stem.length >= 3 && token.indexOf(stem) === 0);
                // Translations match whole name words only: «корзина» → basket, not basketball.
                if (hit) ns.ru[stem].forEach(function (w) { out.push({ alt: w, w: 1, exact: true }); });
            });
            return out;
        }
        out.push({ alt: token, w: 1 });
        (ns.en || []).forEach(function (group) {
            var inGroup = group.some(function (g) { return g === token || (token.length >= 3 && g.indexOf(token) === 0); });
            if (inGroup) group.forEach(function (g) { if (g !== token) out.push({ alt: g, w: 0.8 }); });
        });
        return out;
    }

    /**
     * Letters of `needle` appear in `hay` in order ("shpcrt" ~ "shopping-cart").
     * @param {string} needle
     * @param {string} hay
     */
    function loose(needle, hay) {
        var i = 0;
        for (var j = 0; j < hay.length && i < needle.length; j++) {
            if (hay.charCodeAt(j) === needle.charCodeAt(i)) i++;
        }
        return i === needle.length;
    }

    /**
     * @param {FluteIconItem} item
     * @param {Array<{alt: string, w: number, exact?: boolean}>} alts
     * @param {string} raw
     */
    function scoreToken(item, alts, raw) {
        var best = 0;
        for (var a = 0; a < alts.length; a++) {
            var alt = alts[a].alt;
            var s = 0;
            if (item.words.indexOf(alt) >= 0 || item.base === alt) s = 3;
            else if (alts[a].exact) s = alt.indexOf('-') > 0 && item.base.indexOf(alt) >= 0 ? 3 : 0;
            else if (item.words.some(function (w) { return w.indexOf(alt) === 0; })) s = 2;
            else if (alt.length >= 3 && item.base.indexOf(alt) >= 0) s = 1;
            s *= alts[a].w;
            if (s > best) best = s;
        }
        if (!best && raw.length >= 4 && !CYRILLIC.test(raw) && loose(raw, item.base.replace(/-/g, ''))) best = 0.4;
        return best;
    }

    /**
     * @param {string} query
     * @param {FluteIconItem[]} items the scope (a pack style, or every pack's canonical list)
     * @returns {FluteIconItem[]} matches, best first
     */
    ns.search = function (query, items) {
        var q = norm(query);
        var tokens = q.split(/[\s,\-_.]+/).filter(Boolean);
        if (!tokens.length) return [];
        var plans = tokens.map(function (t) { return { raw: t, alts: expand(t) }; });
        var joined = tokens.join('-');
        /** @type {Array<{item: FluteIconItem, score: number}>} */
        var hits = [];

        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            var total = 0;
            for (var p = 0; p < plans.length; p++) {
                var s = scoreToken(item, plans[p].alts, plans[p].raw);
                if (!s) { total = 0; break; }
                total += s;
            }
            if (!total) continue;
            // The thing itself first: "steam" = steam, steam-logo, brand-steam; then names that
            // start with the word (steam-symbol, steamdb); names that merely contain it (bowl-steam) last.
            var core = item.base.replace(/^brand-/, '').replace(/-logo$/, '');
            if (item.base === joined || core === joined) total += 5;
            else if (item.words[0] === tokens[0]) total += 1.5;
            else if (item.base.indexOf(joined) === 0) total += 1;
            hits.push({ item: item, score: total });
        }

        hits.sort(function (a, b) {
            return b.score - a.score || a.item.base.length - b.item.base.length || a.item.base.localeCompare(b.item.base);
        });
        return hits.map(function (h) { return h.item; });
    };

    /**
     * Edit distance where swapping two neighbours costs one ("crat" is 1 from "cart").
     * @param {string} a
     * @param {string} b
     */
    function distance(a, b) {
        /** @type {number[][]} */
        var d = [];
        for (var i = 0; i <= a.length; i++) {
            d[i] = [i];
            for (var k = 1; k <= b.length; k++) {
                if (!i) { d[i][k] = k; continue; }
                var cost = a[i - 1] === b[k - 1] ? 0 : 1;
                d[i][k] = Math.min(d[i - 1][k] + 1, d[i][k - 1] + 1, d[i - 1][k - 1] + cost);
                if (i > 1 && k > 1 && a[i - 1] === b[k - 2] && a[i - 2] === b[k - 1]) d[i][k] = Math.min(d[i][k], d[i - 2][k - 2] + 1);
            }
        }
        return d[a.length][b.length];
    }

    /** A near word that does match something ("crat" → "cart", «карзина» → "cart"), or ''. */
    /** @param {string} query */
    ns.suggest = function (query) {
        var q = norm(query).split(/\s+/)[0] || '';
        if (q.length < 3) return '';
        var best = '';
        var bestD = 3;
        if (CYRILLIC.test(q)) {
            Object.keys(ns.ru || {}).forEach(function (stem) {
                var d = distance(q.slice(0, stem.length), stem);
                if (d < bestD && d <= 1 + (stem.length > 5 ? 1 : 0)) {
                    bestD = d;
                    best = ns.ru[stem][0];
                }
            });
            return best;
        }
        /** @type {string[]} */
        var words = [];
        (ns.en || []).forEach(function (g) { words.push.apply(words, g); });
        Object.keys(ns.ru || {}).forEach(function (stem) { words.push.apply(words, ns.ru[stem]); });
        words.forEach(function (w) {
            var d = distance(q, w);
            if (d < bestD && d <= 2 && w !== q) {
                bestD = d;
                best = w;
            }
        });
        return best;
    };

    /**
     * The curated set, resolved in one pack style. `brands` allows the Simple
     * Icons fallback for logos the pack lacks.
     * @param {string} prefix
     * @param {string} style
     * @param {boolean} brands
     */
    ns.popularIn = function (prefix, style, brands) {
        /** @type {Map<string, FluteIconItem>} */
        var byBase = new Map();
        ns.list(prefix, style).forEach(function (it) { byBase.set(it.base, it); });
        /** @type {FluteIconItem[]} */
        var out = [];
        (ns.popular || []).forEach(function (concept) {
            /** @type {FluteIconItem | null} */
            var hit = null;
            for (var i = 0; i < concept.names.length && !hit; i++) hit = byBase.get(concept.names[i]) || null;
            if (!hit && concept.brand && brands) hit = ns.item('si.brands.' + concept.brand);
            if (hit && out.indexOf(hit) < 0) out.push(hit);
        });
        return out;
    };
})(window);
