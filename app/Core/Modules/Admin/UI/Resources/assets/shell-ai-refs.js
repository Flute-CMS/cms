// @ts-check
/**
 * Flute AI record chips in answers: hydrate(root) turns flute:// refs into record chips. A ref the server does not return stays plain text, never a dead link.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIRefs) {
        return;
    }

    /** @type {Record<string, any>} resolved chip, or null = plain text */
    var cache = {};
    /** @type {Record<string, true>} */
    var queue = {};
    var timer = 0;
    var busy = false;
    var MAX = 60;

    function T() {
        return (/** @type {any} */ (global).FluteAIL10n || {}).refs || {};
    }

    /** @param {Element} el */
    function refOf(el) {
        return el.getAttribute('data-ref') || '';
    }

    /** @param {ParentNode} root */
    function hydrate(root) {
        if (!root || !root.querySelectorAll) { return; }
        var cites = false;
        root.querySelectorAll('span[data-ref]:not([data-ref-done])').forEach(function (el) {
            var key = refOf(el);
            if (key.indexOf('source/') === 0) { cites = true; return; }
            if (Object.prototype.hasOwnProperty.call(cache, key)) { paint(el, cache[key]); }
            else { queue[key] = true; }
        });
        // A block re-rendered after the run settled (the stream's last paint)
        // resolves its citations against the list already under the message.
        var msg = cites && /** @type {Element} */ (root).closest ? /** @type {Element} */ (root).closest('.flute-ai-msg') : null;
        if (msg && msg.querySelector('.flute-ai-sources') && global.FluteAISources) { global.FluteAISources.cite(msg); }
        schedule();
    }

    function schedule() {
        if (timer || busy || !Object.keys(queue).length) { return; }
        timer = global.setTimeout(flush, 120);
    }

    function flush() {
        timer = 0;
        var base = (/** @type {any} */ (global).FluteAIBackend || {}).base;
        var keys = Object.keys(queue).slice(0, MAX);
        keys.forEach(function (k) { delete queue[k]; });
        if (!keys.length) { return; }
        if (!base) { settle(keys, {}); return; }
        busy = true;
        global.fetch(base + '/refs?r=' + encodeURIComponent(keys.join(',')), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        }).then(function (r) {
            return r.ok ? r.json() : { refs: {} };
        }).catch(function () {
            return null;
        }).then(function (data) {
            busy = false;
            // Offline: the words stay words; the next render asks again.
            if (!data) { return; }
            settle(keys, (data && data.refs) || {});
            schedule();
        });
    }

    /** @param {string[]} keys @param {Record<string, any>} refs */
    function settle(keys, refs) {
        keys.forEach(function (/** @type {string} */ k) { cache[k] = refs[k] || null; });
        doc.querySelectorAll('span[data-ref]:not([data-ref-done])').forEach(function (el) {
            var key = refOf(el);
            if (keys.indexOf(key) >= 0) { paint(el, cache[key]); }
        });
    }

    /** @param {unknown} p */
    function safePath(p) {
        return typeof p === 'string' && /^\/(?![\/\\])/.test(p) ? p : null;
    }

    /**
     * The panel's own modal, the way shell-ai-widgets.js opens one; id is the trusted record key.
     * @param {string} id @param {Record<string, any>} [params]
     */
    function openSurface(id, params) {
        /** @type {Record<string, any>} */
        var payload = { id: id, type: 'modal' };
        Object.keys(params || {}).forEach(function (k) {
            if (k !== 'id' && k !== 'type' && k !== 'url') { payload[k] = /** @type {any} */ (params)[k]; }
        });
        if (params && params.id != null) { payload.record = params.id; }
        var tables = /** @type {any} */ (global).FluteAdminTables;
        if (tables && typeof tables.openAdminSurface === 'function') { tables.openAdminSurface(payload); return; }
        doc.body.dispatchEvent(new CustomEvent('flute:surface.open', { detail: payload, bubbles: true }));
    }

    /** @param {Element} el @param {any} info */
    function paint(el, info) {
        el.setAttribute('data-ref-done', '');
        if (!info) { return; }
        var admin = safePath(info.url);
        if (!admin && !info.surface) { return; }

        var a = doc.createElement('a');
        a.className = 'flute-ai-ref';
        a.href = admin || '#';
        a.title = (info.type ? info.type + ' · ' : '') + info.label;
        if (info.type) {
            var type = doc.createElement('span');
            type.className = 'flute-ai-ref__type';
            type.textContent = info.type;
            a.appendChild(type);
        }
        var label = doc.createElement('span');
        label.className = 'flute-ai-ref__label';
        label.textContent = info.label;
        a.appendChild(label);
        var go = doc.createElement('span');
        go.className = 'flute-ai-ref__go';
        go.setAttribute('aria-hidden', 'true');
        go.textContent = '↗';
        a.appendChild(go);
        if (info.surface) {
            // The panel's own modal for the record; the admin path stays the href for a new tab.
            a.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) { return; }
                e.preventDefault();
                openSurface(info.surface, info.params);
            });
        }

        var frag = doc.createDocumentFragment();
        frag.appendChild(a);
        var site = safePath(info.site);
        if (site) {
            var s = doc.createElement('a');
            s.className = 'flute-ai-ref__site';
            s.href = site;
            s.target = '_blank';
            s.rel = 'noopener';
            s.textContent = T().site || 'site';
            frag.appendChild(doc.createTextNode(' '));
            frag.appendChild(s);
        }
        el.replaceWith(frag);
    }

    global.FluteAIRefs = { hydrate: hydrate, openSurface: openSurface };
})(window);
