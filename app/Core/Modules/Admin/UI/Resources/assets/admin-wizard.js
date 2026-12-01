// @ts-check
/** Step behaviour for [data-wizard]: focus and tab title, compact stepper, inline required checks, Esc/Cancel guard, in-place step morph. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminWizard) {
        return;
    }
    global.FluteAdminWizard = true;

    var CONTROL = 'input:not([type=hidden]),select,textarea';
    /** @type {WeakMap<HTMLFormElement, string>} */
    var baseline = new WeakMap();
    /** @type {ResizeObserver|null} */
    var observer = null;
    var titlePrefix = '';

    /** @param {Element} el */
    function wizardOf(el) {
        return el.closest ? el.closest('[data-wizard]') : null;
    }

    /** @param {HTMLFormElement} form */
    function snapshot(form) {
        /** @type {string[]} */
        var out = [];
        new global.FormData(form).forEach(function (value, key) {
            if (key !== '_csrf_token' && key !== 'x-csrf-token' && typeof value === 'string') {
                out.push(key + '=' + value);
            }
        });
        return out.join('&');
    }

    /** @param {Element} wizard */
    function isDirty(wizard) {
        var forms = wizard.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) {
            var form = /** @type {HTMLFormElement} */ (forms[i]);
            if (baseline.has(form) && baseline.get(form) !== snapshot(form)) {
                return true;
            }
        }
        return false;
    }

    /** @param {Element} steps */
    function fit(steps) {
        var wizard = wizardOf(steps);
        if (!wizard) {
            return;
        }
        wizard.classList.remove('is-compact');
        if (steps.scrollWidth > steps.clientWidth + 1) {
            wizard.classList.add('is-compact');
        }
    }

    /** @param {Element} el */
    function isShown(el) {
        return !!(/** @type {HTMLElement} */ (el).offsetParent) && !el.closest('[hidden]');
    }

    /**
     * @param {HTMLFormElement} form
     * @param {Element} control
     * @param {string} message
     */
    function setError(form, control, message) {
        var name = control.getAttribute('name') || '';
        var slot = form.querySelector('[data-field-error="' + global.CSS.escape(name) + '"]');
        var root = control.closest('[data-field-root]');
        if (slot) {
            slot.textContent = message;
            /** @type {HTMLElement} */ (slot).hidden = message === '';
            message === '' ? slot.removeAttribute('data-has-error') : slot.setAttribute('data-has-error', 'true');
            message === '' ? slot.removeAttribute('data-visible') : slot.setAttribute('data-visible', '');
        }
        [control, root].forEach(function (el) {
            if (el) {
                message === '' ? el.removeAttribute('data-invalid') : el.setAttribute('data-invalid', 'true');
            }
        });
        message === '' ? control.removeAttribute('aria-invalid') : control.setAttribute('aria-invalid', 'true');
    }

    /** @param {Element} control */
    function isEmptyRequired(control) {
        var el = /** @type {HTMLInputElement} */ (control);
        return el.required && !el.disabled && isShown(el) && String(el.value || '').trim() === '';
    }

    /** @param {Element} el */
    function requiredText(el) {
        var wizard = wizardOf(el);
        return (wizard && wizard.getAttribute('data-wizard-required')) || 'Required';
    }

    /** @param {Element} wizard */
    function leave(wizard) {
        const cancel = /** @type {HTMLAnchorElement|null} */ (wizard.querySelector('[data-wizard-cancel]'));
        if (!cancel) {
            return;
        }
        var go = function () {
            baseline = new WeakMap();
            cancel.click();
        };
        var tables = /** @type {FluteAdminTablesApi|undefined} */ (global.FluteAdminTables);
        if (!isDirty(wizard) || !tables || typeof tables.confirm !== 'function') {
            go();
            return;
        }
        tables.confirm(wizard.getAttribute('data-wizard-leave') || '').then(function (/** @type {boolean} */ ok) {
            if (ok) {
                go();
            }
        });
    }

    /** @param {ParentNode} root */
    function init(root) {
        var wizards = root.querySelectorAll('[data-wizard]');
        for (var i = 0; i < wizards.length; i++) {
            var wizard = wizards[i];
            if (wizard.hasAttribute('data-wizard-ready')) {
                continue;
            }
            wizard.setAttribute('data-wizard-ready', '');

            var forms = wizard.querySelectorAll('form');
            for (var f = 0; f < forms.length; f++) {
                var form = /** @type {HTMLFormElement} */ (forms[f]);
                form.noValidate = true;
                baseline.set(form, snapshot(form));
            }

            var title = titlePrefix !== '' && doc.title.indexOf(titlePrefix) === 0
                ? doc.title.slice(titlePrefix.length)
                : doc.title;
            var counter = wizard.getAttribute('data-wizard-counter') || '';
            titlePrefix = counter !== '' ? counter + ' — ' : '';
            doc.title = titlePrefix + title;

            var steps = wizard.querySelector('.flute-wizard__steps');
            if (steps) {
                fit(steps);
                if (observer) {
                    observer.observe(steps);
                }
            }

            var heading = /** @type {HTMLElement|null} */ (wizard.querySelector('[data-wizard-heading]'));
            var active = doc.activeElement;
            if (heading && (!active || active === doc.body || !wizard.contains(active))) {
                heading.focus({ preventScroll: true });
            }
        }
    }

    // Step change in place: the same wizard morphs; header, stepper and footer stay mounted and only the step content slides (forward/back) as the height eases.

    /** @param {string} name */
    function token(name) {
        return global.getComputedStyle(doc.documentElement).getPropertyValue(name).trim();
    }

    /** @param {string} name */
    function ms(name) {
        var value = token(name);
        var n = parseFloat(value);
        if (!isFinite(n)) {
            return 0;
        }
        return value.indexOf('ms') !== -1 ? n : n * 1000;
    }

    /** @param {Element} wizard */
    function stepIndex(wizard) {
        var steps = wizard.querySelectorAll('.flute-wizard__step');
        for (var i = 0; i < steps.length; i++) {
            if (steps[i].classList.contains('is-current')) {
                return i;
            }
        }
        return steps.length;
    }

    /** @param {Element} body */
    function pieces(body) {
        /** @type {HTMLElement[]} */
        var out = [];
        Array.prototype.forEach.call(body.children, function (/** @type {HTMLElement} */ child) {
            if (child.classList.contains('flute-wizard__ghost')) {
                return;
            }
            if (child.nodeName === 'FORM') {
                Array.prototype.forEach.call(child.children, function (/** @type {HTMLElement} */ part) {
                    if (!part.classList.contains('flute-wizard-footer')) {
                        out.push(part);
                    }
                });
            } else {
                out.push(child);
            }
        });
        return out;
    }

    /**
     * @param {Element} wizard the mounted wizard
     * @param {Element} next the same wizard from the response
     */
    function morph(wizard, next) {
        var forward = stepIndex(next) >= stepIndex(wizard);
        var shift = (forward ? 1 : -1) * 24;

        wizard.className = next.className;
        ['data-wizard-counter', 'data-wizard-required', 'data-wizard-leave'].forEach(function (attr) {
            wizard.setAttribute(attr, next.getAttribute(attr) || '');
        });
        var head = wizard.querySelector('.flute-wizard__head');
        var nextHead = next.querySelector('.flute-wizard__head');
        var top = head && head.querySelector('.flute-wizard__top');
        var nextTop = nextHead && nextHead.querySelector('.flute-wizard__top');
        if (top && nextTop) {
            top.replaceWith(doc.importNode(nextTop, true));
        }
        var steps = head ? head.querySelectorAll('.flute-wizard__step') : [];
        var nextSteps = nextHead ? nextHead.querySelectorAll('.flute-wizard__step') : [];
        if (head && nextHead && steps.length === nextSteps.length) {
            Array.prototype.forEach.call(steps, function (/** @type {Element} */ li, /** @type {number} */ i) {
                li.className = nextSteps[i].className;
                nextSteps[i].hasAttribute('aria-current')
                    ? li.setAttribute('aria-current', 'step')
                    : li.removeAttribute('aria-current');
                li.innerHTML = nextSteps[i].innerHTML;
            });
            var counter = head.querySelector('.flute-wizard__counter');
            var nextCounter = nextHead.querySelector('.flute-wizard__counter');
            if (counter && nextCounter) {
                counter.innerHTML = nextCounter.innerHTML;
            }
        } else if (head && nextHead) {
            head.replaceWith(doc.importNode(nextHead, true));
        }

        const body = /** @type {HTMLElement|null} */ (wizard.querySelector('.flute-wizard__body'));
        var nextBody = next.querySelector('.flute-wizard__body');
        if (!body || !nextBody) {
            return;
        }
        var from = body.getBoundingClientRect().height;
        var ghost = doc.createElement('div');
        ghost.className = 'flute-wizard__ghost';
        ghost.setAttribute('aria-hidden', 'true');
        ghost.inert = true;
        while (body.firstChild) {
            ghost.appendChild(body.firstChild);
        }
        ghost.querySelectorAll('.flute-wizard-footer').forEach(function (footer) {
            footer.remove();
        });
        Array.prototype.forEach.call(Array.prototype.slice.call(nextBody.childNodes), function (/** @type {Node} */ node) {
            body.appendChild(doc.importNode(node, true));
        });
        // innerHTML-style insertion does not run scripts: load the step's own
        // (idempotent, self-guarded) scripts once.
        body.querySelectorAll('script[src]').forEach(function (old) {
            var src = old.getAttribute('src') || '';
            if (!doc.querySelector('script[src="' + src + '"][data-wizard-loaded]')) {
                var script = doc.createElement('script');
                script.src = src;
                script.setAttribute('data-wizard-loaded', '');
                doc.head.appendChild(script);
            }
            old.remove();
        });

        var tables = /** @type {FluteAdminTablesApi|undefined} */ (global.FluteAdminTables);
        if (tables && typeof tables.enhance === 'function') {
            tables.enhance(body);
        }
        var htmx = /** @type {any} */ (global).htmx;
        if (htmx && typeof htmx.process === 'function') {
            htmx.process(body);
        }
        wizard.removeAttribute('data-wizard-ready');

        var duration = ms('--dur-3');
        var ease = token('--ease-in-out') || 'ease-in-out';
        var finish = function () {
            ghost.remove();
            body.style.height = '';
            body.classList.remove('is-morphing');
            init(wizard.parentElement || doc);
            doc.dispatchEvent(new CustomEvent('flute:wizard-step', { detail: { wizard: wizard } }));
        };
        if (duration <= 0 || typeof body.animate !== 'function') {
            finish();
            return;
        }

        body.appendChild(ghost);
        var to = body.getBoundingClientRect().height;
        body.classList.add('is-morphing');
        body.animate([{ height: from + 'px' }, { height: to + 'px' }], { duration: duration, easing: ease });
        ghost.animate(
            [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(' + -shift + 'px)' }],
            { duration: duration * 0.55, easing: ease, fill: 'forwards' },
        );
        pieces(body).forEach(function (piece) {
            piece.animate(
                [{ opacity: 0, transform: 'translateX(' + shift + 'px)' }, { opacity: 1, transform: 'none' }],
                { duration: duration * 0.85, easing: ease, delay: duration * 0.25, fill: 'backwards' },
            );
        });
        global.setTimeout(finish, duration * 1.15 + 20);
        var rect = wizard.getBoundingClientRect();
        if (rect.top < 0) {
            wizard.scrollIntoView({ block: 'start' });
        }
    }

    function initMorph() {
        doc.body.addEventListener('htmx:beforeSwap', function (e) {
            var detail = /** @type {any} */ (e).detail || {};
            var target = /** @type {Element|null} */ (detail.target || e.target);
            var xhr = detail.xhr;
            if (!target || target.id !== 'screen-container' || !xhr || !detail.shouldSwap) {
                return;
            }
            var wizard = target.querySelector('[data-wizard][data-flute-component]');
            if (!wizard) {
                return;
            }
            var parsed = new global.DOMParser().parseFromString(String(xhr.responseText || ''), 'text/html');
            var id = wizard.getAttribute('data-flute-component') || '';
            var next = parsed.querySelector('[data-wizard][data-flute-component="' + global.CSS.escape(id) + '"]');
            if (!next) {
                return;
            }
            detail.shouldSwap = false;
            var title = parsed.querySelector('[data-shell-title]');
            if (title) {
                doc.title = title.getAttribute('data-shell-title') || doc.title;
                titlePrefix = '';
            }
            if (detail.boosted && detail.pathInfo && detail.pathInfo.responsePath) {
                global.history.pushState({ fluteShellNav: true }, '', detail.pathInfo.responsePath);
            }
            morph(wizard, next);
        });
    }

    function boot() {
        if (typeof global.ResizeObserver === 'function') {
            observer = new global.ResizeObserver(function (entries) {
                entries.forEach(function (entry) {
                    fit(entry.target);
                });
            });
        }

        init(doc);
        initMorph();
        doc.body.addEventListener('htmx:afterSwap', function (e) {
            var target = /** @type {Element|null} */ (e.target);
            if (target && target.id === 'screen-container') {
                init(target);
            }
        });

        doc.addEventListener('submit', function (e) {
            var form = /** @type {HTMLFormElement} */ (e.target);
            if (!form || form.nodeName !== 'FORM' || !wizardOf(form)) {
                return;
            }
            var missing = Array.prototype.filter.call(form.querySelectorAll(CONTROL), isEmptyRequired);
            if (missing.length === 0) {
                return;
            }
            e.preventDefault();
            e.stopImmediatePropagation();
            form.setAttribute('data-wizard-checked', '');
            missing.forEach(function (/** @type {Element} */ control) {
                setError(form, control, requiredText(form));
            });
            /** @type {HTMLElement} */ (missing[0]).focus();
        }, true);

        doc.addEventListener('focusout', function (e) {
            var control = /** @type {Element} */ (e.target);
            var form = control && control.closest ? /** @type {HTMLFormElement|null} */ (control.closest('form')) : null;
            var shownError = form && wizardOf(form)
                && (form.hasAttribute('data-wizard-checked') || form.querySelector('[aria-invalid="true"]'));
            if (form && shownError && control.matches(CONTROL) && isEmptyRequired(control)) {
                setError(form, control, requiredText(form));
            }
        });

        doc.addEventListener('input', function (e) {
            var control = /** @type {Element} */ (e.target);
            var form = control && control.closest ? /** @type {HTMLFormElement|null} */ (control.closest('form')) : null;
            if (form && wizardOf(form) && control.getAttribute('aria-invalid') === 'true') {
                setError(form, control, '');
            }
        });

        doc.addEventListener('click', function (e) {
            var link = e.target && /** @type {Element} */ (e.target).closest
                ? /** @type {Element} */ (e.target).closest('[data-wizard-cancel]')
                : null;
            var wizard = link ? wizardOf(link) : null;
            if (!wizard || !isDirty(wizard)) {
                return;
            }
            e.preventDefault();
            e.stopImmediatePropagation();
            leave(wizard);
        }, true);

        doc.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape' || e.defaultPrevented || e.isComposing) {
                return;
            }
            var wizard = doc.querySelector('[data-wizard]');
            var target = /** @type {Element} */ (e.target);
            if (!wizard || doc.querySelector('.flute-admin-overlay.is-open, .flute-confirm.is-open')
                || (target && target.closest
                    && target.closest('[aria-expanded="true"], [role="listbox"], [role="menu"], [role="dialog"], dialog'))) {
                return;
            }
            try {
                if (doc.querySelector(':popover-open')) {
                    return;
                }
            } catch (_) {
                // no Popover API: nothing can be open
            }
            e.preventDefault();
            leave(wizard);
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})(window);
