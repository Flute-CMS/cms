// @ts-check
/**
 * Forms of authored components (`<form data-lx-form="name">`): sent to the block's own address without a reload,
 * answers shown next to the fields. The server decides what the form holds; this only carries it.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteComponentForms) return;

    var ROUTE = '/_sections/form/';
    var TRAP = '_lx_trap';
    var FORM = 'form[data-lx-form]';
    var uid = 0;

    /** @type {Record<string, string> | null} */
    var texts = null;

    /** @param {string} key */
    function text(key) {
        if (!texts) {
            texts = {};
            var node = /** @type {HTMLTemplateElement | null} */ (doc.querySelector('template[data-lx-form-text]'));
            try {
                texts = node ? JSON.parse(node.content.textContent || '{}') : {};
            } catch (e) {
                texts = {};
            }
        }
        return (texts && texts[key]) || '';
    }

    function canvas() {
        return global.parent !== global && /[?&]studio=canvas\b/.test(global.location.search);
    }

    /** `page/<id>/<block>/<form>` or `zone/<key>/<block>/<form>`; null when the form sits outside a published block. */
    /** @param {HTMLFormElement} form */
    function address(form) {
        var block = form.closest('[data-fs-id]');
        var page = form.closest('[data-fs-page]');
        var zone = form.closest('[data-fs-zone]');
        var id = block && block.getAttribute('data-fs-id');
        var where = page ? 'page/' + page.getAttribute('data-fs-page') : zone ? 'zone/' + zone.getAttribute('data-fs-zone') : '';
        if (!id || !where || /\/$/.test(where)) return null;
        return ROUTE + where + '/' + encodeURIComponent(id) + '/' + encodeURIComponent(form.getAttribute('data-lx-form') || '');
    }

    /** @param {HTMLFormElement} form */
    function prepare(form) {
        // The browser's own bubbles would speak over the server's answers (and over the editor in the canvas).
        form.noValidate = true;
        if (form.hasAttribute('data-lx-form-on') || canvas()) return;
        form.setAttribute('data-lx-form-on', '');
        form.querySelectorAll('[data-lx-form-done], [data-lx-form-error]').forEach(function (el) {
            /** @type {HTMLElement} */ (el).hidden = true;
        });
        var trap = doc.createElement('input');
        trap.type = 'text';
        trap.name = TRAP;
        trap.tabIndex = -1;
        trap.autocomplete = 'off';
        trap.setAttribute('aria-hidden', 'true');
        trap.setAttribute('data-lx-form-trap', '');
        form.appendChild(trap);
    }

    /** @param {ParentNode} root */
    function init(root) {
        if (root instanceof HTMLFormElement && root.matches(FORM)) prepare(root);
        root.querySelectorAll(FORM).forEach(function (form) { prepare(/** @type {HTMLFormElement} */ (form)); });
    }

    /** @param {HTMLFormElement} form @param {string} name */
    function control(form, name) {
        return Array.prototype.filter.call(form.querySelectorAll('input, textarea, select'), function (el) {
            return el.getAttribute('name') === name;
        })[0] || null;
    }

    /** @param {Element} field */
    function clearField(field) {
        var id = field.getAttribute('data-lx-error-id');
        if (!id) return;
        var note = doc.getElementById(id);
        if (note) note.remove();
        field.removeAttribute('aria-invalid');
        field.removeAttribute('data-lx-error-id');
        var rest = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (one) { return one && one !== id; });
        if (rest.length) field.setAttribute('aria-describedby', rest.join(' '));
        else field.removeAttribute('aria-describedby');
    }

    /** @param {Element} field @param {string} message */
    function markField(field, message) {
        clearField(field);
        var note = doc.createElement('span');
        note.id = 'lx-form-error-' + (++uid);
        note.setAttribute('data-lx-field-error', '');
        note.textContent = message;
        var label = field.closest('label');
        (label && label.contains(field) ? label : field).after(note);
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('data-lx-error-id', note.id);
        field.setAttribute('aria-describedby', ((field.getAttribute('aria-describedby') || '') + ' ' + note.id).trim());
    }

    /** @param {HTMLFormElement} form @param {'done' | 'error' | 'check' | 'sending' | null} state @param {string} [message] */
    function show(form, state, message) {
        var done = form.querySelector('[data-lx-form-done]');
        var error = form.querySelector('[data-lx-form-error]');
        if (done) /** @type {HTMLElement} */ (done).hidden = state !== 'done';
        if (error) /** @type {HTMLElement} */ (error).hidden = state !== 'error';
        var own = state === 'done' ? done : state === 'error' ? error : null;
        var line = /** @type {HTMLElement | null} */ (form.querySelector('[data-lx-form-line]'));
        if (!state || own) {
            if (line) line.remove();
            if (state) form.setAttribute('data-lx-state', state);
            else form.removeAttribute('data-lx-state');
            return;
        }
        if (!line) {
            line = doc.createElement('p');
            line.setAttribute('data-lx-form-line', '');
            line.setAttribute('role', 'status');
            var submit = form.querySelector('[data-lx-submit]');
            if (submit && submit.parentNode) submit.parentNode.insertBefore(line, submit.nextSibling);
            else form.appendChild(line);
        }
        line.textContent = message || '';
        form.setAttribute('data-lx-state', state);
    }

    /** @param {HTMLFormElement} form @param {boolean} on */
    function busy(form, on) {
        form.toggleAttribute('data-lx-sending', on);
        // Busy is said by the button alone: on the form a theme would dim every field and add a second spinner.
        form.querySelectorAll('[data-lx-submit]').forEach(function (button) {
            /** @type {HTMLButtonElement} */ (button).disabled = on;
            button.setAttribute('aria-busy', String(on));
        });
    }

    function token() {
        if (typeof global.csrfToken === 'function') return global.csrfToken();
        var meta = doc.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    /**
     * @param {string} url @param {URLSearchParams} body @param {string} csrf @param {AbortSignal | undefined} signal
     * @return {Promise<Response>}
     */
    function post(url, body, csrf, signal) {
        return global.fetch(url, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            signal: signal,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
        });
    }

    /** @param {HTMLFormElement} form */
    function send(form) {
        var found = address(form);
        form.querySelectorAll('[aria-invalid="true"]').forEach(clearField);
        if (!found) {
            show(form, 'error', text('failed'));
            return;
        }
        var url = found;
        if (form.hasAttribute('data-lx-sending')) return;
        busy(form, true);
        show(form, 'sending', text('sending'));

        var body = new URLSearchParams();
        new FormData(form).forEach(function (value, key) {
            if (typeof value === 'string') body.append(key, value);
        });
        var signal = global.Flute && global.Flute.lifetime ? global.Flute.lifetime(form) : undefined;

        post(url, body, token(), signal)
            .then(function (response) {
                var fresh = response.status === 403 ? response.headers.get('X-CSRF-Token') : null;
                return fresh ? post(url, body, fresh, signal) : response;
            })
            .then(function (response) {
                var json = /json/.test(response.headers.get('Content-Type') || '');
                return (json ? response.json() : Promise.resolve({})).then(function (answer) {
                    return { status: response.status, answer: answer || {} };
                });
            })
            .then(function (result) {
                busy(form, false);
                var answer = result.answer;
                if (result.status === 200 && answer.ok) {
                    // a field named "reset" shadows the form's own method
                    HTMLFormElement.prototype.reset.call(form);
                    show(form, 'done', answer.message || text('done'));
                    return;
                }
                var errors = answer.errors && typeof answer.errors === 'object' ? answer.errors : null;
                /** @type {Element | null} */
                var first = null;
                if (errors) {
                    Object.keys(errors).forEach(function (name) {
                        var field = control(form, name);
                        if (!field) return;
                        markField(field, String(errors[name]));
                        first = first || field;
                    });
                }
                if (first) {
                    show(form, 'check', answer.message || '');
                    /** @type {HTMLElement} */ (first).focus();
                    return;
                }
                show(form, 'error', answer.message || text(result.status === 429 ? 'busy' : 'failed'));
            })
            .catch(function (error) {
                if (error && error.name === 'AbortError') return;
                busy(form, false);
                show(form, 'error', text('failed'));
            });
    }

    // Capture, so a boosted ancestor (htmx listens on the form itself) never posts the page as well.
    doc.addEventListener('submit', function (event) {
        var form = event.target instanceof HTMLFormElement && event.target.matches(FORM) ? event.target : null;
        if (!form) return;
        event.preventDefault();
        event.stopPropagation();
        if (canvas()) return;
        prepare(form);
        send(form);
    }, true);

    doc.addEventListener('input', function (event) {
        var field = event.target instanceof Element ? event.target : null;
        if (field && field.hasAttribute('data-lx-error-id') && field.closest(FORM)) clearField(field);
    });

    function start() {
        init(doc);
        new MutationObserver(function (records) {
            records.forEach(function (record) {
                record.addedNodes.forEach(function (node) {
                    if (node instanceof Element && (node.matches(FORM) || node.querySelector(FORM))) init(node);
                });
            });
        }).observe(doc.documentElement, { childList: true, subtree: true });
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start);
    else start();

    global.FluteComponentForms = { init: init, address: address };
})(window);
