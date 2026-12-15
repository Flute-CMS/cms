// @ts-check
/**
 * Admin tables runtime: row actions, shell navigation and the htmx swap guards.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    // The address of the page on screen; a refused Back puts it back.
    var shownUrl = global.location.href;

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /**
     * SPA-style navigation: swaps #screen-container over htmx; falls back to a full load when htmx or the container is missing.
     */
    /** @param {string} url @param {boolean} [push] */
    function shellNavigate(url, push) {
        var inShell = false;
        try {
            var parsed = new global.URL(url, global.location.href);
            if (!/^https?:$/.test(parsed.protocol)) {
                return;
            }
            // A page outside the admin has its own document: swapping it into the shell would strip its styles and scripts.
            inShell = parsed.origin === global.location.origin && parsed.pathname.indexOf('/admin') === 0;
        } catch (err) {
            return;
        }
        var container = doc.getElementById('screen-container');
        if (inShell && global.htmx && container) {
            ns.closeAdminSurface();
            if (!global.history.state || !global.history.state.fluteShellNav) {
                global.history.replaceState({ fluteShellNav: true }, '', global.location.href);
            }
            var request = global.htmx.ajax('GET', url, {
                target: '#screen-container',
                swap: 'outerHTML show:window:top',
            });
            // The page scrolls inside the shell pane, which show:window:top does not reach: a save that opens the saved record lands at its top.
            if (push !== false && request && typeof request.then === 'function') {
                request.then(function () {
                    var pane = doc.querySelector('.flute-shell__main');
                    if (pane) {
                        pane.scrollTop = 0;
                    }
                });
            }
            if (push !== false) {
                var pushed = function () {
                    global.history.pushState({ fluteShellNav: true }, '', url);
                    shownUrl = global.location.href;
                    // pushState never fires hashchange: replay it so #tab~field
                    // deep links (settings sections, fields) open after the swap.
                    if (url.indexOf('#') !== -1) {
                        global.dispatchEvent(new HashChangeEvent('hashchange'));
                    }
                };
                if (request && typeof request.then === 'function') {
                    request.then(pushed);
                } else {
                    pushed();
                }
            }
            return;
        }
        global.location.assign(url);
    }

    /**
     * Applies a wire response; non-2xx responses surface as an error toast instead of failing silently.
     */
    /** @param {Response} response */
    function applyResponse(response) {
        var u = ns.ui();
        if (u && typeof u.applyTriggerHeader === 'function') {
            u.applyTriggerHeader(response.headers.get('HX-Trigger'));
        }
        // Server-side toasts (CSRF guard / middleware) ride an X-Toasts header.
        if (u && typeof u.applyToastHeader === 'function') {
            u.applyToastHeader(response.headers.get('X-Toasts'));
        }

        if (!response.ok) {
            if (!ns.headerHasToast(response)) {
                var msg = response.status !== 403
                    ? ns.l10n('action_failed', 'Could not complete the action. Please try again.')
                    : response.headers.get('X-Elevation-Required')
                        ? ns.l10n('action_unconfirmed', 'Cancelled: this action needs confirmation.')
                        : ns.l10n('action_forbidden', "You don't have permission for this action.");
                ns.toastError(msg);
            }
            return response;
        }

        var redirect = response.headers.get('HX-Redirect');
        if (redirect) {
            global.location.assign(redirect);
            return response;
        }
        var loc = response.headers.get('HX-Location');
        if (loc) {
            shellNavigate(loc);
        }
        return response;
    }

    /** POST a named admin action on the current page URL (Router::page ?_action). */
    /** @param {string} name @param {Record<string, string|string[]>} [params] */
    function postAction(name, params) {
        var token = ns.csrf();
        var body = new global.URLSearchParams();
        body.set('_action', name);
        body.set('_csrf_token', token);
        Object.keys(params || {}).forEach(function (k) {
            var v = /** @type {Record<string, string|string[]>} */ (params)[k];
            if (Array.isArray(v)) {
                v.forEach(function (item) {
                    body.append(k, item);
                });
            } else {
                body.set(k, v);
            }
        });

        // Top loading bar for the whole round-trip so a slow action never looks
        // like a dead click; balanced in .finally so it always clears.
        ns.boostBar(1);
        return global
            .fetch(global.location.pathname + '?_action=' + encodeURIComponent(name), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    Accept: 'text/html, */*;q=0.9',
                },
                body: body.toString(),
            })
            .then(applyResponse)
            .catch(function () {
                // Network or transport failure: surface it instead of failing silently.
                ns.toastError(ns.l10n('action_failed', 'Could not complete the action. Please try again.'));
            })
            .finally(function () {
                ns.boostBar(-1);
            });
    }

    function initRowDispatch() {
        // Row action: mutation (data-flute-action) or surface-open (data-flute-surface).
        doc.addEventListener('click', function (e) {
            if (e.defaultPrevented) {
                return;
            }
            var t = /** @type {Element} */ (e.target);

            var expander = t.closest && t.closest('[data-flute-expand]');
            if (expander) {
                var expandInteractive = t.closest('a, button, input, label, select, textarea, details, [data-flute-action], [data-flute-bulk-action]');
                if (!expandInteractive || !expander.contains(expandInteractive) || expandInteractive.hasAttribute('data-flute-expand-toggle')) {
                    e.preventDefault();
                    ns.toggleRowExpansion(expander);
                    return;
                }
            }

            const opener = t.closest && t.closest('[data-flute-surface-open]');
            if (opener) {
                var interactive = t.closest('a, button, input, label, select, textarea, details, [data-flute-action], [data-flute-bulk-action], [data-flute-copy]');
                if (!interactive || interactive === opener || !opener.contains(interactive)) {
                    e.preventDefault();
                    /** @type {FluteAdminSurfacePayload} */
                    var payload = { id: opener.getAttribute('data-flute-surface-open') };
                    var rowId = opener.getAttribute('data-row-id');
                    if (rowId != null) {
                        payload.record = rowId;
                    }
                    // Extra surface query params (e.g. wizard step) ride along as
                    // JSON in data-surface-params.
                    var rawParams = opener.getAttribute('data-surface-params');
                    if (rawParams) {
                        try {
                            var extra = JSON.parse(rawParams);
                            Object.keys(extra || {}).forEach(function (k) {
                                payload[k] = extra[k];
                            });
                        } catch (err) {
                            /* malformed params attr — open without them */
                        }
                    }
                    // Mark the opener busy for the whole open round-trip so the
                    // click has immediate feedback (drawer skeleton + spinner).
                    opener.setAttribute('aria-busy', 'true');
                    var openResult = ns.openAdminSurface(payload);
                    if (openResult && typeof openResult.finally === 'function') {
                        openResult.finally(function () {
                            opener.removeAttribute('aria-busy');
                        });
                    } else {
                        opener.removeAttribute('aria-busy');
                    }
                    return;
                }
            }

            var navEl = t.closest && t.closest('[data-flute-href]');
            if (navEl) {
                var navInteractive = t.closest(
                    'a, button, input, label, select, textarea, details, [data-flute-action], [data-flute-bulk-action], [data-flute-surface-open], [data-flute-copy]'
                );
                if (!navInteractive || navInteractive === navEl || !navEl.contains(navInteractive)) {
                    e.preventDefault();
                    shellNavigate(/** @type {string} */ (navEl.getAttribute('data-flute-href')));
                    return;
                }
            }

            // Boost every plain same-origin /admin link inside the shell content
            // or the overlay through the #screen-container swap — no full reloads.
            var plainLink = /** @type {HTMLAnchorElement|null} */ (t.closest && t.closest('a[href]'));
            if (
                plainLink
                && e.button === 0
                && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey
                && plainLink.target !== '_blank'
                && !plainLink.hasAttribute('download')
                && !plainLink.hasAttribute('hx-get')
                && !plainLink.hasAttribute('hx-boost')
                && !plainLink.hasAttribute('data-flute-boost')
                && !plainLink.classList.contains('flute-pagination__link')
                && !plainLink.classList.contains('flute-table__sort')
                && !ns.listTabsTarget(plainLink)
                && plainLink.closest('#screen-container, #flute-admin-overlay')
            ) {
                var linkHref = plainLink.getAttribute('href') || '';
                if (linkHref !== '' && linkHref.charAt(0) !== '#') {
                    var parsed;
                    try {
                        parsed = new global.URL(plainLink.href, global.location.href);
                    } catch (err) {
                        parsed = null;
                    }
                    if (
                        parsed
                        && parsed.origin === global.location.origin
                        && parsed.pathname.indexOf('/admin') === 0
                    ) {
                        e.preventDefault();
                        // The link stays busy until its page arrives, so a slow page does not look like a missed click.
                        var busyLink = plainLink;
                        busyLink.setAttribute('aria-busy', 'true');
                        doc.addEventListener('htmx:afterRequest', function () {
                            busyLink.removeAttribute('aria-busy');
                        }, { once: true });
                        shellNavigate(parsed.pathname + parsed.search + parsed.hash);
                        return;
                    }
                }
            }

            const actionEl = t.closest && t.closest('[data-flute-action]');
            if (actionEl) {
                e.preventDefault();
                // An action without data-confirm posts at once: a double click must not post it twice.
                if (actionEl.getAttribute('aria-busy') === 'true') {
                    return;
                }
                ns.fluteConfirm(
                    actionEl.getAttribute('data-confirm'),
                    actionEl.getAttribute('data-confirm-ok') || (actionEl.textContent || '').trim(),
                    actionEl.getAttribute('data-confirm-tone'),
                    actionEl.getAttribute('data-confirm-title'),
                ).then(function (accepted) {
                    if (!accepted) {
                        return;
                    }
                    var rowId = actionEl.getAttribute('data-row-id');
                    /** @type {Record<string, string|string[]>} */
                    var actionParams = rowId != null ? { id: rowId } : {};
                    var rawActionParams = actionEl.getAttribute('data-action-params');
                    if (rawActionParams) {
                        try {
                            var extraParams = JSON.parse(rawActionParams);
                            Object.keys(extraParams || {}).forEach(function (k) {
                                actionParams[k] = extraParams[k];
                            });
                        } catch (err) {
                            /* malformed params attr — post without them */
                        }
                    }
                    actionEl.setAttribute('aria-busy', 'true');
                    postAction(/** @type {string} */ (actionEl.getAttribute('data-flute-action')), actionParams).finally(
                        function () {
                            actionEl.removeAttribute('aria-busy');
                        }
                    );
                });
                return;
            }

            var clearEl = t.closest && t.closest('[data-flute-bulk-clear]');
            if (clearEl) {
                e.preventDefault();
                ns.clearSelection(ns.tableRoot(clearEl));
                return;
            }

            const bulkEl = t.closest && t.closest('[data-flute-bulk-action]');
            if (bulkEl) {
                e.preventDefault();
                var root = ns.tableRoot(bulkEl);
                var ids = ns.selectedIds(root);
                if (ids.length === 0 || bulkEl.getAttribute('aria-busy') === 'true') {
                    return;
                }
                // Confirm copy may name the scope: "Delete selected items ({count})?".
                var bulkConfirm = (bulkEl.getAttribute('data-confirm') || '').replace('{count}', String(ids.length));
                ns.fluteConfirm(bulkConfirm).then(function (accepted) {
                    if (!accepted) {
                        return;
                    }
                    bulkEl.setAttribute('aria-busy', 'true');
                    postAction(/** @type {string} */ (bulkEl.getAttribute('data-flute-bulk-action')), { 'selected[]': ids }).finally(function () {
                        bulkEl.removeAttribute('aria-busy');
                    });
                });
            }
        });
    }

    /**
     * Shows constraint errors as kit field errors; controls in a closed `when` are skipped.
     * @param {HTMLFormElement} form
     * @returns {boolean} true when nothing is wrong
     */
    function reportInvalid(form) {
        /** @type {Record<string, string>} */
        var errors = {};
        /** @type {HTMLElement|null} */
        var first = null;
        Array.prototype.forEach.call(form.elements, function (/** @type {HTMLInputElement} */ el) {
            if (!el.willValidate || el.validity.valid || !el.name) {
                return;
            }
            // `roles[]` and a translatable `title[ru]` report under the field's own name; a row of a grid (`wear[all]`)
            // that has its own error slot reports there.
            var name = form.querySelector('[data-field-error="' + CSS.escape(el.name) + '"]')
                ? el.name
                : el.name.replace(/\[[^\]]*\]$/, '');
            if (!errors[name]) {
                var bound = el.validity.rangeUnderflow ? 'min' : el.validity.rangeOverflow ? 'max' : '';
                var bounded = bound !== '' ? form.getAttribute('data-msg-' + bound) : null;
                var mismatch = el.validity.typeMismatch
                    ? form.getAttribute('data-msg-' + el.type)
                    : el.validity.patternMismatch ? el.getAttribute('data-msg-pattern') : null;
                errors[name] = el.validity.customError
                    ? el.validationMessage
                    : el.validity.valueMissing
                    ? el.getAttribute('data-msg-required') || form.getAttribute('data-msg-required') || ''
                    : bounded !== null
                        ? bounded.replace(':' + bound, el.getAttribute(bound) || '')
                        : mismatch || form.getAttribute('data-msg-invalid') || '';
            }
            first = first || el;
        });
        // A picker posts hidden inputs, which the constraint API never validates.
        Array.prototype.forEach.call(form.querySelectorAll('[data-picker-required]'), function (/** @type {HTMLElement} */ picker) {
            var name = picker.getAttribute('data-name') || '';
            var filled = Array.prototype.some.call(picker.querySelectorAll('[data-picker-values] input'), function (/** @type {HTMLInputElement} */ input) {
                return input.value !== '';
            });
            if (filled || !name || errors[name] || picker.offsetParent === null) {
                return;
            }
            errors[name] = picker.getAttribute('data-msg-required') || form.getAttribute('data-msg-required') || '';
            first = first || /** @type {HTMLElement|null} */ (picker.querySelector('[data-picker-trigger]'));
        });
        // Same for a widget that keeps its value in a required hidden input, such as the media field.
        Array.prototype.forEach.call(form.querySelectorAll('input[type="hidden"][required]'), function (/** @type {HTMLInputElement} */ input) {
            var name = input.name.replace(/\[[^\]]*\]$/, '');
            var field = /** @type {HTMLElement|null} */ (input.closest('[data-field]'));
            if (input.value !== '' || !name || errors[name] || !field || field.offsetParent === null) {
                return;
            }
            errors[name] = input.getAttribute('data-msg-required') || form.getAttribute('data-msg-required') || '';
            first = first || /** @type {HTMLElement|null} */ (field.querySelector('button'));
        });
        // A list of rows marked `data-rows-required` needs one filled row; its rows are not required one by one.
        // A value `control:value` asks for it only while that control of the form holds that value.
        Array.prototype.forEach.call(form.querySelectorAll('[data-field][data-rows-required]'), function (/** @type {HTMLElement} */ field) {
            var name = field.getAttribute('data-field') || '';
            var when = (field.getAttribute('data-rows-required') || '').split(':');
            var control = when.length === 2 ? /** @type {HTMLInputElement|RadioNodeList|null} */ (form.elements.namedItem(when[0])) : null;
            if (control && control.value !== when[1]) {
                return;
            }
            var filled = Array.prototype.some.call(field.querySelectorAll('[data-repeater-rows] textarea'), function (/** @type {HTMLTextAreaElement} */ area) {
                return area.value.trim() !== '';
            });
            if (filled || !name || errors[name] || field.offsetParent === null) {
                return;
            }
            errors[name] = field.getAttribute('data-msg-required') || form.getAttribute('data-msg-required') || '';
            first = first || /** @type {HTMLElement|null} */ (field.querySelector('[contenteditable="true"], textarea'));
        });
        if (!first) {
            return true;
        }
        doc.body.dispatchEvent(new CustomEvent('flute:form.errors', { detail: { errors: errors } }));
        var control = /** @type {HTMLElement} */ (first);
        // A kit select hides its native control; the trigger is what takes focus.
        var target = (control.classList.contains('flute-sel__native') && doc.getElementById(control.id + '-trigger')) || control;
        if (target.offsetParent !== null) {
            target.focus({ preventScroll: true });
        }
        return false;
    }

    function initFormSubmit() {
        // No save-on-change: every form change goes through the unsaved-changes
        // strip (admin-savebar.js). Instant saves are only single-row list toggles.

        // Admin form submit (data-flute-form): POSTs to the action endpoint; with JS off the form posts natively.
        doc.addEventListener('submit', function (e) {
            if (e.defaultPrevented) {
                return;
            }
            const form = /** @type {HTMLFormElement|null} */ (e.target);
            if (!form || form.nodeName !== 'FORM' || !form.hasAttribute('data-flute-form')) {
                return;
            }
            // novalidate: an empty required field gets the kit's error, not the browser's bubble.
            if (!reportInvalid(form)) {
                e.preventDefault();
                return;
            }
            var action = form.getAttribute('action');
            if (!action || typeof global.FormData !== 'function') {
                return; // no endpoint / no FormData -> let the native POST proceed
            }
            e.preventDefault();
            // A submit button may carry data-confirm (reset / revoke a token), or the form itself data-submit-confirm
            // (set by its script for a risky edit, since the save bar submits without a button): ask first.
            var asker = e.submitter && /** @type {{ getAttribute?: unknown }} */ (e.submitter).getAttribute ? e.submitter : null;
            var question = (asker && asker.getAttribute('data-confirm')) || form.getAttribute('data-submit-confirm');
            if (question && !form.hasAttribute('data-flute-confirmed')) {
                var okLabel = asker ? (/** @type {HTMLElement} */ (asker).textContent || '').trim() : form.getAttribute('data-submit-confirm-ok');
                ns.fluteConfirm(question, okLabel).then(function (accepted) {
                    if (!accepted) {
                        return;
                    }
                    form.setAttribute('data-flute-confirmed', '');
                    form.requestSubmit(asker);
                    form.removeAttribute('data-flute-confirmed');
                });
                return;
            }
        // One submit in flight per form: money and grant forms must not post twice.
            if (form.hasAttribute('data-flute-submitting')) {
                return;
            }
            form.setAttribute('data-flute-submitting', '');
            var tokenField = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="x-csrf-token"], [name="_csrf_token"]'));
            var token = (tokenField && tokenField.value) || ns.csrf();
            var body = new global.URLSearchParams();
            new global.FormData(form).forEach(function (val, key) {
                if (global.File && val instanceof global.File) {
                    return; // file uploads are out of scope for the wire submit
                }
                body.append(key, /** @type {string} */ (val));
            });
            // The pressed button's own name and value travel with the form, as a native submit sends them.
            var pressed = /** @type {HTMLButtonElement|null} */ (e.submitter);
            if (pressed && pressed.name) {
                body.append(pressed.name, pressed.value);
            }
            var ownId = form.getAttribute('id');
            var submit = form.querySelector('[type="submit"]')
                || (ownId ? doc.querySelector('[type="submit"][form="' + ownId + '"]') : null);
            if (submit) {
                submit.setAttribute('aria-busy', 'true');
            }
            global
                .fetch(ns.base(action), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-Token': token,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/x-www-form-urlencoded',
                        Accept: 'text/html, */*;q=0.9',
                    },
                    body: body.toString(),
                })
                .then(applyResponse)
                .then(function (response) {
                    // The button stays busy until the next page replaces it.
                    return !!(response && response.ok
                        && (response.headers.get('HX-Location') || response.headers.get('HX-Redirect')));
                }, function () {
                    ns.toastError(ns.l10n('action_failed', 'Could not complete the action. Please try again.'));
                    return false;
                })
                .then(function (leaving) {
                    form.removeAttribute('data-flute-submitting');
                    if (submit && !leaving) {
                        submit.removeAttribute('aria-busy');
                    }
                });
        });
    }

    function initShellNav() {
        var noteShown = function () {
            global.setTimeout(function () {
                shownUrl = global.location.href;
            }, 0);
        };
        doc.body.addEventListener('htmx:afterSettle', noteShown);
        doc.body.addEventListener('htmx:pushedIntoHistory', noteShown);
        global.addEventListener('popstate', function (e) {
            if (!e.state || !e.state.fluteShellNav) {
                return;
            }
            var dirty = global.FluteAdminUI && global.FluteAdminUI.dirty;
            var container = doc.getElementById('screen-container');
            if (container && dirty && typeof dirty.confirmLeaveIn === 'function' && !dirty.confirmLeaveIn(container)) {
                global.history.pushState({ fluteShellNav: true }, '', shownUrl);
                return;
            }
            shownUrl = global.location.href;
            shellNavigate(global.location.pathname + global.location.search, false);
        });
        // htmx swaps bypass the admin fetch pipeline, so enhancers re-run on the fresh content.
        // A whole-body swap (dev live reload) counts too, or its scan zones never load.
        doc.body.addEventListener('htmx:afterSwap', function (e) {
            var swapped = /** @type {Element|null} */ (e.target);
            if (swapped && (swapped.id === 'screen-container' || swapped === doc.body)) {
                ns.enhance(swapped);
            }
        });
        // A boosted link that turns out to be a file must not swap in as text: cancel and let the browser download it.
        doc.body.addEventListener('htmx:beforeSwap', function (evt) {
            var e = /** @type {CustomEvent} */ (evt);
            var xhr = e.detail && e.detail.xhr;
            if (!xhr) {
                return;
            }
            var dispo = (xhr.getResponseHeader('Content-Disposition') || '').toLowerCase();
            var ct = (xhr.getResponseHeader('Content-Type') || '').toLowerCase();
            var looksLikeFile = ct !== ''
                && ct.indexOf('text/html') === -1
                && ct.indexOf('application/json') === -1
                && (
                    ct.indexOf('application/') === 0
                    || ct.indexOf('text/csv') === 0
                    || ct.indexOf('octet-stream') !== -1
                );
            if (dispo.indexOf('attachment') === -1 && !looksLikeFile) {
                return;
            }
            e.detail.shouldSwap = false;
            if (e.preventDefault) {
                e.preventDefault();
            }
            var url = xhr.responseURL || (e.detail.pathInfo && e.detail.pathInfo.requestPath);
            if (url) {
                // Native navigation to an attachment downloads without leaving the
                // page (the shell content stays put).
                global.location.assign(url);
            }
        });
        // NB: shell-progress.js already listens to htmx itself, so we do NOT
        // drive boostBar from htmx events — it would count the same request
        // twice. boostBar stays reserved for raw-fetch work with no other
        // indicator: postAction mutations and surface opens.
    }

    ns.shellNavigate = shellNavigate;
    ns.postAction = postAction;
    ns.initRowDispatch = initRowDispatch;
    ns.initFormSubmit = initFormSubmit;
    ns.initShellNav = initShellNav;
})(window);
