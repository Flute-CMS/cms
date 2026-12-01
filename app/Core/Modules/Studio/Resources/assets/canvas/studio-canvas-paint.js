// @ts-check
/**
 * Repaints a page or zone body from the draft fragment and applies live theme tokens.
 * Stylesheets, block overrides and scripts a fresh render brings move to <head> once.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    /** @type {Record<string, number>} */
    var latest = {};
    var seq = 0;
    var SCROLL_KEY = 'flute-studio-canvas-scroll';
    var reloading = false;
    // Documents with text being typed in place: a repaint would take the caret, so it waits until the edit ends.
    /** @type {Record<string, boolean>} */
    var held = {};
    /** @type {Record<string, boolean>} */
    var skipped = {};
    /** @type {WeakMap<Node, string>} a painted node → the markup the server sent for it */
    var served = new WeakMap();
    // Path only: an absolute app.url on another host (127.0.0.1 vs localhost) would fail CORS on every repaint.
    var wire = new URL(C.config.wire, location.href).pathname;
    // Longest a repaint waits for new stylesheets and pictures before it lands anyway.
    var WAIT = 400;
    // The longest a swap waits for the scripts that asked to see it coming (C.paint.before).
    var GATE_MS = 3000;
    /** @type {((zone: Element) => Promise<unknown> | void)[]} */
    var gates = [];

    /** @param {StudioDocKey} key */
    function split(key) {
        var at = key.indexOf(':');

        return { kind: key.slice(0, at), value: key.slice(at + 1) };
    }

    /** @param {StudioDocKey} key @returns {Element | null} */
    function host(key) {
        var part = split(key);
        var attr = part.kind === 'zone' ? 'data-fs-zone' : 'data-fs-page';

        return document.querySelector('[' + attr + '="' + CSS.escape(part.value) + '"]');
    }

    /** A full reload that lands at the same scroll position; ready + labels go out again on load. */
    function reload() {
        if (reloading) return;
        reloading = true;
        try {
            sessionStorage.setItem(SCROLL_KEY, JSON.stringify({ path: location.pathname, x: global.scrollX, y: global.scrollY }));
        } catch (e) {
            // No storage: the reload starts at the top.
        }
        again();
    }

    /**
     * The editor loads the new page under a copy of it (no blank frame, scroll kept); outside the editor a replace
     * navigation keeps the old page on screen through the theme's cross-document view transition.
     */
    function again() {
        if (global.parent !== global) C.bridge.send('reload', {});
        else location.replace(location.href);
    }

    /** @param {boolean} [done] keep the position for one more pass: `pagereveal` comes before the pictures load */
    function restoreScroll(done) {
        try {
            var saved = JSON.parse(sessionStorage.getItem(SCROLL_KEY) || 'null');
            if (done !== false) sessionStorage.removeItem(SCROLL_KEY);
            if (saved && saved.path === location.pathname) global.scrollTo({ left: saved.x || 0, top: saved.y || 0, behavior: 'instant' });
        } catch (e) {
        }
    }

    /**
     * @param {DocumentFragment} fragment
     * @returns {Promise<unknown>[]} the new stylesheets loading: a block painted before its sheet flashes unstyled
     */
    function hoist(fragment) {
        /** @type {Promise<unknown>[]} */
        var loading = [];

        fragment.querySelectorAll('link[rel="stylesheet"]').forEach(function (link) {
            var href = link.getAttribute('href') || '';
            if (document.head.querySelector('link[href="' + CSS.escape(href) + '"]')) link.remove();
            else {
                loading.push(new Promise(function (done) { link.addEventListener('load', done); link.addEventListener('error', done); }));
                document.head.appendChild(link);
            }
        });
        fragment.querySelectorAll('style[data-fs-override]').forEach(function (style) {
            var type = style.getAttribute('data-fs-override') || '';
            document.querySelectorAll('style[data-fs-override="' + CSS.escape(type) + '"]').forEach(function (old) {
                old.remove();
            });
            document.head.appendChild(style);
        });
        fragment.querySelectorAll('script[src]').forEach(function (script) {
            var src = script.getAttribute('src') || '';
            script.remove();
            if (document.querySelector('script[src="' + CSS.escape(src) + '"]')) return;
            var fresh = document.createElement('script');
            fresh.src = src;
            document.head.appendChild(fresh);
        });

        return loading;
    }

    /** The draft revision a page answer was rendered from; the mark itself never reaches the page. @param {DocumentFragment} fragment */
    function revision(fragment) {
        var mark = fragment.querySelector('template[data-fs-revision]');

        if (!mark) return null;
        mark.remove();

        return mark.getAttribute('data-fs-revision');
    }

    /** What the server sent for a node: the page's own scripts change a block after it lands. @param {Node} node */
    function markup(node) {
        return served.get(node) || (node instanceof Element ? node.outerHTML.replace(/ data-fs-view="[^"]*"/g, '') : node.textContent || '');
    }

    /**
     * Pairs the answer with the host's children: every child the server sent again unchanged keeps its node, with its
     * pictures and whatever its scripts built, so nothing above the edited block changes height and the page does not
     * jump under the pointer. `fresh` are the nodes that will come in.
     * @param {Element} el @param {DocumentFragment} fragment
     */
    function plan(el, fragment) {
        /** @type {Map<string, Node[]>} */
        var old = new Map();
        /** @type {Node[]} */
        var fresh = [];

        el.childNodes.forEach(function (node) {
            var html = markup(node);

            old.set(html, (old.get(html) || []).concat(node));
        });
        var next = Array.from(fragment.childNodes).map(function (/** @type {Node} */ node) {
            var html = node instanceof Element ? node.outerHTML : node.textContent || '';
            var kept = (old.get(html) || []).shift() || node;

            served.set(kept, html);
            if (kept === node) fresh.push(node);

            return kept;
        });

        return { next: next, gone: old, fresh: fresh };
    }

    /**
     * The pictures of the blocks coming in, decoded before they land: a new node otherwise paints its images empty
     * for a frame or two, which reads as the page blinking. Capped, so a slow image never holds an edit back.
     * @param {Node[]} nodes
     */
    function decoded(nodes) {
        /** @type {Promise<unknown>[]} */
        var all = [];

        nodes.forEach(function (node) {
            if (!(node instanceof Element)) return;
            node.querySelectorAll('img[src]').forEach(function (img) {
                var probe = new Image();

                probe.src = /** @type {HTMLImageElement} */ (img).currentSrc || img.getAttribute('src') || '';
                all.push(probe.decode().catch(function () { /* a broken picture lands as it is */ }));
            });
        });

        return all;
    }

    /**
     * Puts the planned children in. A block that came back taller or shorter glides to its new height, so the
     * blocks under it slide instead of jumping.
     * @param {Element} el @param {{ next: Node[], gone: Map<string, Node[]> }} p
     */
    function put(el, p) {
        /** @type {Record<string, number>} */
        var was = {};

        p.gone.forEach(function (gone) {
            gone.forEach(function (node) {
                var id = node instanceof Element ? node.getAttribute('data-fs-id') : null;

                if (id && node instanceof HTMLElement && node.offsetParent !== null) was[id] = node.getBoundingClientRect().height;
                el.removeChild(node);
            });
        });
        var at = el.firstChild;
        p.next.forEach(function (node) {
            if (node === at) at = at.nextSibling;
            else el.insertBefore(node, at);
        });
        var duration = C.overlay.ms('--studio-ov-dur-settle');

        if (!duration) return;
        p.next.forEach(function (node) {
            var id = node instanceof HTMLElement ? node.getAttribute('data-fs-id') : null;

            if (!id || !(node instanceof HTMLElement) || was[id] === undefined) return;
            var to = node.getBoundingClientRect().height;

            if (Math.abs(to - was[id]) < 1) return;
            var box = node;

            box.style.overflow = 'clip';
            box.animate([{ height: was[id] + 'px' }, { height: to + 'px' }], { duration: duration, easing: C.overlay.ease('--studio-ov-ease-move') })
                .finished.then(function () {
                    box.style.overflow = '';
                    if (C.overlay) C.overlay.refresh();
                }, function () { box.style.overflow = ''; });
        });
    }

    /** The draft render of a page or zone body, its module styles loaded. @param {StudioDocKey} key @returns {Promise<string>} */
    function ask(key) {
        var part = split(key);
        var params = new URLSearchParams({ _surface: 'studio.content', _fragment: 'zone', studio: 'canvas' });

        params.set(part.kind === 'zone' ? 'zone' : 'page', part.value);

        // `X-Flute-Styles` asks for the sheets of modules whose views the answer renders: a new block's styles land with it.
        return fetch(wire + '?' + params.toString(), { credentials: 'same-origin', headers: { 'X-Flute-Studio': 'canvas', 'X-Flute-Styles': '1' } })
            .then(function (response) {
                if (!response.ok) return Promise.reject(response.status);
                var styles = global.FluteScopedStyles;

                return Promise.all([response.text(), styles ? styles.ensure(response.headers.get('X-Flute-Styles')) : null])
                    .then(function (done) { return done[0]; });
            });
    }

    /**
     * The page as it loaded has no record of what the server sent, and its scripts have changed some blocks by now
     * (a scroller's arrows, a countdown): the first repaint would replace those and the page would twitch once.
     * One render taken while nothing is being edited fills the record. An edit from this canvas in the meantime
     * drops the answer: that repaint writes the record itself. So does a render of another draft revision than the
     * page on screen: a change landed in between, and its repaint must find the old markup, not this record.
     */
    function prime() {
        var el = document.querySelector('[data-fs-page]');
        var before = seq;

        if (!el) return;
        ask('page:' + el.getAttribute('data-fs-page')).then(function (html) {
            var template = document.createElement('template');

            if (seq !== before || !el) return;
            template.innerHTML = html;
            if (revision(template.content) !== el.getAttribute('data-fs-revision')) return;
            Array.from(template.content.children).forEach(function (node) {
                var id = node.getAttribute('data-fs-id');
                var live = id && el ? el.querySelector(':scope > [data-fs-id="' + CSS.escape(id) + '"]') : null;

                if (live) served.set(live, node.outerHTML);
            });
            el.setAttribute('data-studio-primed', '');
        }).catch(function () {
            // No record: the first repaint replaces what the scripts changed, as it would without this.
        });
    }

    /** @param {StudioDocKey} key @returns {Promise<void>} */
    function repaint(key) {
        var el = host(key);
        var part = split(key);
        var mine = ++seq;

        if (held[key]) {
            skipped[key] = true;
            return Promise.resolve();
        }
        // A shell zone's markup is spread over theme regions: no single body to swap, so reload the canvas.
        if (part.kind === 'zone' && part.value.indexOf('shell.') === 0) {
            reload();
            return Promise.resolve();
        }
        if (!el || reloading) return Promise.resolve();
        latest[key] = mine;
        // Asked vs landed paint, readable by tools and e2e: equal and newer than before = the repaint is in.
        el.setAttribute('data-studio-asked', String(mine));

        return ask(key)
            .then(function (html) {
                // A newer repaint of the same document already started: its answer wins.
                if (latest[key] !== mine || !el) return;
                // ponytail: inline <script> in a fragment stays inert after a repaint (none is emitted today); re-create them here if a block needs one.
                var template = document.createElement('template');
                template.innerHTML = html;
                var from = revision(template.content);
                var body = el;
                var sheets = hoist(template.content);
                var p = plan(body, template.content);
                var wait = new Promise(function (done) { global.setTimeout(done, WAIT); });

                return Promise.race([Promise.all(sheets.concat(decoded(p.fresh))), wait]).then(function () {
                    return latest[key] === mine ? gate(body) : null;
                }).then(function () {
                    // A newer repaint started while this one waited: its answer is the page now.
                    if (latest[key] !== mine) return;
                    put(body, p);
                    landed(body, key, mine, from);
                });
            })
            .catch(function () {
                // The canvas is a draft render: a full reload is always correct, unless a newer repaint took over.
                if (latest[key] === mine) reload();
            });
    }

    /** Whether the document shows a match of `only`. @param {StudioDocKey} key @param {string} only */
    function shows(key, only) {
        var part = split(key);
        var attr = part.kind === 'zone' ? 'data-fs-zone' : 'data-fs-page';

        return Array.prototype.some.call(document.querySelectorAll('[' + attr + '="' + CSS.escape(part.value) + '"]'), function (/** @type {Element} */ zone) {
            try { return !!zone.querySelector(only); } catch (e) { return true; }
        });
    }

    /** @param {Element} el @param {StudioDocKey} key @param {number} mine @param {string | null} from */
    function landed(el, key, mine, from) {
        if (from !== null) el.setAttribute('data-fs-revision', from);
        el.setAttribute('data-studio-painted', String(mine));
        if (global.htmx) global.htmx.process(el);
        el.dispatchEvent(new CustomEvent('studio:zone-painted', { bubbles: true, detail: { doc: key } }));
        if (C.overlay) C.overlay.refresh();
    }

    /** @param {any} map */
    function declarations(map) {
        return Object.keys(map || {})
            .filter(function (name) {
                var value = map[name];
                return /^--[a-z0-9-]+$/.test(name) && (typeof value === 'string' || typeof value === 'number') && !/[;{}<]|\/\*/.test(String(value));
            })
            .map(function (name) {
                return name + ':' + String(map[name]);
            })
            .join(';');
    }

    /**
     * Live theme tokens: a flat map for both schemes, or `{light, dark}` per scheme (what
     * studio.theme answers) — the canvas knows its own data-theme, the shell does not.
     * @param {any} vars
     */
    function applyVars(vars) {
        var scoped = vars && (typeof vars.light === 'object' || typeof vars.dark === 'object');
        var css = scoped
            ? ['light', 'dark'].map(function (scheme) { return ':root[data-theme="' + scheme + '"]{' + declarations(vars[scheme]) + '}'; }).join('')
            : ':root,:root[data-theme]{' + declarations(vars) + '}';
        var style = document.head.querySelector('style[data-studio-vars]');

        if (!style) {
            style = document.createElement('style');
            style.setAttribute('data-studio-vars', '');
        }
        style.textContent = css;
        document.head.appendChild(style);
    }

    /** @param {StudioDocKey} key @param {boolean} on @param {boolean} [settled] an op on the way repaints it anyway */
    function hold(key, on, settled) {
        held[key] = on;
        if (on || !skipped[key]) return;
        delete skipped[key];
        if (!settled) repaint(key);
    }

    /** Every waiter registered with before(), never longer than GATE_MS: a broken one cannot freeze the canvas. @param {Element} zone */
    function gate(zone) {
        if (!gates.length) return Promise.resolve();
        var waits = gates.map(function (fn) {
            try { return Promise.resolve(fn(zone)).catch(function () {}); } catch (e) { return Promise.resolve(); }
        });

        return Promise.race([Promise.all(waits), new Promise(function (done) { global.setTimeout(done, GATE_MS); })]);
    }

    C.paint = {
        repaint: repaint,
        hold: hold,
        /** Runs before a document's new markup is swapped in; the swap waits for the promise (an effect covering the old markup first). */
        before: function (/** @type {(zone: Element) => Promise<unknown> | void} */ fn) { gates.push(fn); },
    };
    // Before the first frame of the new page, so a view transition lands where the old page was.
    global.addEventListener('pagereveal', function () { restoreScroll(false); }, { once: true });
    if (document.readyState === 'complete') restoreScroll();
    else global.addEventListener('load', function () { restoreScroll(); });
    if (document.readyState === 'complete') global.setTimeout(prime, 300);
    else global.addEventListener('load', function () { global.setTimeout(prime, 300); });
    C.bridge.on('repaint', function (data) {
        var docs = (Array.isArray(data.docs) ? data.docs : [data.doc]).filter(function (/** @type {unknown} */ doc) { return typeof doc === 'string'; });

        var only = typeof data.only === 'string' ? data.only : '';

        // A template or a component changed: a document without it looks the same, and a shell zone would cost a reload.
        if (only) docs = docs.filter(function (/** @type {StudioDocKey} */ key) { return shows(key, only); });
        if (!docs.length) return;
        // The page on its way may have been rendered before this change: it is asked for again.
        if (reloading) again();
        else docs.forEach(repaint);
    });
    // Emitted last in the head, so it wins over the skin; a site without CSS gets the element on its first write.
    C.bridge.on('site-css', function (data) {
        var style = document.querySelector('style[data-studio-custom-css]');

        if (!style) {
            style = document.createElement('style');
            style.setAttribute('data-studio-custom-css', '');
            document.head.appendChild(style);
        }
        style.textContent = String(data.css || '');
        if (C.overlay) C.overlay.refresh();
    });
    C.bridge.on('vars', function (data) {
        applyVars(data.vars || {});
    });
    // The editor's light/dark preview: the attribute only, never the visitor's stored choice; a theme with one scheme keeps it.
    C.bridge.on('scheme', function (data) {
        var root = document.documentElement;

        if ((data.scheme === 'light' || data.scheme === 'dark') && !root.hasAttribute('data-scheme-fixed')) root.setAttribute('data-theme', data.scheme);
        C.bridge.send('scheme', { scheme: root.getAttribute('data-theme') === 'light' ? 'light' : 'dark' });
    });
})(window);
