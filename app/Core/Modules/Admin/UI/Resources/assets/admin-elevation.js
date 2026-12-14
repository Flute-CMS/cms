// @ts-check
/**
 * Sends a request again when it never reached the application. Wraps window.fetch once and answers htmx requests too.
 * - Sudo mode: a 403 with X-Elevation-Required asks for the password or 2FA, then replays the request.
 * - Worker restart: a 503 with X-Flute-Restarting came from a server worker that missed a saved setting and answered
 *   before running anything, so any verb goes again while that header comes back, up to RESTART_TRIES times; then
 *   it stands as an error. XHR callers use `FluteElevation.restartRetry`.
 * - After a redirect both answers belong to the follow-up GET: the unsafe request it came from already ran, so only
 *   that GET goes again, never the original.
 * Opt-in host `[data-flute-elevation-i18n]`: `data-endpoint` (default /admin/reauth), `data-dialog` (id of a server-rendered dialog to use).
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var nativeFetch = global.fetch;

    if (!doc || !nativeFetch || global.__fluteElevation) {
        return;
    }
    global.__fluteElevation = true;

    /** @type {Promise<boolean>|null} one prompt for all requests blocked at once */
    var pending = null;
    /** @type {(() => boolean) | null} settles a prompt that left the page without being answered; true when it did */
    var dropped = null;

    function host() {
        return doc.querySelector('[data-flute-elevation-i18n]');
    }

    /** @param {string} key */
    function i18n(key) {
        var el = host();
        return (el && el.getAttribute('data-' + key)) || key;
    }

    function csrf() {
        var meta = doc.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    /** @param {string} url */
    function sameOrigin(url) {
        try {
            return new URL(url, global.location.href).origin === global.location.origin;
        } catch (e) {
            return false;
        }
    }

    var RETRY_HEADER = 'X-Flute-Restart-Retry';
    // Each refusal retires one stale worker; the server's own sweep normally leaves none, a server without it
    // may have two per CPU.
    var RESTART_TRIES = 40;
    var RESTART_DELAY = 250;

    /**
     * Milliseconds to wait before sending again a request that a restarting worker refused; -1 for any other
     * answer, or when `tries` refusals in a row already came back.
     * @param {number} status @param {{ get(name: string): string | null }} headers @param {number} tries
     */
    function restartWait(status, headers, tries) {
        return status === 503 && headers.get('X-Flute-Restarting') === '1' && tries < RESTART_TRIES ? RESTART_DELAY : -1;
    }

    /**
     * The address of the follow-up GET when an unsafe request was redirected, so its answer is not the original's.
     * @param {string} method @param {string} requested @param {string} final @returns {string | null}
     */
    function redirectedFrom(method, requested, final) {
        if (!final || /^(GET|HEAD)$/i.test(method || 'GET')) return null;
        try {
            var base = global.location.href;
            var a = new URL(requested, base), b = new URL(final, base);
            a.hash = b.hash = '';
            return a.href === b.href ? null : b.href;
        } catch (e) {
            return null;
        }
    }

    /** @param {number} ms */
    function delay(ms) {
        return new Promise(function (resolve) {
            setTimeout(resolve, ms);
        });
    }

    /**
     * The native fetch, repeated while a restarting worker refuses it.
     * @param {RequestInfo | URL} input @param {RequestInit=} init @param {number=} tries @returns {Promise<Response>}
     */
    function send(input, init, tries) {
        var count = tries || 0;
        // A Request body can be read once: keep a copy for the retry.
        var again = input instanceof Request ? input.clone() : input;
        var method = (init && init.method) || (input instanceof Request ? input.method : 'GET');
        var requested = input instanceof Request ? input.url : String(input);
        return nativeFetch.call(global, input, init).then(function (response) {
            var wait = sameOrigin(response.url) ? restartWait(response.status, response.headers, count) : -1;
            if (wait < 0) {
                return response;
            }
            var followUp = response.redirected ? redirectedFrom(method, requested, response.url) : null;
            return delay(wait).then(function () {
                return followUp ? send(followUp, followUpInit(input, init), count + 1) : send(again, init, count + 1);
            });
        });
    }

    /**
     * The follow-up GET a redirect made, as the browser sent it: same headers and credentials, no body.
     * @param {RequestInfo | URL} input @param {RequestInit=} init @returns {RequestInit}
     */
    function followUpInit(input, init) {
        return {
            method: 'GET',
            headers: (init && init.headers) || (input instanceof Request ? input.headers : undefined),
            credentials: (init && init.credentials) || (input instanceof Request ? input.credentials : 'same-origin'),
        };
    }

    /**
     * @param {string} method @param {string} secret @param {boolean=} retried
     * @returns {Promise<{ ok: boolean, error: string }>}
     */
    function reauth(method, secret, retried) {
        var body = new URLSearchParams();
        body.set(method === '2fa' ? 'code' : 'password', secret);
        body.set('_csrf_token', csrf());
        var el = host();

        return send((el && el.getAttribute('data-endpoint')) || (global.Flute ? global.Flute.url('/admin/reauth') : '/admin/reauth'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf(),
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: body.toString(),
            })
            .then(function (/** @type {Response} */ r) {
                var renewed = r.headers.get('X-CSRF-Token');
                if (renewed) {
                    var meta = doc.querySelector('meta[name="csrf-token"]');
                    if (meta) meta.setAttribute('content', renewed);
                    // Stale token: the CSRF guard rejected before reauth ran.
                    if (r.status === 403 && !retried) return reauth(method, secret, true);
                }
                return r.json().then(
                    function (data) {
                        return { ok: r.ok && data && data.ok === true, error: (data && data.error) || '' };
                    },
                    function () {
                        return { ok: false, error: '' };
                    }
                );
            });
    }

    /**
     * Where an account with nothing to enter signs in again to confirm, coming back to this page; empty when it has no such sign-in.
     * @param {string} method
     */
    function socialLink(method) {
        var el = host();
        return (method === 'none' && el ? el.getAttribute('data-social-url') : '') || '';
    }

    /**
     * Leaves for the sign-in by a form post: the start is refused without the page's token.
     * @param {string} url
     */
    function startSocial(url) {
        var form = doc.createElement('form');
        form.method = 'POST';
        form.action = url;
        /** @type {Record<string, string>} */
        var fields = { _csrf_token: csrf(), next: global.location.pathname + global.location.search };
        Object.keys(fields).forEach(function (name) {
            var input = doc.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = fields[name];
            form.appendChild(input);
        });
        doc.body.appendChild(form);
        form.submit();
    }

    /** @param {string} method @param {string} reason what is being changed, may be empty */
    function describe(method, reason) {
        if (socialLink(method)) return i18n('description-social');
        return reason && method !== 'none' ? reason + ' ' + i18n('instruction-' + method) : i18n('description-' + method);
    }

    /** @param {HTMLInputElement} input @param {string} method */
    function configure(input, method) {
        input.value = '';
        input.setAttribute('aria-label', i18n(method === '2fa' ? 'code-label' : 'password-label'));
        if (method === '2fa') {
            input.inputMode = 'numeric';
            input.autocomplete = 'one-time-code';
        } else {
            input.removeAttribute('inputmode');
            input.autocomplete = 'current-password';
        }
    }

    /**
     * @param {string} method
     * @param {HTMLInputElement} input
     * @param {HTMLButtonElement} submit
     * @param {Element} error
     * @param {(confirmed: boolean) => void} done
     * @returns {(e: Event) => void}
     */
    function submitter(method, input, submit, error, done) {
        return function (e) {
            e.preventDefault();
            if (!input.value || submit.disabled) return;
            submit.disabled = true;
            error.textContent = '';
            reauth(method, input.value)
                .then(function (/** @type {{ ok: boolean, error: string }} */ res) {
                    if (res.ok) {
                        done(true);
                        return;
                    }
                    error.textContent = res.error || i18n('title');
                    input.value = '';
                    input.focus();
                })
                .catch(function () {
                    error.textContent = i18n('title');
                })
                .finally(function () {
                    submit.disabled = false;
                });
        };
    }

    /**
     * Ask in the page's own kit dialog. It is reused, so every listener is dropped on close.
     *
     * @param {HTMLDialogElement} dialog @param {string} method @param {string} reason
     * @returns {Promise<boolean>}
     */
    function promptInDialog(dialog, method, reason) {
        return new Promise(function (resolve) {
            var form = /** @type {HTMLFormElement} */ (dialog.querySelector('form'));
            var input = /** @type {HTMLInputElement} */ (dialog.querySelector('input'));
            var submit = /** @type {HTMLButtonElement} */ (dialog.querySelector('[data-elevation-submit]'));
            var error = /** @type {Element} */ (dialog.querySelector('[data-field-error]'));
            var message = dialog.querySelector('[data-elevation-message]');
            var label = dialog.querySelector('label');
            var field = dialog.querySelector('[data-field-root]');
            var none = method === 'none';
            var settled = false;

            if (message) message.textContent = describe(method, reason);
            configure(input, method);
            if (label) label.textContent = input.getAttribute('aria-label') || '';
            error.textContent = '';
            submit.disabled = false;
            submit.hidden = none;
            if (field) /** @type {HTMLElement} */ (field).hidden = none;
            var social = /** @type {HTMLElement|null} */ (dialog.querySelector('[data-elevation-social]'));
            if (social) {
                social.hidden = !socialLink(method);
                social.onclick = function () {
                    startSocial(socialLink(method));
                };
            }

            /** @param {boolean} value */
            function done(value) {
                if (settled) return;
                settled = true;
                form.removeEventListener('submit', onSubmit);
                dialog.removeEventListener('close', onClose);
                input.value = '';
                if (dialog.open && global.closeModal) global.closeModal(dialog.id);
                doc.dispatchEvent(new CustomEvent('flute:elevation', { detail: { open: false } }));
                resolve(value);
            }
            function onClose() {
                done(false);
            }
            var onSubmit = submitter(method, input, submit, error, done);

            form.addEventListener('submit', onSubmit);
            dialog.addEventListener('close', onClose);
            if (global.openModal) global.openModal(dialog.id);
            doc.dispatchEvent(new CustomEvent('flute:elevation', { detail: { open: true } }));
        });
    }

    /** @param {string} method @param {string} reason what is being changed, may be empty @returns {Promise<boolean>} */
    function prompt(method, reason) {
        return new Promise(function (resolve) {
            // A modal <dialog> sits in the top layer: above any z-index (the Studio dock, the canvas),
            // the rest of the page is inert (focus stays inside), Esc arrives as `cancel`.
            var root = doc.createElement('dialog');
            var host = doc.querySelector('[data-flute-elevation-i18n]');
            // A host may dress the prompt in its own tokens (Studio: `studio-chrome`).
            root.className = ('flute-confirm is-open ' + ((host && host.getAttribute('data-class')) || '')).trim();
            root.setAttribute('aria-labelledby', 'flute-elevation-title');

            var backdrop = doc.createElement('div');
            backdrop.className = 'flute-confirm__backdrop';

            var panel = doc.createElement('form');
            panel.className = 'flute-confirm__panel';

            var title = doc.createElement('h3');
            title.className = 'flute-confirm__title';
            title.id = 'flute-elevation-title';
            title.textContent = i18n('title');

            var message = doc.createElement('p');
            message.className = 'flute-confirm__message';
            message.textContent = describe(method, reason);

            var input = doc.createElement('input');
            input.className = 'flute-confirm__input';
            input.type = 'password';
            input.required = true;
            configure(input, method);
            input.placeholder = input.getAttribute('aria-label') || '';

            var error = doc.createElement('p');
            error.className = 'flute-confirm__error';
            error.setAttribute('role', 'alert');

            var actions = doc.createElement('div');
            actions.className = 'flute-confirm__actions';

            var cancel = doc.createElement('button');
            cancel.type = 'button';
            cancel.className = 'flute-confirm__btn flute-confirm__btn--cancel';
            cancel.textContent = i18n('cancel');

            var submit = doc.createElement('button');
            submit.type = 'submit';
            submit.className = 'flute-confirm__btn flute-confirm__btn--primary';
            submit.textContent = i18n('submit');

            panel.appendChild(title);
            panel.appendChild(message);
            if (method !== 'none') {
                panel.appendChild(input);
                panel.appendChild(error);
            }
            actions.appendChild(cancel);
            if (method !== 'none') actions.appendChild(submit);
            if (socialLink(method)) {
                var social = doc.createElement('button');
                social.type = 'button';
                social.className = 'flute-confirm__btn flute-confirm__btn--primary';
                social.onclick = function () {
                    startSocial(socialLink(method));
                };
                social.textContent = i18n('social-label');
                actions.appendChild(social);
            }
            panel.appendChild(actions);
            root.appendChild(backdrop);
            root.appendChild(panel);
            doc.body.appendChild(root);
            if (typeof root.showModal === 'function') root.showModal();
            // A run waiting on this password reads as "needs you" on a folded Flute AI (shell-ai-status.js).
            doc.dispatchEvent(new CustomEvent('flute:elevation', { detail: { open: true } }));

            /** @param {boolean} value */
            function done(value) {
                dropped = null;
                if (root.open) root.close();
                root.remove();
                doc.dispatchEvent(new CustomEvent('flute:elevation', { detail: { open: false } }));
                resolve(value);
            }

            // Esc: the dialog's own cancel; stopped here so the host's Esc handlers stay out of it.
            root.addEventListener('cancel', function (e) {
                e.preventDefault();
                e.stopPropagation();
                done(false);
            });
            root.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') e.stopPropagation();
            });
            backdrop.addEventListener('click', function () {
                done(false);
            });
            cancel.addEventListener('click', function () {
                done(false);
            });
            panel.addEventListener('submit', submitter(method, input, submit, error, done));
            // A body morph (navigation, live reload) removes the dialog without a close event.
            dropped = function () {
                if (root.isConnected) return false;
                done(false);
                return true;
            };

            setTimeout(function () {
                (method === 'none' ? cancel : input).focus();
            }, 30);
        });
    }

    /** @param {string} method @param {string} reason */
    function elevate(method, reason) {
        if (pending && dropped && dropped()) {
            pending = null;
        }
        if (!pending) {
            var el = host();
            var id = el && el.getAttribute('data-dialog');
            var dialog = id ? doc.getElementById(id) : null;
            /** @type {Promise<boolean>} */
            var current = (
                dialog instanceof HTMLDialogElement && typeof global.openModal === 'function'
                    ? promptInDialog(dialog, method, reason)
                    : prompt(method, reason)
            ).finally(function () {
                if (pending === current) pending = null;
            });
            pending = current;
        }
        return pending;
    }

    /**
     * Resolves true once the password is confirmed; null when the response asks for nothing.
     * No host: this page offers no prompt (a guest), the refusal stands.
     * @param {{ get(name: string): string | null }} headers
     * @returns {Promise<boolean> | null}
     */
    function ask(headers) {
        var method = headers.get('X-Elevation-Required');
        if (!method || !host()) {
            return null;
        }
        var reason = headers.get('X-Elevation-Reason') || '';
        try {
            reason = decodeURIComponent(reason);
        } catch (e) {
            reason = '';
        }
        return elevate(method, reason);
    }

    global.FluteElevation = {
        ask: ask,
        /**
         * For a caller on XMLHttpRequest, first thing in its load handler. A refusal by a restarting worker: calls
         * `again` after a moment (send the same body again) and returns true. A refusal of the GET an unsafe
         * request was redirected to: the request already ran, so the page goes to that GET instead; true as well.
         * Anything else, or `tries` refusals in a row: false, take the answer as it is.
         * @param {XMLHttpRequest} xhr @param {number} tries refusals already answered for this action
         * @param {string} method @param {string} url what was sent @param {() => void} again
         */
        restartRetry: function (xhr, tries, method, url, again) {
            var final = xhr.responseURL || global.location.href;
            var wait = sameOrigin(final)
                ? restartWait(xhr.status, { get: function (name) { return xhr.getResponseHeader(name); } }, tries)
                : -1;
            if (wait < 0) return false;
            var followUp = redirectedFrom(method, url, final);
            setTimeout(function () {
                if (followUp) global.location.assign(followUp);
                else again();
            }, wait);
            return true;
        },
    };

    /** @param {Element | null | undefined} el @returns {Element | null} the element, or what took its place under the same id */
    function live(el) {
        if (!el || el.isConnected) return el || null;
        return el.id ? doc.getElementById(el.id) : null;
    }

    /**
     * Sends an htmx request again from its own element, with the target, swap, select and headers it was sent with
     * (a programmatic htmx.ajax keeps them in `etc`).
     * After a confirmation prompt a page that replaced the source or the target gets nothing: the person saw the
     * page change before confirming. A worker-restart retry (`follow`) is the same press a moment later: a source or
     * target replaced meanwhile (polling, a refreshed table) is looked up by id, and without one the action is still
     * sent from the page with nothing swapped.
     * A redirected unsafe request is not sent again: `followUp` is the GET it was redirected to, sent instead.
     * @param {any} config @param {any} etc @param {Record<string, string>} extra @param {boolean} follow
     * @param {string | null=} followUp
     */
    function resend(config, etc, extra, follow, followUp) {
        var htmx = global.htmx;
        if (!htmx) {
            return;
        }
        if (!follow && (!config.elt.isConnected || (config.target && !config.target.isConnected))) {
            return;
        }
        var source = live(config.elt) || doc.body;
        var target = config.target ? live(config.target) : null;
        var gone = !!config.target && !target;
        /** @type {Record<string, string>} */
        var headers = {};
        Object.keys(etc.headers || {}).forEach(function (name) {
            // The token is set afresh for every request: a copied one may have gone stale.
            var lower = name.toLowerCase();
            if (lower !== 'x-csrf-token' && lower !== RETRY_HEADER.toLowerCase()) headers[name] = etc.headers[name];
        });
        Object.keys(extra).forEach(function (name) {
            headers[name] = extra[name];
        });
        htmx.ajax(followUp ? 'get' : config.verb, followUp || config.path, {
            source: source,
            target: target || (gone ? doc.body : undefined),
            swap: gone ? 'none' : etc.swapOverride,
            select: etc.select,
            headers: headers,
            handler: etc.handler,
            push: etc.push,
            replace: etc.replace,
            selectOOB: etc.selectOOB,
            values: followUp ? undefined : config.parameters,
        });
    }

    /** @type {WeakSet<Element>} elements whose restart retry is waiting: a press meanwhile would send the action twice */
    var waiting = new WeakSet();
    doc.addEventListener('htmx:beforeRequest', function (event) {
        var config = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.requestConfig;
        if (config && config.elt && waiting.has(config.elt)) event.preventDefault();
    });

    // htmx answers through XMLHttpRequest: a refusal or a worker restart never reaches its handlers (no swap, no "success").
    doc.addEventListener('htmx:beforeOnLoad', function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail;
        var xhr = detail && detail.xhr;
        var config = detail && detail.requestConfig;
        var etc = (detail && detail.etc) || {};
        if (!xhr || !config || !config.elt || !sameOrigin(xhr.responseURL || global.location.href)) {
            return;
        }
        var headers = {
            /** @param {string} name */
            get: function (name) {
                return xhr.getResponseHeader(name);
            },
        };
        var tries = parseInt((config.headers && config.headers[RETRY_HEADER]) || '0', 10) || 0;
        var wait = restartWait(xhr.status, headers, tries);
        var followUp = redirectedFrom(config.verb, config.path, xhr.responseURL);
        if (wait >= 0) {
            event.preventDefault();
            // A programmatic request without a source comes from body: blocking it would stop every other one.
            var elt = config.elt === doc.body ? null : config.elt;
            if (elt) waiting.add(elt);
            setTimeout(function () {
                if (elt) waiting.delete(elt);
                resend(config, etc, { [RETRY_HEADER]: String(tries + 1) }, true, followUp);
            }, wait);
            return;
        }
        var asked = xhr.status === 403 ? ask(headers) : null;
        if (!asked) {
            return;
        }
        event.preventDefault();
        asked.then(function (confirmed) {
            if (confirmed) resend(config, etc, {}, false, followUp);
        });
    });

    /**
     * @param {RequestInfo | URL} input
     * @param {RequestInit=} init
     */
    global.fetch = function (input, init) {
        // A Request body can be read once: keep a copy for the replay.
        var replay = input instanceof Request ? input.clone() : input;
        var method = (init && init.method) || (input instanceof Request ? input.method : 'GET');
        var requested = input instanceof Request ? input.url : String(input);

        return send(input, init).then(function (response) {
            // Only this site asks for the password: another origin exposing the header gets its refusal back.
            var asked = response.status === 403 && sameOrigin(response.url) ? ask(response.headers) : null;
            if (!asked) {
                return response;
            }
            var followUp = response.redirected ? redirectedFrom(method, requested, response.url) : null;
            return asked.then(function (confirmed) {
                if (!confirmed) return response;
                return followUp ? global.fetch(followUp, followUpInit(input, init)) : global.fetch(replay, init);
            });
        });
    };
})(window);
