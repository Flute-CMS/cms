// @ts-check
/** Admin tables runtime: reactive fields (data-flute-when show/hide, enable/disable) and data-flute-lock dimming. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /** Show/hide and enable/disable dependent fields (data-flute-when[-value]) on change, without a server round-trip. */
    /**
     * @param {Partial<ParentNode>|null|undefined} scope
     * @param {string|null} name
     */
    function controlValue(scope, name) {
        if (!name) {
            return '';
        }
        var selector = '[name="' + name + '"], [name="' + name + '[]"]';
        var els = /** @type {ArrayLike<HTMLInputElement>} */ ((scope && scope.querySelectorAll && scope.querySelectorAll(selector)) || []);
        if (!els.length) {
            els = /** @type {NodeListOf<HTMLInputElement>} */ (doc.querySelectorAll(selector));
        }
        if (!els.length) {
            return '';
        }
        // A switch renders <hidden value=0> + <checkbox value=1> under one
        // name — the checkbox (checked semantics) is authoritative, the hidden
        // twin must never win or when-groups keyed to switches see "0" forever.
        var fallback = null;
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            var type = (el.type || '').toLowerCase();
            if (type === 'checkbox') {
                // '0' (not '') when unchecked: still falsy for value-less
                // when-groups, but lets data-flute-when-value="0" target the
                // OFF state of a switch (e.g. ranks pack fields hide while
                // premier mode is on).
                return el.checked ? el.value || '1' : '0';
            }
            if (type === 'radio') {
                if (el.checked) {
                    return el.value == null ? '' : String(el.value);
                }
                if (fallback === null) {
                    fallback = '';
                }
                continue;
            }
            if (type === 'hidden' && els.length > 1) {
                continue;
            }
            fallback = el.value == null ? '' : String(el.value);
        }
        return fallback === null ? '' : fallback;
    }

    /** @param {Element} dep @param {ParentNode} form */
    function whenConditionMet(dep, form) {
        var name = dep.getAttribute('data-flute-when');
        if (!name) {
            return true;
        }
        var raw = dep.getAttribute('data-flute-when-value');
        if (raw == null || raw === '') {
            // Value-less: show while ANY of the named controls is truthy.
            return name.split(',').some(function (one) {
                var value = controlValue(form, one.trim());
                return value !== '' && value !== '0' && value !== 'false';
            });
        }
        var current = controlValue(form, name);
        return raw.split(',').map(function (s) {
            return s.trim();
        }).indexOf(current) !== -1;
    }

    /** @param {HTMLElement} dep */
    function whenEffectivelyOpen(dep) {
        if (dep.classList.contains('flute-when') && !dep.classList.contains('is-open')) {
            return false;
        }
        if (dep.hidden) {
            return false;
        }
        var p = dep.parentElement;
        while (p) {
            if (p.classList && p.classList.contains('flute-when') && !p.classList.contains('is-open')) {
                return false;
            }
            if (p.hidden) {
                return false;
            }
            p = p.parentElement;
        }
        return true;
    }

    /** @param {Element|null} node */
    function nearestWhen(node) {
        return node && node.closest ? node.closest('.flute-when') : null;
    }

    /** Control is owned by dep when its nearest .flute-when is exactly dep: nested when-groups belong to their own group. */
    /** @param {Element} node @param {Element} dep */
    function ownedByWhen(node, dep) {
        return nearestWhen(node) === dep;
    }

    /** @param {Element|null} ctrl @param {boolean} on */
    function setControlEnabled(ctrl, on) {
        if (!ctrl) return;
        if (on) {
            ctrl.removeAttribute('disabled');
            /** @type {HTMLInputElement} */ (ctrl).disabled = false;
        } else {
            /** @type {HTMLInputElement} */ (ctrl).disabled = true;
        }
    }

    /** Reveal/collapse a when-group. Durations come from motion tokens (0 under reduced motion); .is-closing keeps it rendered until the exit finishes. */
    /** @param {FluteWhenGroup} dep @param {boolean} show */
    function animateWhen(dep, show) {
        var prev = dep._whenAnim;
        var from = dep.getBoundingClientRect().height;
        var fromOpacity = prev ? parseFloat(global.getComputedStyle(dep).opacity) : show ? 0 : 1;
        if (prev) prev.cancel();
        dep._whenAnim = null;
        dep.classList.toggle('is-closing', !show);
        if (!show && !prev) from = dep.getBoundingClientRect().height;
        var root = global.getComputedStyle(doc.documentElement);
        var dur = parseFloat(root.getPropertyValue(show ? '--dur-3' : '--dur-2')) || 0;
        if (!dur || !dep.animate) {
            dep.classList.remove('is-closing');
            return;
        }
        if (show && !prev) from = 0;
        var to = show ? dep.getBoundingClientRect().height : 0;
        if (from === to && !prev) {
            dep.classList.remove('is-closing');
            return;
        }
        var anim = dep.animate(
            [
                { height: from + 'px', opacity: fromOpacity, overflow: 'clip' },
                { height: to + 'px', opacity: show ? 1 : 0, overflow: 'clip' }
            ],
            { duration: dur, easing: root.getPropertyValue(show ? '--ease-out' : '--ease-exit').trim() || 'ease-out' }
        );
        dep._whenAnim = anim;
        anim.onfinish = function () {
            if (dep._whenAnim !== anim) return;
            dep._whenAnim = null;
            dep.classList.remove('is-closing');
        };
    }

    /** @param {Partial<ParentNode>|null} [root] */
    function applyReactive(root) {
        var scope = /** @type {ParentNode & Partial<Element>} */ (root && root.querySelectorAll ? root : doc);
        /** @type {ArrayLike<FluteWhenGroup>} */
        var found = /** @type {NodeListOf<FluteWhenGroup>} */ (scope.querySelectorAll('[data-flute-when]'));
        if (scope.matches && scope.matches('[data-flute-when]')) {
            found = Array.prototype.slice.call(found).concat([scope]);
        }
        /** @type {FluteWhenGroup[]} */
        var deps = Array.prototype.slice.call(found);

        // Pass 1: open/close. Closed flute-when stay display:none (no flex gap residue).
        deps.forEach(function (dep) {
            try {
                var form = dep.closest('form') || scope;
                var show = whenConditionMet(dep, form);
                if (dep.classList.contains('flute-when')) {
                    var changed = dep.classList.contains('is-open') !== show;
                    dep.classList.toggle('is-open', show);
                    // hidden attr as belt-and-braces for a11y / layout engines
                    if (show) dep.removeAttribute('hidden');
                    else dep.setAttribute('hidden', '');
                    // First evaluation (page load, swap) snaps; later flips animate.
                    if (changed && dep.hasAttribute('data-when-ready')) animateWhen(dep, show);
                    dep.setAttribute('data-when-ready', '');
                } else {
                    dep.hidden = !show;
                }
            } catch (err) {
                if (global.console && global.console.warn) {
                    global.console.warn('applyReactive (open) failed for', dep, err);
                }
            }
        });

        deps.forEach(function (dep) {
            try {
                if (!dep.classList.contains('flute-when')) {
                    // banners / pills — no control enablement
                    return;
                }
                var effective = whenEffectivelyOpen(dep);
                var owned = dep.querySelector(':scope > .flute-when__inner') || dep.querySelector('.flute-when__inner');
                if (!owned) return;

                owned.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                    if (!ownedByWhen(ctrl, dep)) return;
                    setControlEnabled(ctrl, effective);
                });

                // Native Flute select (.flute-sel) + legacy .fs class if any remain.
                owned.querySelectorAll('.flute-sel, .fs').forEach(function (w) {
                    if (!ownedByWhen(w, dep)) return;
                    w.classList.toggle('fs--disabled', !effective);
                    w.classList.toggle('is-disabled', !effective);
                    /** @type {Element|null} */
                    var native = w.matches('select')
                        ? w
                        : w.querySelector('select') || (w.previousElementSibling && w.previousElementSibling.matches && w.previousElementSibling.matches('select') ? w.previousElementSibling : null);
                    // structure: select.native + div.flute-sel as next sibling
                    if (!native && w.classList.contains('flute-sel') && w.previousElementSibling) {
                        native = w.previousElementSibling.tagName === 'SELECT' ? w.previousElementSibling : null;
                    }
                    if (native) setControlEnabled(native, effective);
                    var trigger = /** @type {HTMLElement|null} */ (w.querySelector('.flute-sel__trigger, .fs__trigger'));
                    if (trigger) {
                        if (effective) {
                            trigger.removeAttribute('disabled');
                            trigger.setAttribute('aria-disabled', 'false');
                            if (trigger.getAttribute('role') === 'button') trigger.tabIndex = 0;
                        } else {
                            trigger.setAttribute('disabled', '');
                            trigger.setAttribute('aria-disabled', 'true');
                            if (trigger.getAttribute('role') === 'button') trigger.tabIndex = -1;
                        }
                    }
                    var sel = /** @type {FluteMountedSelect|null} */ (native || (w.querySelector && w.querySelector('select')));
                    if (sel && sel._fluteSel && typeof sel._fluteSel.setDisabled === 'function') {
                        sel._fluteSel.setDisabled(!effective);
                    }
                });
                /** @type {NodeListOf<FluteMountedSelect>} */ (owned.querySelectorAll('select[data-select]')).forEach(function (sel) {
                    if (!ownedByWhen(sel, dep)) return;
                    setControlEnabled(sel, effective);
                    if (sel._fluteSel && typeof sel._fluteSel.setDisabled === 'function') {
                        sel._fluteSel.setDisabled(!effective);
                    }
                });

                owned.querySelectorAll('.button-group').forEach(function (w) {
                    if (!ownedByWhen(w, dep)) return;
                    w.classList.toggle('button-group--disabled', !effective);
                });
            } catch (err) {
                if (global.console && global.console.warn) {
                    global.console.warn('applyReactive (disable) failed for', dep, err);
                }
            }
        });

        applyLocks(scope);
    }

    /** Dimmed dependent that stays visible and keeps its value, unlike a when-group which hides and disables the control. */
    /** @param {ParentNode & Partial<Element>} scope */
    function applyLocks(scope) {
        /** @type {ArrayLike<Element>} */
        var locks = scope.querySelectorAll('[data-flute-lock]');
        if (scope.matches && scope.matches('[data-flute-lock]')) {
            locks = Array.prototype.slice.call(locks).concat([scope]);
        }
        Array.prototype.forEach.call(locks, function (/** @type {Element} */ lock) {
            try {
                var name = /** @type {string} */ (lock.getAttribute('data-flute-lock'));
                var form = lock.closest('form') || scope;
                var raw = lock.getAttribute('data-flute-lock-value');
                var locked;
                if (raw == null || raw === '') {
                    locked = name.split(',').some(function (one) {
                        var value = controlValue(form, one.trim());
                        return value !== '' && value !== '0' && value !== 'false';
                    });
                } else {
                    var current = controlValue(form, name);
                    locked = raw.split(',').map(function (s) {
                        return s.trim();
                    }).indexOf(current) !== -1;
                }
                lock.classList.toggle('is-locked', locked);
                var hint = /** @type {HTMLElement|null} */ (lock.querySelector('.flute-lock__hint'));
                if (hint) {
                    hint.hidden = !locked;
                }
            } catch (err) {
                if (global.console && global.console.warn) {
                    global.console.warn('applyLocks failed for', lock, err);
                }
            }
        });
    }

    function initReactive() {
        // Custom selects fire change on the native <select>, so this one listener covers them.
        doc.addEventListener('change', function (e) {
            var t = /** @type {Element|null} */ (e.target);
            if (!t || !t.closest) {
                return;
            }
            var form = t.closest('form');
            var scope = form || doc;
            // Locks can be cross-form (a control in one settings section gates a
            // field in another), so re-evaluate the whole document when any exist.
            if (doc.querySelector('[data-flute-lock]')) {
                applyReactive(doc);
                return;
            }
            if (scope.querySelector && scope.querySelector('[data-flute-when]')) {
                applyReactive(scope);
            }
        });
    }

    ns.applyReactive = applyReactive;
    ns.initReactive = initReactive;
})(window);
