// @ts-check
/**
 * flute-ui chunk: the /wire transport (POST an action, replay its HX-Trigger / X-Toasts / navigation)
 * and the soft refresh that morphs the page to its next render.
 */
(function (global) {
    'use strict';

    if (global.FluteUI && global.FluteUI.__version) {
        return;
    }

    var ui = (global.__fluteUiParts = global.__fluteUiParts || /** @type {FluteUiParts} */ ({}));
    var doc = global.document;
    var csrfToken = ui.csrfToken;
    var absorbCsrfToken = ui.absorbCsrfToken;
    var maybeShowDebugException = ui.maybeShowDebugException;
    var wireUrl = ui.wireUrl;
    var ToastManager = ui.toasts;

    /**
     * POST a wire action with CSRF. The server replies with HX-Trigger headers;
     * since this is a bare fetch (not htmx) we parse and dispatch them ourselves
     * so the same `flute:*` handlers run.
     *
     * @param {string} surface
     * @param {string} action
     * @param {Record<string, any>=} data
     * @param {string=} csrf
     * @param {boolean=} retried
     * @returns {Promise<Response>}
     */
    function dispatch(surface, action, data, csrf, retried) {
        forgetPrefetched();
        // Prefer the form's own hidden token, minted for this form; the page meta token goes stale and caused 'token expired' 403s.
        var token = csrf || csrfToken();
        // A file among the values: multipart, the browser sets its own Content-Type with the boundary.
        var multipart = !!data && !!global.File && Object.keys(data).some(function (k) {
            return data[k] instanceof global.File;
        });
        var body = multipart ? new global.FormData() : new URLSearchParams();
        body.set('_surface', surface);
        body.set('_action', action);
        body.set('_csrf_token', token);
        if (data) {
            Object.keys(data).forEach(function (k) {
                body.set(k, data[k]);
            });
        }
        /** @type {Record<string, string>} */
        var headers = {
            'X-CSRF-Token': token,
            'X-Requested-With': 'XMLHttpRequest',
            'X-Wire-Accept': 'body',
            Accept: 'text/html, */*;q=0.9',
        };
        if (!multipart) headers['Content-Type'] = 'application/x-www-form-urlencoded';

        return global
            .fetch(
                wireUrl() +
                    '?_surface=' +
                    encodeURIComponent(surface) +
                    '&_action=' +
                    encodeURIComponent(action),
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: headers,
                    body: multipart ? body : body.toString(),
                }
            )
            .then(function (response) {
                // Adopt the rotated token first so a retry or the next action carries a live value.
                absorbCsrfToken(response);

                // One transparent retry on token expiry, as the htmx path does; the middleware has already handed us the new token.
                // A refusal that asks to confirm the login is not an expired token: replaying it
                // would ask again right after the visitor pressed Cancel.
                if (response.status === 403 && !retried && !response.headers.get('X-Elevation-Required')) {
                    var renewed = response.headers.get('X-CSRF-Token');
                    if (renewed) {
                        return dispatch(surface, action, data, renewed, true);
                    }
                }

                return maybeShowDebugException(response).then(function (debugResponse) {
                    // Events too big for a header (a long comment branch) come as the body.
                    var inBody = debugResponse.headers.get('X-Wire-Events') === 'body';
                    var events = inBody
                        ? debugResponse.clone().text()
                        : Promise.resolve(debugResponse.headers.get('HX-Trigger'));
                    return events.then(function (/** @type {string|null} */ trigger) {
                        applyTriggerHeader(trigger, surface);
                        // Response listeners still add their events to the header (flute:balance, user-change).
                        if (inBody) applyTriggerHeader(debugResponse.headers.get('HX-Trigger'), surface);
                        applyToastHeader(debugResponse.headers.get('X-Toasts'));
                        handleNavigation(debugResponse);
                        return debugResponse;
                    });
                });
            });
    }

    /**
     * The /wire CSRF guard reports failures via an X-Toasts header (NOT
     * HX-Trigger) on the emptied 403 response. The htmx transport reads it in
     * notifications.handleToasts; the native client must too, otherwise a final
     * (post-retry) token failure would be silent.
     * @param {string|null} header
     */
    function applyToastHeader(header) {
        if (!header) return;
        var list;
        try {
            list = JSON.parse(header);
        } catch (e) {
            return;
        }
        if (!Array.isArray(list)) return;
        list.forEach(function (toast) {
            ToastManager.show(toast);
        });
    }

    /**
     * Parse an HX-Trigger JSON header and re-emit each entry as a body event so
     * the registered handlers fire (matches how htmx itself dispatches them).
     * @param {string|null} header
     * @param {string|Element|null=} surface the surface that answered: names whose fragment a reload means
     */
    function applyTriggerHeader(header, surface) {
        if (!header) return;
        /** @type {Record<string, any>} server-sent event map */
        var parsed;
        try {
            parsed = JSON.parse(header);
        } catch (e) {
            return;
        }
        Object.keys(parsed).forEach(function (event) {
            var value = parsed[event];
            // A payload-less event (PHP `[]`) still fires once — an empty list
            // must not swallow it (flute:surface.refresh after a drawer action).
            var payloads = Array.isArray(value) ? (value.length ? value : [{}]) : [value];
            payloads.forEach(function (payload) {
                if (typeof surface === 'string' && surface && event === 'flute:component.reload' && payload && !payload.surface) {
                    payload.surface = surface;
                }
                doc.body.dispatchEvent(
                    new CustomEvent(event, { detail: payload, bubbles: true })
                );
            });
        });
    }

    /** @param {Response} response */
    function handleNavigation(response) {
        var redirect = response.headers.get('HX-Redirect');
        if (redirect) {
            global.location.assign(redirect);
            return;
        }
        var location = response.headers.get('HX-Location');
        if (location && global.htmx && typeof global.htmx.ajax === 'function') {
            // `push` makes htmx snapshot the page it leaves and move the address
            // bar, as it does for an HX-Location of its own requests.
            // A public page answers htmx with its <main> alone: drawn over the body it
            // would leave the page without its header, footer and dialogs.
            var main = global.document.getElementById('main');
            global.htmx.ajax(
                'GET',
                location,
                main ? { target: '#main', swap: 'outerHTML', push: 'true' } : { target: 'body', push: 'true' },
            );
        } else if (location) {
            global.location.assign(location);
        }
    }

    /**
     * A busy mark through the kit (no flicker: shown only past the delay, then for a minimum time).
     * @param {Element} el
     * @param {boolean} on
     */
    function busy(el, on) {
        var kit = /** @type {any} */ (global).FluteBusy;
        if (kit) kit[on ? 'on' : 'off'](el);
        else if (on) el.setAttribute('aria-busy', 'true');
        else el.removeAttribute('aria-busy');
    }

    /**
     * The control that sent an action stops being busy and learns how it ended
     * (`flute:wire-settled`, kit/optimistic.js rolls back on a refusal).
     * @param {Promise<Response>} sent
     * @param {Element | null} control
     */
    function wireSettled(sent, control) {
        if (!control) return;
        var el = control;
        var settled = function (/** @type {boolean} */ ok) {
            busy(el, false);
            el.dispatchEvent(new CustomEvent('flute:wire-settled', { detail: { ok: ok }, bubbles: true }));
        };
        sent.then(function (r) { settled(r.ok); }, function () { settled(false); });
    }

    /** A wire action may change what a page read ahead shows (prefetch.js). */
    function forgetPrefetched() {
        var prefetch = /** @type {any} */ (global).FlutePrefetch;
        if (prefetch && typeof prefetch.invalidate === 'function') prefetch.invalidate();
    }

    /**
     * Drop the service worker's page-prefetch cache. Auth transitions flip every
     * page's guest/authenticated render, but the SW cache is keyed only by URL —
     * a guest copy prefetched moments ago would otherwise be served to a freshly
     * logged-in (or out) user. Inert when there is no controlling SW.
     */
    function flushPrefetch() {
        forgetPrefetched();
        try {
            var sw = global.navigator && global.navigator.serviceWorker;
            if (sw && sw.controller) {
                sw.controller.postMessage({ type: 'flute-clear-prefetch' });
            }
        } catch (e) {
            /* no SW / blocked — the network fetch below still bypasses it */
        }
    }

    /** Assigning the address the page is already on, when it carries a #fragment, only scrolls: that case reloads. */
    /** @param {string} dest */
    function hardNavigate(dest) {
        if (new global.URL(dest, global.location.href).href === global.location.href) {
            global.location.reload();
        } else {
            global.location.assign(dest);
        }
    }

    /**
     * Soft refresh: morphs the full document for `dest` onto the live body, so the chrome flips guest/auth without a hard reload.
     * A plain fetch, not htmx.ajax: htmx requests omit the layout shell (HtmxRequest::omitsLayoutShell), which would wipe header and footer.
     *
     * @param {string} dest same-origin URL to render
     * @param {boolean} push whether to pushState the address bar to `dest`
     */
    function softRefresh(dest, push) {
        var Idio = global.Idiomorph;
        // The admin is a document with its own styles: morphed into a site page (sign-in on an admin address) it paints bare.
        var toAdmin = /^\/admin(\/|$)/.test(new global.URL(dest, global.location.href).pathname);
        if (toAdmin !== !!doc.querySelector('.flute-shell')) {
            hardNavigate(dest);
            return;
        }
        if (
            !Idio ||
            typeof Idio.morph !== 'function' ||
            typeof global.DOMParser !== 'function'
        ) {
            hardNavigate(dest); // no morph engine — hard-nav fallback
            return;
        }
        global
            .fetch(dest, {
                credentials: 'same-origin',
                cache: 'no-store',
                // The marker lets a page that is a whole document of its own (the site editor) refuse to be morphed in.
                headers: { Accept: 'text/html', 'X-Flute-Soft': '1' },
            })
            .then(function (r) {
                // A page that is not for this visitor any more (a sign-in page once signed in) redirects: the address follows.
                var moved = r.ok && r.redirected && r.url ? r.url : null;
                if (moved) dest = moved;
                return r.ok ? r.text().then(function (text) { return { text: text, moved: moved }; }) : null;
            })
            .then(function (page) {
                var html = page && page.text;
                if (!html) {
                    hardNavigate(dest);
                    return;
                }
                var next = new global.DOMParser().parseFromString(html, 'text/html');
                if (page && page.moved && !push) {
                    try {
                        global.history.replaceState({}, '', page.moved);
                    } catch (e) {}
                } else if (push) {
                    try {
                        global.history.pushState({}, '', dest);
                    } catch (e) {}
                }
                // The morph keeps the content of the focused element (so typing is not lost); a pressed
                // button is focused too and would keep its old label — it lets go for the morph.
                var pressed = /** @type {HTMLElement|null} */ (doc.activeElement);
                var typing = pressed && (/^(INPUT|TEXTAREA|SELECT)$/.test(pressed.nodeName) || pressed.isContentEditable);
                if (pressed && pressed !== doc.body && !typing && typeof pressed.blur === 'function') {
                    pressed.blur();
                } else {
                    pressed = null;
                }
                // A dialog still playing its exit motion would outlive the morph as an empty open copy.
                var overlays = global.OverlayKit;
                if (overlays) {
                    doc.querySelectorAll('dialog[open]').forEach(function (dialog) {
                        /** @type {FluteOverlayKit} */ (overlays).close(dialog, true);
                    });
                }
                /** @type {NonNullable<Window['Idiomorph']>} */ (Idio).morph(doc.body, next.body, {
                    morphStyle: 'outerHTML',
                    ignoreActiveValue: true,
                });
                if (pressed && pressed.isConnected && doc.activeElement === doc.body) {
                    pressed.focus({ preventScroll: true });
                }
                // Another page opens at its top, as a navigation would; a refresh in place keeps the scroll.
                if (push && !new global.URL(dest, global.location.href).hash) global.scrollTo(0, 0);
                if (next.title) doc.title = next.title;
                // Sync <head> <meta name> tags so auth-sensitive markers
                // (meta[name=auth], state-token, csrf-token, auth-token, ...) match
                // the freshly rendered body. We touch ONLY meta content — never
                // scripts/styles/links — so no asset re-execution. Without this the
                // head would keep the pre-auth values (e.g. the SW prefetch cache
                // keys off state-token).
                if (next.head) {
                    /** @type {Record<string, Element>} */
                    var curMetas = {};
                    doc.head.querySelectorAll('meta[name]').forEach(function (m) {
                        curMetas[m.getAttribute('name') || ''] = m;
                    });
                    next.head.querySelectorAll('meta[name]').forEach(function (m) {
                        var name = m.getAttribute('name') || '';
                        if (curMetas[name]) {
                            curMetas[name].setAttribute('content', m.getAttribute('content') || '');
                        } else {
                            doc.head.appendChild(m.cloneNode(true));
                        }
                    });
                }
                // Re-run htmx + FluteStore over the morphed tree (mirrors the dev
                // hot-reload morph path): htmx re-binds its attributes, the store
                // re-binds its reactive nodes.
                if (global.htmx && typeof global.htmx.process === 'function') {
                    global.htmx.process(doc.body);
                }
                if (
                    global.FluteStore &&
                    typeof global.FluteStore.start === 'function'
                ) {
                    global.FluteStore.start(doc.body);
                }
                // Re-initialize module JS. A real navigation fires the htmx swap
                // lifecycle, and ~two dozen theme/module scripts (chat, sidebar,
                // tabbar, simplebar, otp, profile, …) re-bind on htmx:afterSwap /
                // htmx:afterSettle. Our morph isn't a real htmx swap, so emit the
                // same events (scoped to <body>) so those modules rebind to the
                // fresh DOM. htmx.process() above already fired htmx:load for
                // htmx-attributed nodes. The synthetic xhr (status 200 + a
                // null-returning getResponseHeader) keeps header-reading handlers
                // — e.g. the X-Toasts reader — from throwing.
                var swapDetail = {
                    elt: doc.body,
                    target: doc.body,
                    requestConfig: { elt: doc.body },
                    xhr: {
                        status: 200,
                        getResponseHeader: function () {
                            return null;
                        },
                    },
                };
                ['htmx:afterSwap', 'htmx:afterSettle'].forEach(function (name) {
                    doc.body.dispatchEvent(
                        new CustomEvent(name, { detail: swapDetail, bubbles: true })
                    );
                });
                doc.body.dispatchEvent(
                    new CustomEvent('flute:soft-refreshed', { bubbles: true })
                );
            })
            .catch(function () {
                global.location.assign(dest);
            });
    }

    ui.dispatch = dispatch;
    ui.applyToastHeader = applyToastHeader;
    ui.applyTriggerHeader = applyTriggerHeader;
    ui.busy = busy;
    ui.wireSettled = wireSettled;
    ui.flushPrefetch = flushPrefetch;
    ui.softRefresh = softRefresh;
})(window);
