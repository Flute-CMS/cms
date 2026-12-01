// @ts-check
/**
 * flute-ui chunk: what the server's surface / component / form-clean events do to the page.
 */
(function (global) {
    'use strict';

    if (global.FluteUI && global.FluteUI.__version) {
        return;
    }

    var ui = (global.__fluteUiParts = global.__fluteUiParts || /** @type {FluteUiParts} */ ({}));
    var doc = global.document;
    var cssEscape = ui.cssEscape;
    var wireUrl = ui.wireUrl;
    var swapTrustedHtml = ui.swapTrustedHtml;

    var SurfaceManager = {
        /** @param {{id?: string, url?: string}} payload */
        open: function (payload) {
            var id = payload && payload.id;
            // The overlay kit owns the openModal/closeModal globals; drive the real
            // modal so a surface.open/close from a wire response actually opens/closes
            // the dialog (the auth modal closing after a successful login depends on
            // this). The event is still emitted for any other theme listeners.
            if (id && typeof global.openModal === 'function') {
                global.openModal(id);
            }
            doc.body.dispatchEvent(
                new CustomEvent('flute:ui.surface.open', { detail: payload || {} })
            );
        },
        /** @param {{id?: string}} payload */
        close: function (payload) {
            var id = payload && payload.id;
            if (id && typeof global.closeModal === 'function') {
                global.closeModal(id);
            }
            doc.body.dispatchEvent(
                new CustomEvent('flute:ui.surface.close', { detail: payload || {} })
            );
        },
    };

    /** @type {Record<string, number>} */
    var reloadSeq = {};

    var ComponentReloader = {
        /**
         * Re-fetch a component by id from its own /wire fragment endpoint. The
         * element carries the wire address as data attributes.
         *
         * `payload.params` carries state the action resolved (a page number, a
         * filter): the fragment GET is a fresh request and would otherwise
         * re-render the component's defaults.
         *
         * A fragment id is unique within its surface only: two surfaces on one
         * page may both own a `list`. The surface that answered (`payload.surface`,
         * or the one around the element htmx fired the event on) is searched
         * first; an id nobody else on the page uses is still found without it.
         * @param {{id?: string, surface?: string, params?: Record<string, unknown>}} payload
         * @param {Event=} event
         */
        reload: function (payload, event) {
            var id = payload && payload.id;
            if (!id) return;
            var origin = /** @type {any} */ (event && event.target);
            var owner = origin && origin.closest ? origin.closest('[data-wire-surface]') : null;
            var scope = (payload && payload.surface) || (owner && owner.getAttribute('data-wire-surface')) || '';
            var byId = '[data-wire-fragment="' + cssEscape(id) + '"]';
            var selector = scope ? byId + '[data-wire-surface="' + cssEscape(scope) + '"]' : byId;
            var node = doc.querySelector(selector);
            if (!node && scope) {
                selector = byId;
                node = doc.querySelector(selector);
            }
            if (!node) return;

            var surface = node.getAttribute('data-wire-surface') || '';
            var endpoint =
                wireUrl() +
                '?_surface=' +
                encodeURIComponent(surface) +
                '&_fragment=' +
                encodeURIComponent(id);
            var key = surface + '\u0000' + id;
            var mine = (reloadSeq[key] = (reloadSeq[key] || 0) + 1);

            var params = payload && payload.params;
            if (params && typeof params === 'object') {
                var values = params;
                Object.keys(values).forEach(function (key) {
                    endpoint +=
                        '&' + encodeURIComponent(key) + '=' + encodeURIComponent(String(values[key]));
                });
            }

            global
                .fetch(endpoint, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { Accept: 'text/html' },
                })
                .then(function (r) {
                    return r.ok ? r.text() : null;
                })
                .then(function (html) {
                    // A later reload of the same fragment owns the swap; an older answer arriving last is stale.
                    if (html == null || reloadSeq[key] !== mine || !node) return;
                    // Surfaces are inconsistent about what renderFragment returns:
                    // table fragments emit their FULL [data-wire-fragment] wrapper,
                    // while others (e.g. 2FA) emit only the inner content. Detect
                    // which: if the returned markup's first element repeats THIS
                    // fragment id, outer-swap (replace the node) so we don't nest a
                    // second wrapper; otherwise inner-swap. Parsing via <template>
                    // is inert (no script execution, no resource fetch).
                    var tpl = doc.createElement('template');
                    tpl.innerHTML = String(html).trim();
                    var first = tpl.content && tpl.content.firstElementChild;
                    var selfWrapped =
                        !!first &&
                        typeof first.getAttribute === 'function' &&
                        first.getAttribute('data-wire-fragment') === id;
                    if (selfWrapped) {
                        swapTrustedHtml(node, html, 'outer');
                        // outerHTML detaches the old reference — re-query the live
                        // replacement so the reloaded event fires on the new node.
                        node = doc.querySelector(selector) || node;
                    } else {
                        swapTrustedHtml(node, html, 'inner');
                    }
                    node.dispatchEvent(
                        new CustomEvent('flute:ui.reloaded', { bubbles: true })
                    );
                })
                .catch(function () {
                    /* network errors are surfaced by the caller's UX, not here */
                });
        },
        /** @param {{target?: string, html?: string, morph?: boolean}} payload */
        replace: function (payload) {
            var target = payload && payload.target;
            if (!target) return;
            var node = doc.querySelector(target);
            if (!node) return;
            swapTrustedHtml(node, (payload && payload.html) || '', payload.morph && global.Idiomorph ? 'morph' : 'outer');
        },
    };

    var DirtyGuard = {
        /** @param {{id?: string}} payload */
        clean: function (payload) {
            var id = payload && payload.id;
            if (!id) return;
            var form = doc.querySelector('[data-wire-form="' + cssEscape(id) + '"]');
            if (form) form.removeAttribute('data-dirty');
        },
    };

    ui.surfaces = SurfaceManager;
    ui.components = ComponentReloader;
    ui.dirty = DirtyGuard;
})(window);
