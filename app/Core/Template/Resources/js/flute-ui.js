// @ts-check
/**
 * flute-ui.js: native, dependency-free wire client for the public side (counterpart of admin-ui.js).
 * Turns the server's HX-Trigger `flute:*` events (toast, surface.open/close, component.reload/replace,
 * form.clean/errors) into UI; names must match Flute\Admin\UI\Events\EventSerializer.
 * Trust boundary: fragment HTML comes only from this site's own /wire endpoint, so swaps are same-origin server-rendered HTML.
 *
 * Plain ES IIFE, no bundler; inert unless config('wire.public_native') is on.
 * Entry point: its chunks (flute-ui-base, -managers, -forms, -wire, -htmx) load first, in `ui::partials.flute-ui-scripts` order.
 */
(function (global) {
    'use strict';

    if (global.FluteUI && global.FluteUI.__version) {
        return;
    }

    var ui = global.__fluteUiParts;
    if (!ui) {
        console.error('[FluteUI] chunks missing: load ui::partials.flute-ui-scripts, not flute-ui.js alone');
        return;
    }
    var doc = global.document;
    var csrfToken = ui.csrfToken;
    var url = ui.url;
    var cssEscape = ui.cssEscape;
    var showDebugException = ui.showDebugException;
    var ToastManager = ui.toasts;
    var SurfaceManager = ui.surfaces;
    var ComponentReloader = ui.components;
    var DirtyGuard = ui.dirty;
    var applyFormErrors = ui.applyFormErrors;
    var clearFieldError = ui.clearFieldError;
    var clearFormErrors = ui.clearFormErrors;
    var dispatch = ui.dispatch;
    var busy = ui.busy;
    var wireSettled = ui.wireSettled;
    var flushPrefetch = ui.flushPrefetch;
    var softRefresh = ui.softRefresh;
    var bindDebugExceptionGuard = ui.bindDebugExceptionGuard;
    var bindHtmx = ui.bindHtmx;
    var rememberForm = ui.rememberForm;
    var applyTriggerHeader = ui.applyTriggerHeader;
    var applyToastHeader = ui.applyToastHeader;

    /**
     * @param {string} event
     * @param {(detail: any, event: Event) => void} handler
     */
    function on(event, handler) {
        doc.body.addEventListener(event, function (e) {
            handler((e && /** @type {CustomEvent} */ (e).detail) || {}, e);
        });
    }

    var booted = false;
    function boot() {
        if (booted) return;
        booted = true;

        bindDebugExceptionGuard();

        on('flute:toast', function (d) {
            ToastManager.show(d);
        });
        on('flute:surface.open', function (d) {
            SurfaceManager.open(d);
        });
        on('flute:surface.close', function (d) {
            SurfaceManager.close(d);
        });
        on('flute:component.reload', function (d, e) {
            ComponentReloader.reload(d, e);
        });
        on('flute:component.replace', function (d) {
            ComponentReloader.replace(d);
        });
        on('flute:form.clean', function (d) {
            DirtyGuard.clean(d);
        });
        on('flute:form.errors', applyFormErrors);
        // Server-driven confirmation (delete account, etc.): re-POST the same
        // surface/action with confirmed_action after the user accepts. Public
        // wire used to only emit the event — without a handler deletes stalled.
        on('flute:confirm', function (d) {
            if (!d) return;
            var message = d.message || '';
            if (message && !global.confirm(message)) return;
            var surface = d.surface;
            var action = d.action;
            var actionKey = d.actionKey;
            if (!surface || !action || !actionKey) return;
            var form = /** @type {HTMLFormElement | null} */ (doc.querySelector(
                'form[data-wire-surface="' +
                    cssEscape(surface) +
                    '"][data-wire-action="' +
                    cssEscape(action) +
                    '"]'
            ));
            /** @type {Record<string, FormDataEntryValue>} */
            var data = {};
            var formCsrf = '';
            if (form && typeof global.FormData === 'function') {
                new global.FormData(form).forEach(function (val, key) {
                    if (key === '_csrf_token') {
                        if (typeof val === 'string') formCsrf = val;
                        return;
                    }
                    if (key === '_surface' || key === '_action') return;
                    if (
                        global.File &&
                        val instanceof global.File &&
                        !(typeof val === 'string')
                    ) {
                        return;
                    }
                    data[key] = val;
                });
            }
            data.confirmed_action = actionKey;
            dispatch(surface, action, data, formCsrf);
        });
        // Generic navigation event: any surface can request a (optionally delayed)
        // full-page redirect without bespoke per-flow JS. Replaces the old
        // auth-specific `flute:auth.redirect` glue. The delay preserves the UX of
        // letting a success toast show before navigating.
        on('flute:redirect', function (d) {
            var target = d && d.url;
            var soft = !!(d && d.soft);
            // A bare {soft:true} (no url) means "refresh the current page in place"
            // — used by login/register so the user stays where they were.
            if (!target && !soft) return;
            flushPrefetch();
            var go = function () {
                if (soft) {
                    // Stay-in-place when no url; otherwise morph to the target and
                    // sync the address bar. Either way the full chrome re-renders.
                    var dest = target || global.location.href;
                    softRefresh(dest, !!(target && target !== global.location.href));
                    return;
                }
                global.location.assign(target);
            };
            var delay = d && typeof d.delay === 'number' ? d.delay : 0;
            if (delay > 0) {
                global.setTimeout(go, delay);
            } else {
                go();
            }
        });

        // Logout without a full reload. The logout control is a native
        // <form action="/logout" method="POST" hx-boost="false"> that would do a
        // browser POST -> 302 -> full reload. Intercept it, POST in the
        // background, then soft-refresh the page to the guest render — same
        // no-reload UX as login. Scoped to forms whose action targets /logout.
        doc.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            var sent = /** @type {Element | null} */ (e.target);
            if (!sent || sent.nodeName !== 'FORM') return;
            var form = /** @type {HTMLFormElement} */ (sent);
            var action = form.getAttribute('action') || '';
            if (!/\/logout(?:[/?#]|$)/.test(action)) return;
            if (typeof global.FormData !== 'function') return; // let native POST run
            e.preventDefault();
            flushPrefetch();
            var token = csrfToken();
            global
                .fetch(action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: token
                        ? { 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' }
                        : { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new global.FormData(form),
                })
                .then(function (/** @type {Response} */ r) {
                    if (!r.ok) {
                        // Still signed in (expired token, forbidden): let the native POST show the server's answer.
                        form.submit();
                        return;
                    }
                    softRefresh(url('/'), true);
                }, function () {
                    form.submit();
                });
        });

        bindHtmx();

        // Real-form contract (v2): any <form data-wire-surface data-wire-action>
        // is a REAL form — it submits on Enter or via its <button type="submit">.
        // We intercept the submit event here, preventing the browser's full-page
        // POST, and route the serialized fields through dispatch() so the wire
        // event cycle (toasts, reloads, field errors, redirects) runs. With JS
        // disabled this listener never runs and the form performs its native POST
        // to action="/wire?_surface=..&_action=.." (progressive enhancement).
        // Live error clearing: the instant the user edits a field inside a wire
        // form or an admin form, drop that field's error message + red state so it does not linger
        // while they type the fix. Delegated so it covers injected modals. The error is keyed by the
        // field's `data-field`, not the control's name: `roles[]`, `title[ru]` and kit controls post other names.
        /** @type {WeakMap<EventTarget, string>} */
        var editedValue = new WeakMap();
        /** @param {Event} e */
        function clearEdited(e) {
            var t = /** @type {HTMLInputElement | null} */ (e.target);
            if (!t || !t.name || !t.closest) return;
            // Leaving a typed field fires `change` for text the `input` events already cleared for; clearing again
            // would wipe an error a live check painted in between.
            var typed = t instanceof HTMLTextAreaElement || (t instanceof HTMLInputElement && !/^(checkbox|radio|file|hidden)$/.test(t.type));
            if (typed && e.type === 'change' && editedValue.get(t) === t.value) return;
            if (typed) editedValue.set(t, t.value);
            if (!t.closest('[data-wire-surface], [data-flute-form]') && t.getAttribute('aria-invalid') !== 'true') return;
            var field = t.closest('[data-field]');
            clearFieldError((field && field.getAttribute('data-field')) || t.name, t.closest('form') || doc);
        }
        doc.addEventListener('input', clearEdited);
        doc.addEventListener('change', clearEdited);

        doc.addEventListener('submit', function (e) {
            // Respect a cancelled default (e.g. onsubmit="return confirm(...)"
            // returning false): if anything already prevented the submit, do NOT
            // dispatch — this is what makes confirmation guards actually block the
            // wire action instead of being cosmetic.
            if (e.defaultPrevented) return;
            var sent = /** @type {Element | null} */ (e.target);
            if (
                !sent ||
                sent.nodeName !== 'FORM' ||
                !sent.getAttribute('data-wire-surface') ||
                !sent.getAttribute('data-wire-action')
            ) {
                return;
            }
            var form = /** @type {HTMLFormElement} */ (sent);
            if (typeof global.FormData !== 'function') {
                return; // no FormData: let the native POST proceed
            }
            e.preventDefault();
            // First-class confirmation: data-wire-confirm="message" gates the
            // action (works for Enter and the submit button alike).
            var confirmMsg = form.getAttribute('data-wire-confirm');
            if (confirmMsg && !confirmed(confirmMsg, form, function () {
                if (form.requestSubmit) form.requestSubmit(e.submitter || undefined);
            })) return;
            // Clear the previous attempt's validation state up front. A successful
            // save returns success ops but no flute:form.errors event, so stale
            // messages would otherwise survive the save; a failing re-submit gets a
            // clean slate and applyFormErrors repaints only the current errors.
            clearFormErrors(form);
            rememberForm(form);
            var surface = form.getAttribute('data-wire-surface') || '';
            var action = form.getAttribute('data-wire-action') || '';
            /** @type {Record<string, FormDataEntryValue>} */
            var data = {};
            var formCsrf = '';
            new global.FormData(form).forEach(function (val, key) {
                // routing is re-added by dispatch(); CSRF is captured separately and
                // forwarded so dispatch sends THIS form's fresh server-rendered token
                // (not the possibly-stale page <meta> token). Skip the hidden copies.
                if (key === '_csrf_token') {
                    if (typeof val === 'string') formCsrf = val;
                    return;
                }
                if (key === '_surface' || key === '_action') {
                    return;
                }
                // A chosen file goes as is (the request turns multipart); an empty
                // file input posts nothing, as the browser itself would.
                if (global.File && val instanceof global.File) {
                    if (val.name !== '' || val.size > 0) data[key] = val;
                    return;
                }
                data[key] = val;
            });
            // data-wire-param-foo="bar" on the form: an argument a script added after the render.
            Array.prototype.forEach.call(/** @type {Element} */ (form).attributes, function (/** @type {Attr} */ a) {
                if (a.name.indexOf('data-wire-param-') === 0) {
                    /** @type {Record<string, any>} */ (data)[a.name.slice('data-wire-param-'.length)] = a.value;
                }
            });
            // Loading affordance: mark the submit button busy for the duration of
            // the request. The theme styles [aria-busy="true"] with a spinner and
            // blocks pointer events (partials/_busy.scss), so without this a wire
            // form submit (login, register, profile saves) showed no feedback on
            // click. e.submitter is the actual button pressed; fall back to the
            // form's first submit control for Enter-key submits.
            var submitter =
                e.submitter ||
                form.querySelector(
                    'button[type="submit"], button:not([type]), input[type="submit"]'
                );
            if (submitter) busy(submitter, true);
            wireSettled(dispatch(surface, action, data, formCsrf), submitter);
        });

        // Click on [data-wire-action] (not form submit): POST surface/action +
        // form fields + data-wire-param-*.
        doc.addEventListener('click', function (e) {
            // Respect a cancelled default (e.g. onclick="return confirm(...)"
            // returning false) so confirmation guards block the action.
            if (e.defaultPrevented) return;
            var origin = /** @type {Element | null} */ (e.target);
            var el = /** @type {HTMLButtonElement | null} */ (origin && origin.closest && origin.closest('[data-wire-action]'));
            if (!el) return;
            // Forms and their submit buttons are owned by the submit listener above.
            if (el.nodeName === 'FORM' || el.type === 'submit') return;
            var surfaceEl = el.getAttribute('data-wire-surface')
                ? el
                : el.closest('[data-wire-surface]');
            var surface = surfaceEl && surfaceEl.getAttribute('data-wire-surface');
            if (!surface) return;
            e.preventDefault();
            var button = el;
            var confirmMsg = el.getAttribute('data-wire-confirm');
            if (confirmMsg && !confirmed(confirmMsg, el, function () { button.click(); })) return;
            var action = el.getAttribute('data-wire-action') || '';
            /** @type {Record<string, FormDataEntryValue>} */
            var data = {};
            var question = el.getAttribute('data-wire-prompt');
            if (question) {
                var answer = global.prompt(question);
                if (!answer) return;
                data.code = answer;
            }
            var formCsrf = '';
            var form = el.closest('form');
            if (form && typeof global.FormData === 'function') {
                new global.FormData(form).forEach(function (val, key) {
                    if (key === '_csrf_token') {
                        if (typeof val === 'string') formCsrf = val;
                        return;
                    }
                    if (key === '_surface' || key === '_action') {
                        return;
                    }
                    if (global.File && val instanceof global.File) return;
                    data[key] = val;
                });
            }
            // data-wire-param-foo="bar" -> data.foo = "bar" (explicit per-button args)
            if (el.attributes) {
                Array.prototype.forEach.call(el.attributes, function (/** @type {Attr} */ a) {
                    if (a.name.indexOf('data-wire-param-') === 0) {
                        data[a.name.slice('data-wire-param-'.length)] = a.value;
                    }
                });
            }
            // Same clean-slate as the submit path when this action owns a form.
            if (form) clearFormErrors(form);
            busy(el, true);
            wireSettled(dispatch(surface, action, data, formCsrf), el);
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    // Fallback name the theme/admin htmx handlers look for when FluteUI is absent.
    global.__fluteShowDebugException = showDebugException;

    // The kit's 50 reduce-motion rules key off [data-reduce-motion="true"] on <html>;
    // nothing set it, so every one of them was inert. One owner, both sides of the app.
    (function syncReduceMotion() {
        var mq = global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)');
        if (!mq) {
            return;
        }
        var apply = function () {
            doc.documentElement.setAttribute('data-reduce-motion', mq.matches ? 'true' : 'false');
        };
        apply();
        if (mq.addEventListener) {
            mq.addEventListener('change', apply);
        } else if (mq.addListener) {
            mq.addListener(apply);
        }
    })();

    /**
     * A host that has a dialog of its own answers through FluteUI.confirm(message, element, proceed);
     * the gesture is then replayed once. Without one the browser asks.
     * @param {string} message
     * @param {Element & {__wireConfirmed?: boolean}} el
     * @param {() => void} replay
     * @returns {boolean}
     */
    function confirmed(message, el, replay) {
        if (el.__wireConfirmed) {
            el.__wireConfirmed = false;
            return true;
        }
        var ask = global.FluteUI && global.FluteUI.confirm;
        if (typeof ask !== 'function') return global.confirm(message);
        ask(message, el, function () {
            el.__wireConfirmed = true;
            replay();
        });
        return false;
    }

    global.FluteUI = {
        __version: 1,
        showDebugException: showDebugException,
        dispatch: dispatch,
        toasts: ToastManager,
        surfaces: SurfaceManager,
        components: ComponentReloader,
        dirty: DirtyGuard,
        applyFormErrors: applyFormErrors,
        applyTriggerHeader: applyTriggerHeader,
        applyToastHeader: applyToastHeader,
    };

    doc.dispatchEvent(new CustomEvent('flute:ui-ready', { detail: global.FluteUI }));
})(window);
