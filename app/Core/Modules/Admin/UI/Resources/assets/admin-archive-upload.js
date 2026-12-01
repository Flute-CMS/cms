// @ts-check
/**
 * Upload a module or theme archive (modules.upload modal).
 * States on the form's [data-state]: idle → selected → busy → done | error.
 * Upload XHR: a sudo-gated 403 asks for the password through FluteElevation (admin-elevation.js), then sends the archive again.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.__fluteArchiveUpload) {
        return;
    }

    var SHOW_STEPS_AFTER = 300; // 07-loading: no indicator for a fast result
    var INSTALL_AFTER = 700; // ponytail: one request does verify + install; after this wait the step list assumes install. Split the endpoint if exact step reporting is needed.
    var RETRYABLE = ['network', 'server', 'upload_failed', 'extract_failed', 'install_failed', 'dependency_missing', 'incompatible_version'];

    /** @returns {any} */
    function tables() {
        return global.FluteAdminTables || null;
    }

    /** @param {HTMLElement} form @returns {Record<string, string>} */
    function i18n(form) {
        try {
            return JSON.parse(form.getAttribute('data-i18n') || '{}');
        } catch (e) {
            return {};
        }
    }

    /** @param {HTMLElement} form @returns {HTMLElement[]} */
    function scopes(form) {
        var list = [form];
        var footer = doc.querySelector('[data-archive-footer]');
        if (footer instanceof HTMLElement) {
            list.push(footer);
        }
        return list;
    }

    /** @param {HTMLElement} form @param {string} sel @returns {HTMLElement|null} */
    function find(form, sel) {
        var hit = /** @type {Element|null} */ (null);
        scopes(form).some(function (root) {
            hit = root.matches(sel) ? root : root.querySelector(sel);
            return !!hit;
        });
        return hit instanceof HTMLElement ? hit : null;
    }

    /** @param {HTMLElement} form @param {string} sel @param {boolean} on */
    function show(form, sel, on) {
        var el = find(form, sel);
        if (el) {
            el.hidden = !on;
        }
    }

    var EXTRAS = ['[data-archive-logs]', '[data-archive-docs]', '[data-archive-replace]', '[data-archive-settings]', '[data-archive-open-module]', '[data-archive-enable]', '[data-archive-open-themes]', '[data-archive-steps]'];

    /** @param {HTMLElement} form @param {string} state */
    function setState(form, state) {
        form.setAttribute('data-state', state);
        scopes(form).forEach(function (root) {
            root.querySelectorAll('[data-archive-show]').forEach(function (el) {
                var states = (el.getAttribute('data-archive-show') || '').split(' ');
                /** @type {HTMLElement} */ (el).hidden = states.indexOf(state) === -1;
            });
        });
        EXTRAS.forEach(function (sel) {
            show(form, sel, state === 'error' && sel === '[data-archive-steps]');
        });
        var another = find(form, '[data-archive-another]');
        if (another) {
            another.className = 'flute-ui-button flute-ui-button--secondary';
        }
    }

    /** @param {number} bytes */
    function formatSize(bytes) {
        var lang = doc.documentElement.lang || undefined;
        var mb = bytes >= 1048576;
        try {
            return new Intl.NumberFormat(lang, {
                style: 'unit',
                unit: mb ? 'megabyte' : 'kilobyte',
                unitDisplay: 'short',
                maximumFractionDigits: 1,
            }).format(mb ? bytes / 1048576 : Math.max(1, bytes / 1024));
        } catch (e) {
            return (mb ? (bytes / 1048576).toFixed(1) + ' MB' : Math.ceil(bytes / 1024) + ' KB');
        }
    }

    /** @param {HTMLElement} form @param {string} text */
    function fieldError(form, text) {
        var el = form.querySelector('[data-archive-field-error]');
        if (el instanceof HTMLElement) {
            el.textContent = text;
            el.hidden = !text;
        }
    }

    /** @param {HTMLElement} form @returns {HTMLButtonElement|null} */
    function submitBtn(form) {
        var b = find(form, '[data-archive-submit]');
        return b instanceof HTMLButtonElement ? b : null;
    }

    /** @param {HTMLElement} form @param {File|null} file */
    function setFile(form, file) {
        if (form.getAttribute('data-state') === 'busy') {
            return;
        }
        var t = i18n(form);
        /** @type {any} */ (form).__file = null;
        fieldError(form, '');
        var submit = submitBtn(form);
        if (!file) {
            setState(form, 'idle');
            if (submit) submit.disabled = true;
            return;
        }
        var name = form.querySelector('[data-archive-name]');
        var size = form.querySelector('[data-archive-size]');
        if (name) name.textContent = file.name;
        if (size) size.textContent = formatSize(file.size);
        setState(form, 'selected');

        var error = '';
        if (!/\.zip$/i.test(file.name)) {
            error = t.not_zip || '';
        } else if (file.size > Number(form.getAttribute('data-max-bytes') || 0)) {
            error = t.too_large || '';
        }
        fieldError(form, error);
        if (!error) {
            /** @type {any} */ (form).__file = file;
        }
        if (submit) submit.disabled = !!error;
    }

    /** @param {HTMLElement} form @param {string} step @param {string} state */
    function step(form, step, state) {
        var li = form.querySelector('[data-step="' + step + '"]');
        if (li) li.setAttribute('data-step-state', state);
    }

    /** @param {HTMLElement} form @param {number|null} pct */
    function progress(form, pct) {
        var text = form.querySelector('[data-archive-percent]');
        var bar = form.querySelector('[data-archive-bar]');
        if (text) text.textContent = pct == null ? '' : pct + ' %';
        if (bar instanceof HTMLElement) bar.style.transform = 'scaleX(' + (pct == null ? 0 : pct / 100) + ')';
    }

    function csrf() {
        var meta = doc.querySelector('meta[name="csrf-token"]');
        return (meta && meta.getAttribute('content')) || '';
    }

    /** @param {HTMLElement} form @param {boolean} replace */
    function start(form, replace) {
        var file = /** @type {any} */ (form).__file;
        if (!file || form.getAttribute('data-state') === 'busy') {
            return;
        }
        setState(form, 'busy');
        var submit = submitBtn(form);
        if (submit) {
            submit.disabled = true;
            submit.setAttribute('aria-busy', 'true');
        }
        var reset = function () {
            ['upload', 'verify', 'install'].forEach(function (s) {
                step(form, s, s === 'upload' ? 'current' : 'pending');
            });
            progress(form, 0);
        };
        reset();
        var timers = [
            setTimeout(function () {
                show(form, '[data-archive-steps]', true);
            }, SHOW_STEPS_AFTER),
        ];

        var endpoint = form.getAttribute('data-endpoint') || '';
        var token = csrf() || String(new FormData(/** @type {HTMLFormElement} */ (form)).get('_csrf_token') || '');
        var fd = new FormData();
        fd.append('_csrf_token', token);
        fd.append('module_archive', file, file.name);
        if (replace) fd.append('replace', '1');
        var headers = { 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };

        /** @param {number} status @param {any} data */
        var done = function (status, data) {
            timers.forEach(clearTimeout);
            finish(form, status, data);
        };

        var restarts = 0;
        var send = function () {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', endpoint);
            Object.keys(headers).forEach(function (k) {
                xhr.setRequestHeader(k, /** @type {any} */ (headers)[k]);
            });
            xhr.upload.onprogress = function (e) {
                if (e.lengthComputable) progress(form, Math.floor((e.loaded / e.total) * 100));
            };
            xhr.upload.onload = function () {
                progress(form, 100);
                step(form, 'upload', 'done');
                step(form, 'verify', 'current');
                timers.push(setTimeout(function () {
                    step(form, 'verify', 'done');
                    step(form, 'install', 'current');
                }, INSTALL_AFTER));
            };
            xhr.onerror = function () {
                done(0, { code: 'network', stage: 'upload' });
            };
            xhr.onload = function () {
                var again = function () {
                    reset();
                    send();
                };
                if (global.FluteElevation && global.FluteElevation.restartRetry(xhr, restarts++, 'POST', endpoint, again)) {
                    timers.splice(1).forEach(clearTimeout);
                    return;
                }
                /** @type {any} the endpoint's JSON answer */
                var data = null;
                try {
                    data = JSON.parse(xhr.responseText);
                } catch (e) {
                    data = null;
                }
                // Sudo window expired: ask for the password, then send the archive once more.
                var asked = xhr.status === 403 && global.FluteElevation
                    ? global.FluteElevation.ask({ get: function (name) { return xhr.getResponseHeader(name); } })
                    : null;
                if (asked) {
                    timers.splice(1).forEach(clearTimeout);
                    asked.then(function (confirmed) {
                        if (!confirmed) return done(xhr.status, data);
                        reset();
                        send();
                    });
                    return;
                }
                done(xhr.status, data);
            };
            xhr.send(fd);
        };
        send();
    }

    /** @param {HTMLElement} form @param {number} status @param {any} data */
    function finish(form, status, data) {
        var t = i18n(form);
        var submit = submitBtn(form);
        if (submit) submit.removeAttribute('aria-busy');
        var reload = tables() && tables().reloadComponent;

        if (data && data.success) {
            ['upload', 'verify', 'install'].forEach(function (s) { step(form, s, 'done'); });
            setState(form, 'done');
            var title = form.querySelector('[data-archive-done-title]');
            var text = form.querySelector('[data-archive-done-text]');
            if (title) title.textContent = String(data.message || '');
            var hint = data.kind === 'theme' ? t.theme_hint : (data.status === 'disabled' ? t.module_hint : '');
            if (text) text.textContent = hint || '';
            if (data.kind === 'theme') {
                show(form, '[data-archive-open-themes]', true);
                if (reload) tables().reloadComponent('themes-body');
            } else {
                link(form, '[data-archive-open-module]', data.url);
                link(form, '[data-archive-settings]', data.settings);
                var enable = find(form, '[data-archive-enable]');
                if (enable && data.status === 'disabled') {
                    enable.setAttribute('data-key', String(data.key || ''));
                    enable.setAttribute('data-name', String(data.name || ''));
                    enable.hidden = false;
                }
            }
            if (reload) tables().reloadComponent(form.getAttribute('data-reload'));
            var primary = find(form, '[data-archive-enable]:not([hidden]), [data-archive-open-themes]:not([hidden]), [data-archive-open-module]:not([hidden])');
            if (primary) primary.focus();
            return;
        }

        var code = (data && data.code) || 'server';
        var order = ['upload', 'verify', 'install'];
        var failedAt = order.indexOf((data && data.stage) || 'install');
        if (failedAt === -1) failedAt = 2;
        order.forEach(function (s, i) {
            step(form, s, i < failedAt ? 'done' : i === failedAt ? 'failed' : 'pending');
        });
        setState(form, 'error');
        var msg = form.querySelector('[data-archive-error]');
        if (msg) msg.textContent = String((data && (data.error || data.message)) || t[code] || t.server || '');

        var canReplace = code === 'already_installed' || code === 'theme_exists';
        show(form, '[data-archive-replace]', canReplace);
        show(form, '[data-archive-logs]', code === 'install_failed' || code === 'server');
        show(form, '[data-archive-docs]', code === 'needs_adaptation');
        var retry = find(form, '[data-archive-retry]');
        var retryable = RETRYABLE.indexOf(code) !== -1 && !!(/** @type {any} */ (form).__file);
        if (retry) retry.hidden = canReplace || !retryable;
        var another = find(form, '[data-archive-another]');
        if (another && !canReplace && !retryable) {
            another.className = 'flute-ui-button flute-ui-button--primary';
        }
        var focus = find(form, '[data-archive-replace]:not([hidden]), [data-archive-retry]:not([hidden])') || another;
        if (focus) focus.focus();
    }

    /** @param {HTMLElement} form @param {string} sel @param {string} href */
    function link(form, sel, href) {
        var a = find(form, sel);
        if (a && href) {
            a.setAttribute('href', href);
            a.hidden = false;
        }
    }

    /** @param {HTMLElement} form @param {HTMLElement} btn */
    function enable(form, btn) {
        if (btn.getAttribute('aria-busy')) return;
        var t = i18n(form);
        var key = btn.getAttribute('data-key') || '';
        var body = new URLSearchParams();
        body.set('_action', 'activateModule');
        body.set('_csrf_token', csrf());
        body.set('id', key);
        btn.setAttribute('aria-busy', 'true');
        global
            .fetch((form.getAttribute('data-activate-url') || '') + '?_action=activateModule', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    Accept: 'text/html, */*;q=0.9',
                },
                body: body.toString(),
            })
            .then(function (r) {
                var triggers = {};
                try {
                    triggers = JSON.parse(r.headers.get('HX-Trigger') || '{}') || {};
                } catch (e) {
                    triggers = {};
                }
                var toast = /** @type {any} */ (triggers)['flute:toast'];
                var failed = !r.ok || (toast && toast.type === 'error');
                // The modal says it; the rest (table reload, sidebar) still applies.
                delete (/** @type {any} */ (triggers))['flute:toast'];
                var ui = /** @type {any} */ (global.FluteUI);
                if (ui && ui.applyTriggerHeader) ui.applyTriggerHeader(JSON.stringify(triggers));
                if (failed) throw new Error('enable');
                var title = form.querySelector('[data-archive-done-title]');
                var text = form.querySelector('[data-archive-done-text]');
                if (title) title.textContent = (t.enabled || '').replace(':name', btn.getAttribute('data-name') || key);
                if (text) text.textContent = '';
                btn.hidden = true;
                var next = find(form, '[data-archive-settings]:not([hidden]), [data-archive-open-module]:not([hidden])');
                if (next) next.focus();
            })
            .catch(function () {
                var text = form.querySelector('[data-archive-done-text]');
                if (text) text.textContent = t.enable_failed || '';
            })
            .finally(function () {
                btn.removeAttribute('aria-busy');
            });
    }

    /** @returns {HTMLElement|null} */
    function currentForm() {
        var f = doc.querySelector('#flute-admin-overlay.is-open [data-flute-archive-upload]');
        return f instanceof HTMLElement ? f : null;
    }

    doc.addEventListener('click', function (e) {
        var target = e.target instanceof Element ? e.target : null;
        var form = currentForm();
        if (!target || !form) return;
        var input = form.querySelector('[data-archive-input]');
        if (target.closest('[data-archive-pick]') || target.closest('[data-archive-another]')) {
            e.preventDefault();
            if (input instanceof HTMLInputElement) input.click();
        } else if (target.closest('[data-archive-remove]')) {
            e.preventDefault();
            setFile(form, null);
            var pick = form.querySelector('[data-archive-pick]');
            if (pick instanceof HTMLElement) pick.focus();
        } else if (target.closest('[data-archive-retry]')) {
            e.preventDefault();
            start(form, false);
        } else if (target.closest('[data-archive-replace]')) {
            e.preventDefault();
            start(form, true);
        } else if (target.closest('[data-archive-enable]')) {
            e.preventDefault();
            enable(form, /** @type {HTMLElement} */ (target.closest('[data-archive-enable]')));
        }
    });

    doc.addEventListener('change', function (e) {
        var input = e.target;
        if (!(input instanceof HTMLInputElement) || !input.matches('[data-archive-input]')) return;
        var form = input.closest('[data-flute-archive-upload]');
        if (form instanceof HTMLElement && input.files && input.files[0]) {
            setFile(form, input.files[0]);
        }
        input.value = '';
    });

    doc.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLElement) || !form.hasAttribute('data-flute-archive-upload')) return;
        e.preventDefault();
        start(form, false);
    });

    global.__fluteArchiveUpload = { setFile: setFile, currentForm: currentForm, i18n: i18n };
})(window);
