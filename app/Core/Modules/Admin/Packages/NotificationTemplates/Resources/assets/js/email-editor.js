// @ts-check
/* global htmx */
(function () {
    'use strict';

    if (/** @type {any} */ (window).FluteEmailEditor) {
        /** @type {any} */ (window).FluteEmailEditor.scan();
        return;
    }

    function csrf() {
        var el = document.querySelector('meta[name="csrf-token"]');
        return el ? el.getAttribute('content') || '' : '';
    }

    /** @param {string} message @param {string} type */
    function toast(message, type) {
        document.body.dispatchEvent(new CustomEvent('flute:ui.toast', { detail: { message: message, type: type } }));
    }

    /** @param {HTMLElement} root */
    function init(root) {
        if (root.dataset.ready === '1') {
            return;
        }
        root.dataset.ready = '1';

        var mode = root.dataset.mode;
        const form = /** @type {HTMLFormElement|null} */ (
            document.querySelector('form[data-flute-form="' + root.dataset.form + '"]')
        );
        var frame = /** @type {HTMLIFrameElement} */ (root.querySelector('[data-email-frame]'));
        var textEl = /** @type {HTMLElement} */ (root.querySelector('[data-email-text]'));
        var stage = /** @type {HTMLElement} */ (root.querySelector('[data-email-stage]'));
        var problemsEl = /** @type {HTMLElement} */ (root.querySelector('[data-email-problems]'));
        var locales = JSON.parse(root.dataset.locales || '[]');
        var theme = 'light';
        var view = 'html';
        var timer = 0;
        var seq = 0;
        /** @type {any} */
        var asSent = null;

        if (!form || !frame) {
            return;
        }

        function activeLocale() {
            if (mode !== 'template') {
                return root.dataset.locale || '';
            }
            // The language the form switcher shows (admin-i18n.js); one language = no panes.
            var visible = form && (form.querySelector('[data-i18n-pane]:not([hidden]) [name^="subject_"]') || form.querySelector('[name^="subject_"]'));
            return visible ? /** @type {HTMLInputElement} */ (visible).name.slice(8) : locales[0] || '';
        }

        /** @param {string} name */
        function field(name) {
            var el = form && form.elements.namedItem(name);
            return el && 'value' in el ? String(/** @type {any} */ (el).value) : '';
        }

        function payload() {
            var body = new URLSearchParams();
            var locale = activeLocale();
            body.set('locale', locale);
            body.set('dark', theme === 'dark' ? '1' : '0');

            if (mode === 'template') {
                body.set('key', root.dataset.key || '');
                body.set('subject', field('subject_' + locale));
                body.set('preheader', field('preheader_' + locale));
                body.set('body', field('body_' + locale));
            } else {
                var sample = /** @type {HTMLSelectElement|null} */ (root.querySelector('[data-email-sample]'));
                body.set('key', sample ? sample.value : '');
                new FormData(/** @type {HTMLFormElement} */ (form)).forEach(function (value, name) {
                    if (typeof value === 'string' && name.charAt(0) !== '_' && name !== 'x-csrf-token') {
                        body.set('layout[' + name.replace(/\[\]$/, '') + ']', value);
                    }
                });
                /** @type {HTMLFormElement} */ (form).querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
                    var input = /** @type {HTMLInputElement} */ (cb);
                    if (input.name) {
                        body.set('layout[' + input.name + ']', input.checked ? '1' : '0');
                    }
                });
            }

            return body;
        }

        /** @param {string} url @param {URLSearchParams} body */
        function post(url, body) {
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    Accept: 'application/json',
                },
                body: body.toString(),
            }).then(function (r) {
                // A non-JSON answer (a proxy error page) reads as an empty one: the generic error text shows, not a parser message.
                return r.json().catch(function () { return null; }).then(function (data) {
                    return { ok: r.ok && data !== null, data: data || {} };
                });
            });
        }

        /** @param {any} data */
        function show(data) {
            frame.srcdoc = data.html || '';
            textEl.textContent = data.text || '';
            var subject = root.querySelector('[data-email-subject]');
            var from = root.querySelector('[data-email-from]');
            if (subject) subject.textContent = data.subject || '—';
            if (from) from.textContent = data.from || '—';
            var toWrap = /** @type {HTMLElement|null} */ (root.querySelector('[data-email-meta-to]'));
            var to = root.querySelector('[data-email-to]');
            if (toWrap && to) {
                toWrap.hidden = !data.to;
                to.textContent = data.to || '';
            }

            var problems = data.problems || [];
            problemsEl.replaceChildren();
            problems.forEach(function (/** @type {any} */ p) {
                var li = document.createElement('li');
                li.className = 'email-panel__problem is-' + (p.level === 'error' ? 'error' : 'warning');
                li.textContent = p.message;
                problemsEl.appendChild(li);
            });
            problemsEl.hidden = problems.length === 0;
            stage.removeAttribute('aria-busy');
        }

        function refresh() {
            var mine = ++seq;
            stage.setAttribute('aria-busy', 'true');
            post(root.dataset.previewUrl || '', payload())
                .then(function (res) {
                    if (mine !== seq) return;
                    if (!res.ok) throw new Error(res.data && res.data.error);
                    asSent = null;
                    show(res.data);
                })
                .catch(function (err) {
                    if (mine !== seq) return;
                    stage.removeAttribute('aria-busy');
                    toast((err && err.message) || root.dataset.failed || '', 'error');
                });
        }

        function schedule() {
            clearTimeout(timer);
            timer = window.setTimeout(refresh, 350);
        }

        function richEditors() {
            var reg = /** @type {any} */ (window).fluteRichTextEditor;
            return reg && reg.instances ? reg.instances : {};
        }

        // The rich-text editor loads lazily and writes its textarea without
        // firing input events, so hook each instance once it exists.
        var hooked = /** @type {Record<string, boolean>} */ ({});
        var hookTries = 0;
        var hookTimer = window.setInterval(function () {
            var all = richEditors();
            var pending = 0;
            form && form.querySelectorAll('[data-editor="richtext"]').forEach(function (ta) {
                var inst = all[ta.id];
                if (!inst || !inst.editor) {
                    pending++;
                    return;
                }
                if (hooked[ta.id]) return;
                hooked[ta.id] = true;
                inst.editor.on('update', schedule);
            });
            if (pending === 0 || ++hookTries > 40) {
                clearInterval(hookTimer);
            }
        }, 250);

        form.addEventListener('input', schedule);
        form.addEventListener('change', schedule);
        // The language bar is marked on click and when the remembered language is restored.
        var langBar = form.querySelector('[data-i18n-bar]') ||
            document.querySelector('[data-i18n-bar][data-i18n-form="' + root.dataset.form + '"]');
        if (langBar) {
            new MutationObserver(schedule).observe(langBar, { attributes: true, attributeFilter: ['data-current'] });
        }

        root.addEventListener('change', function (e) {
            var t = /** @type {HTMLInputElement} */ (e.target);
            if (t.name === 'email_theme') {
                theme = t.value;
                stage.dataset.theme = theme;
                asSent ? sendTest(true) : schedule();
            } else if (t.name === 'email_device') {
                stage.dataset.device = t.value;
            } else if (t.name === 'email_view') {
                view = t.value;
                frame.hidden = view !== 'html';
                textEl.hidden = view !== 'text';
            } else if (t.matches('[data-email-sample]')) {
                schedule();
            }
        });

        // Phones: "Editor | Preview" tabs show one column at a time.
        var split = root.closest('.flute-ui-split');
        var flute = /** @type {any} */ (window).Flute;
        document.addEventListener('change', function (e) {
            var t = /** @type {HTMLInputElement} */ (e.target);
            if (t.name === 'email_pane' && split) /** @type {HTMLElement} */ (split).dataset.view = t.value;
        }, flute && flute.lifetime ? { signal: flute.lifetime(root) } : undefined);

        // Test send lives in the page header (test-send.blade.php).
        const testBox = /** @type {HTMLElement|null} */ (document.querySelector('[data-email-test-box]'));
        var testPanel = /** @type {HTMLElement|null} */ (testBox && testBox.querySelector('.email-test__panel'));
        if (testBox && testPanel) {
            testPanel.addEventListener('click', function (e) {
                // admin-more-menu.js closes a "…" menu on any click in it; this one holds a form.
                e.stopPropagation();
                var t = /** @type {HTMLElement} */ (e.target);
                if (t.closest('[data-email-test]')) {
                    sendTest(false);
                } else if (t.closest('[data-email-as-sent]') && asSent) {
                    show(asSent);
                    testBox.removeAttribute('open');
                }
            });
            testPanel.addEventListener('keydown', function (/** @type {KeyboardEvent} */ e) {
                if (e.key === 'Enter' && /** @type {HTMLElement} */ (e.target).matches('[data-email-test-to]')) {
                    e.preventDefault();
                    sendTest(false);
                }
            });
        }

        /** @param {boolean} silent re-render the dev "as sent" copy without toasts */
        function sendTest(silent) {
            var box = testBox || root;
            var toEl = /** @type {HTMLInputElement|null} */ (box.querySelector('[data-email-test-to]'));
            var errEl = /** @type {HTMLElement|null} */ (box.querySelector('[data-email-test-error]'));
            var asSentBtn = /** @type {HTMLElement|null} */ (box.querySelector('[data-email-as-sent]'));
            var btn = box.querySelector('[data-email-test]');
            var body = payload();
            body.set('to', toEl ? toEl.value.trim() : '');
            if (btn) btn.setAttribute('aria-busy', 'true');

            post(root.dataset.testUrl || '', body)
                .then(function (res) {
                    if (errEl) errEl.hidden = true;
                    if (res.ok) {
                        if (asSentBtn) asSentBtn.hidden = true;
                        asSent = null;
                        toast(res.data.message, 'success');
                        if (testBox) testBox.removeAttribute('open');
                        return;
                    }
                    asSent = res.data.asSent || null;
                    if (asSent && silent) {
                        show(asSent);
                        return;
                    }
                    if (errEl) {
                        errEl.textContent = res.data.error || root.dataset.failed || '';
                        errEl.hidden = false;
                    }
                    if (asSentBtn) asSentBtn.hidden = !asSent;
                })
                .catch(function () {
                    toast(root.dataset.failed || '', 'error');
                })
                .finally(function () {
                    if (btn) btn.removeAttribute('aria-busy');
                });
        }

        refresh();
    }

    function scan() {
        document.querySelectorAll('[data-email-editor]').forEach(function (el) {
            init(/** @type {HTMLElement} */ (el));
        });
    }

    /** @type {any} */ (window).FluteEmailEditor = { scan: scan };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
    document.addEventListener('htmx:afterSettle', scan);
})();
