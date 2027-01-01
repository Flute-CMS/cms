// @ts-check
/** Payment wizard, step "Provider": card pick, filters and polling while a module installs. Delegated, so one load survives shell swaps. */
(function (global) {
    'use strict';

    var doc = global.document;
    var root = doc.documentElement;
    if (root.hasAttribute('data-payment-provider-js')) {
        return;
    }
    root.setAttribute('data-payment-provider-js', '');

    var POLL_MS = 3000;
    var POLL_LIMIT = 60; // ~3 minutes, then say it is taking long

    /** @param {Element} picker */
    function form(picker) {
        return /** @type {HTMLFormElement|null} */ (picker.closest('form'));
    }

    /** @param {Element} picker */
    function sync(picker) {
        var f = form(picker);
        if (!f) {
            return;
        }
        var picked = /** @type {HTMLInputElement|null} */ (f.querySelector('input[name="provider"]:checked'));
        var submit = /** @type {HTMLButtonElement|null} */ (f.querySelector('.flute-wizard-footer [type=submit]'));
        var more = /** @type {HTMLAnchorElement|null} */ (f.querySelector('.flute-wizard-footer__end > a.flute-ui-button--ghost'));
        var busy = picker.hasAttribute('data-pay-install');
        if (submit) {
            // Installing: the primary shows the kit's busy spinner. Nothing picked stays clickable:
            // the step answers with a message on why it cannot go on.
            if (busy) {
                submit.setAttribute('aria-busy', 'true');
                submit.dataset.payBusy = '1';
            } else if (submit.dataset.payBusy) {
                submit.removeAttribute('aria-busy');
                delete submit.dataset.payBusy;
            }
            var label = submit.querySelector('span');
            if (label && picked && picked.dataset.cta) {
                if (!submit.dataset.label) {
                    submit.dataset.label = label.textContent || '';
                }
                label.textContent = picked.dataset.cta;
            } else if (label && submit.dataset.label) {
                label.textContent = submit.dataset.label;
            }
        }
        if (more) {
            var href = picked ? picked.dataset.more || '' : '';
            more.hidden = href === '';
            more.setAttribute('href', href || '#');
        }
        if (picked && picked.dataset.action) {
            f.setAttribute('action', picked.dataset.action);
        }
    }

    /** @param {Element} picker */
    function filter(picker) {
        var input = /** @type {HTMLInputElement|null} */ (picker.querySelector('[data-pay-search]'));
        var query = input ? input.value.trim().toLowerCase() : '';
        var chip = picker.querySelector('[data-pay-region].is-active');
        var region = chip ? chip.getAttribute('data-pay-region') || '' : '';
        var shown = 0;
        picker.querySelectorAll('[data-pay-group]').forEach(function (group) {
            var inGroup = 0;
            group.querySelectorAll('[data-pay-card]').forEach(function (card) {
                var regions = card.getAttribute('data-regions') || '';
                var match = (query === '' || (card.getAttribute('data-search') || '').indexOf(query) !== -1)
                    && (region === '' || regions === '' || (' ' + regions + ' ').indexOf(' ' + region + ' ') !== -1);
                card.toggleAttribute('hidden', !match);
                inGroup += match ? 1 : 0;
            });
            group.toggleAttribute('hidden', inGroup === 0);
            shown += inGroup;
        });
        var empty = picker.querySelector('[data-pay-empty]');
        if (empty) {
            empty.toggleAttribute('hidden', shown > 0);
        }
    }

    /** @param {string} url */
    function go(url) {
        // A plain same-origin link: the admin shell swaps it like any wizard link.
        var a = doc.createElement('a');
        a.href = url;
        a.hidden = true;
        (doc.getElementById('screen-container') || doc.body).appendChild(a);
        a.click();
        a.remove();
    }

    /**
     * @param {Element} picker
     * @param {string} reason
     */
    function fail(picker, reason) {
        var card = picker.querySelector('.pay-card.is-installing');
        var note = picker.querySelector('[data-pay-progress]');
        var template = picker.getAttribute('data-pay-failed') || ':reason';
        if (card) {
            card.classList.remove('is-installing');
            card.classList.add('is-failed');
            var spin = card.querySelector('.pay-card__spin');
            if (spin) {
                spin.remove();
            }
            var input = /** @type {HTMLInputElement|null} */ (card.querySelector('input[name="provider"]'));
            if (input) {
                input.dataset.cta = picker.getAttribute('data-pay-retry') || input.dataset.cta;
            }
        }
        if (note) {
            note.textContent = template.replace(':reason', reason);
            note.setAttribute('role', 'alert');
        }
        picker.removeAttribute('data-pay-install');
        sync(picker);
    }

    /** @param {Element} picker */
    function poll(picker) {
        if (picker.hasAttribute('data-pay-polling')) {
            return;
        }
        picker.setAttribute('data-pay-polling', '');
        var url = picker.getAttribute('data-pay-install') || '';
        var tries = 0;
        var tick = function () {
            if (!picker.isConnected) {
                return;
            }
            tries++;
            global.fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.text() : ''; })
                .then(function (html) {
                    var tpl = doc.createElement('template');
                    tpl.innerHTML = String(html);
                    var state = tpl.content.querySelector('[data-pay-install-state]');
                    var next = state ? state.getAttribute('data-next') || '' : '';
                    if (state && state.getAttribute('data-pay-install-state') === 'ready' && next !== '') {
                        go(next);
                        return;
                    }
                    if (state && state.getAttribute('data-pay-install-state') === 'failed') {
                        fail(picker, state.getAttribute('data-error') || '');
                        return;
                    }
                    if (tries >= POLL_LIMIT) {
                        var note = picker.querySelector('[data-pay-progress]');
                        if (note) {
                            note.textContent = picker.getAttribute('data-pay-slow') || note.textContent;
                        }
                        return;
                    }
                    global.setTimeout(tick, POLL_MS);
                })
                .catch(function () {
                    global.setTimeout(tick, POLL_MS * 2);
                });
        };
        tick();
    }

    function bind() {
        doc.querySelectorAll('[data-pay-picker]').forEach(function (picker) {
            sync(picker);
            if (picker.hasAttribute('data-pay-install')) {
                poll(picker);
            }
        });
    }

    bind();
    doc.addEventListener('DOMContentLoaded', bind);
    doc.body && doc.body.addEventListener('htmx:afterSwap', bind);
    doc.addEventListener('flute:wizard-step', bind);

    // While a module installs, the step must not post again (the admin
    // actions runtime listens on bubbling submit; this capture runs first).
    doc.addEventListener('submit', function (e) {
        var f = /** @type {Element} */ (e.target);
        var picker = f && f.querySelector ? f.querySelector('[data-pay-picker][data-pay-install]') : null;
        if (picker) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }
        // Nothing picked: the server's answer lands under a long card list, so say it at the top of the list.
        var list = f && f.querySelector ? f.querySelector('[data-pay-picker]') : null;
        if (list && !f.querySelector('input[name="provider"]:checked')) {
            e.preventDefault();
            e.stopImmediatePropagation();
            var required = list.querySelector('[data-pay-required]');
            if (required) {
                required.removeAttribute('hidden');
            }
            list.scrollIntoView({ block: 'start', behavior: global.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            var first = /** @type {HTMLInputElement|null} */ (list.querySelector('[data-pay-card]:not([hidden]) input[name="provider"]:not(:disabled)'));
            if (first) {
                first.focus({ preventScroll: true });
            }
        }
    }, true);

    /** @param {Element} picker */
    function clearRequired(picker) {
        var required = picker.querySelector('[data-pay-required]');
        if (required) {
            required.setAttribute('hidden', '');
        }
    }

    doc.addEventListener('change', function (e) {
        var t = /** @type {Element} */ (e.target);
        var picker = t.closest ? t.closest('[data-pay-picker]') : null;
        if (picker && t.matches('input[name="provider"]')) {
            clearRequired(picker);
            sync(picker);
        }
    });

    doc.addEventListener('input', function (e) {
        var t = /** @type {Element} */ (e.target);
        var picker = t.matches && t.matches('[data-pay-search]') ? t.closest('[data-pay-picker]') : null;
        if (picker) {
            clearRequired(picker);
            filter(picker);
        }
    });

    doc.addEventListener('click', function (e) {
        var reset = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('[data-pay-reset]');
        var resetPicker = reset ? reset.closest('[data-pay-picker]') : null;
        if (resetPicker) {
            var search = /** @type {HTMLInputElement|null} */ (resetPicker.querySelector('[data-pay-search]'));
            if (search) {
                search.value = '';
                search.focus();
            }
            resetPicker.querySelectorAll('[data-pay-region]').forEach(function (b) {
                var all = b.getAttribute('data-pay-region') === '';
                b.classList.toggle('is-active', all);
                b.setAttribute('aria-pressed', all ? 'true' : 'false');
            });
            filter(resetPicker);
            return;
        }
        var chip = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('[data-pay-region]');
        var picker = chip ? chip.closest('[data-pay-picker]') : null;
        if (!chip || !picker) {
            return;
        }
        picker.querySelectorAll('[data-pay-region]').forEach(function (b) {
            b.classList.toggle('is-active', b === chip);
            b.setAttribute('aria-pressed', b === chip ? 'true' : 'false');
        });
        clearRequired(picker);
        filter(picker);
    });

    /** @param {HTMLInputElement|null} input */
    function submitPick(input) {
        if (!input || input.disabled || !input.form) {
            return;
        }
        var picker = input.closest('[data-pay-picker]');
        if (picker && picker.hasAttribute('data-pay-install')) {
            return;
        }
        input.checked = true;
        if (picker) {
            sync(picker);
        }
        input.form.requestSubmit();
    }

    doc.addEventListener('dblclick', function (e) {
        var card = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('[data-pay-card]');
        submitPick(card ? /** @type {HTMLInputElement|null} */ (card.querySelector('input[name="provider"]')) : null);
    });

    doc.addEventListener('keydown', function (e) {
        var t = /** @type {HTMLInputElement} */ (e.target);
        if (e.key === 'Enter' && t.matches && t.matches('[data-pay-picker] input[name="provider"]')) {
            e.preventDefault();
            submitPick(t);
        }
        if (e.key === 'Enter' && t.matches && t.matches('[data-pay-search]')) {
            e.preventDefault(); // Enter in the search must not post the step
        }
    });
})(window);
