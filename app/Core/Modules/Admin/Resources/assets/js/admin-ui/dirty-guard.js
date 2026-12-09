// @ts-check
/**
 * Tracks unsaved changes in `[data-flute-form][data-dirty-guard]` forms; warns before navigating away or closing a surface.
 * Exposed on `window.FluteAdminUI.dirty`.
 */
(function (global) {
    'use strict';

    var ns = (global.FluteAdminUI = global.FluteAdminUI || {});

    var GUARD_SELECTOR = '[data-flute-form][data-dirty-guard]';
    /** @param {string} key @param {string} fallback */
    function text(key, fallback) {
        var l10n = /** @type {any} */ (global).FluteAdminL10n;
        return (l10n && l10n[key]) || fallback;
    }
    function confirmMessage() {
        return text('unsaved_leave', 'You have unsaved changes. Discard them and leave?');
    }

    // form element -> baseline serialized string
    var baselines = new WeakMap();
    // form element -> baseline pairs (per-field diff for the changed markers)
    var basePairs = new WeakMap();
    // form element -> the field wrappers it had at baseline; a field added since is marked `added`
    /** @type {WeakMap<HTMLFormElement, Set<Element>>} */
    var baseFields = new WeakMap();
    // form element -> bound input handler (so we don't double-bind)
    var bound = new WeakMap();

    /**
     * @param {HTMLFormElement} form
     * @returns {string[]}
     */
    function pairsOf(form) {
        var pairs = [];
        var fields = form.querySelectorAll('[data-field], [name]');
        for (var i = 0; i < fields.length; i++) {
            var el = /** @type {HTMLInputElement} */ (fields[i]);
            var name =
                el.getAttribute('data-field') || el.getAttribute('name');
            if (!name) continue;
            // A field a condition keeps hidden is disabled until shown: counted either way, or showing it would read as an edit.
            if (el.disabled && !el.closest('.flute-when')) continue;
            // A blank no-JS spare row is dropped once the repeater enhances, often after the baseline: it is never data.
            if (el.closest('[data-repeater-spare]')) continue;

            var type = (el.type || '').toLowerCase();
            var value;
            if (type === 'checkbox' || type === 'radio') {
                if (!el.checked) continue;
                value = el.value == null ? 'on' : el.value;
            } else if (el.tagName === 'SELECT' && el.multiple) {
                var sel = [];
                var opts = /** @type {HTMLSelectElement} */ (fields[i]).options;
                for (var j = 0; j < opts.length; j++) {
                    if (opts[j].selected) sel.push(opts[j].value);
                }
                value = sel.join(',');
            } else {
                value = el.value == null ? '' : String(el.value);
            }
            pairs.push(name + '=' + value);
        }
        return pairs.sort();
    }

    /**
     * @param {HTMLFormElement} form
     * @returns {string}
     */
    function serialize(form) {
        return pairsOf(form).join('&');
    }

    /**
     * `roles[0][key]` and `roles[]` belong to the field `roles`.
     * @param {string} name
     */
    function fieldKey(name) {
        var i = name.indexOf('[');
        return i > 0 ? name.slice(0, i) : name;
    }

    /**
     * @param {string[]} pairs
     * @returns {Object<string, string>} field key -> its pairs joined
     */
    function byField(pairs) {
        /** @type {Object<string, string>} */
        var out = {};
        pairs.forEach(function (pair) {
            var key = fieldKey(pair.slice(0, pair.indexOf('=')));
            out[key] = out[key] === undefined ? pair : out[key] + '&' + pair;
        });
        return out;
    }

    /**
     * @param {HTMLFormElement} form
     * @returns {string[]}
     */
    function changed(form) {
        if (!basePairs.has(form)) return [];
        var before = byField(basePairs.get(form) || []);
        var now = byField(pairsOf(form));
        /** @type {string[]} */
        var out = [];
        Object.keys(before).concat(Object.keys(now)).forEach(function (key) {
            if (before[key] !== now[key] && out.indexOf(key) === -1) out.push(key);
        });
        return out;
    }

    /**
     * @param {HTMLFormElement} form
     * @param {string[]} keys
     */
    function mark(form, keys) {
        var wrappers = form.querySelectorAll('.flute-field[data-field]');
        var known = baseFields.get(form);
        for (var i = 0; i < wrappers.length; i++) {
            var key = fieldKey(wrappers[i].getAttribute('data-field') || '');
            if (keys.indexOf(key) !== -1) {
                wrappers[i].setAttribute('data-changed', known && !known.has(wrappers[i]) ? 'added' : '');
            } else {
                wrappers[i].removeAttribute('data-changed');
            }
        }
    }

    /**
     * Current values become the clean state; the server snapshot is ignored, since its hash never equals the client serialization.
     * @param {HTMLFormElement} form
     * @param {string=} snapshot
     */
    function baseline(form, snapshot) {
        void snapshot;
        var pairs = pairsOf(form);
        basePairs.set(form, pairs);
        baselines.set(form, pairs.join('&'));
        baseFields.set(form, new Set(form.querySelectorAll('.flute-field[data-field]')));
        form.removeAttribute('data-dirty');
        mark(form, []);
    }

    /**
     * @param {HTMLFormElement} form
     * @returns {boolean}
     */
    function isDirty(form) {
        if (!baselines.has(form)) return false;
        return serialize(form) !== baselines.get(form);
    }

    /**
     * @param {HTMLFormElement} form
     */
    function refresh(form) {
        var keys = changed(form);
        mark(form, keys);
        if (keys.length > 0) {
            form.setAttribute('data-dirty', 'true');
        } else {
            form.removeAttribute('data-dirty');
        }
    }

    /**
     * @returns {HTMLFormElement[]}
     */
    function guardedForms() {
        return Array.prototype.slice.call(
            document.querySelectorAll(GUARD_SELECTOR)
        );
    }

    /**
     * @returns {boolean} true if any guarded form is dirty
     */
    function anyDirty() {
        return guardedForms().some(isDirty);
    }

    /**
     * Snapshot + bind listeners for any not-yet-initialized guarded form.
     * Idempotent: safe to call after every htmx swap.
     */
    function init() {
        guardedForms().forEach(function (form) {
            if (bound.has(form)) {
                // Already wired; ensure it has a baseline (re-init after swap).
                if (!baselines.has(form)) baseline(form);
                return;
            }
            baseline(form);
            var handler = function () {
                refresh(form);
            };
            form.addEventListener('input', handler);
            form.addEventListener('change', handler);
            bound.set(form, handler);
            settleBaseline(form);
        });
    }

    /**
     * Re-takes the baseline once enhanced controls settle, but only while the user has not edited, so real edits survive.
     * @param {HTMLFormElement} form
     */
    function settleBaseline(form) {
        var touched = false;
        var markTouched = function () {
            touched = true;
        };

        form.addEventListener('pointerdown', markTouched, true);
        form.addEventListener('keydown', markTouched, true);
        form.addEventListener('focusin', markTouched, true);

        var rebase = function () {
            if (touched) return;
            baseline(form);
        };

        global.requestAnimationFrame(rebase);
        global.setTimeout(rebase, 600);
        global.setTimeout(function () {
            rebase();
            form.removeEventListener('pointerdown', markTouched, true);
            form.removeEventListener('keydown', markTouched, true);
            form.removeEventListener('focusin', markTouched, true);
        }, 1500);
    }

    /**
     * @param {{id?: string, snapshot?: string}} payload
     */
    function clean(payload) {
        if (!payload || !payload.id) return;
        var form = document.querySelector(
            '[data-flute-form="' + payload.id.replace(/["\\]/g, '\\$&') + '"]'
        );
        if (form) baseline(/** @type {HTMLFormElement} */ (form), payload.snapshot);
    }

    /**
     * @returns {boolean} true if the user may proceed
     */
    function confirmLeave() {
        if (!anyDirty()) return true;
        return global.confirm(confirmMessage());
    }

    /**
     * @param {HTMLElement} container
     * @returns {boolean} true if a guarded dirty form lives inside `container`
     */
    function anyDirtyIn(container) {
        if (!container) return false;
        return guardedForms().some(function (f) {
            return (f === container || container.contains(f)) && isDirty(f);
        });
    }

    /**
     * On confirm, re-baselines the container's forms so closing does not re-prompt.
     * @param {HTMLElement} container
     * @returns {boolean}
     */
    function confirmLeaveIn(container) {
        if (!anyDirtyIn(container)) return true;
        var ok = global.confirm(confirmMessage());
        if (ok) {
            guardedForms().forEach(function (f) {
                if (f === container || container.contains(f)) {
                    baseline(f);
                }
            });
        }
        return ok;
    }

    global.addEventListener('beforeunload', function (evt) {
        if (anyDirty()) {
            evt.preventDefault();
            evt.returnValue = '';
            return '';
        }
    });

    // In the capture phase: a refused request must not reach the listeners that show loading, nothing would end it.
    // Only a request that navigates or swaps over a dirty form asks; the form's own submits, polls and lazy blocks pass.
    document.addEventListener('htmx:beforeRequest', function (evt) {
        var detail = /** @type {AdminHtmxDetail} */ (/** @type {CustomEvent} */ (evt).detail || {});
        const elt = detail.elt;
        if (!elt) return;

        var target = detail.target;
        var dirtyForms = guardedForms().filter(isDirty);
        var replacesDirty = dirtyForms.some(function (f) {
            return !!target && (target === f || target.contains(f));
        });
        if (dirtyForms.length === 0 || (!detail.boosted && !replacesDirty)) return;

        var insideDirty = dirtyForms.some(function (f) {
            return f === elt || f.contains(elt);
        });
        if (insideDirty) return; // the form's own request — allow.

        // The admin's own dialog is async: stop this request and click the same element again once the user agrees.
        var tables = /** @type {{ confirm?: FluteAdminTablesNs['fluteConfirm'] } | undefined} */ (
            /** @type {any} */ (global).FluteAdminTables
        );
        if (tables && tables.confirm && elt instanceof HTMLElement && elt.matches('a, button')) {
            evt.preventDefault();
            evt.stopImmediatePropagation();
            tables.confirm(
                text('unsaved_lost', confirmMessage()),
                text('unsaved_discard', 'Leave without saving'),
                null,
                text('unsaved_title', 'Unsaved changes'),
                text('unsaved_stay', 'Stay'),
            ).then(function (ok) {
                if (!ok) return;
                dirtyForms.forEach(function (f) {
                    baseline(f);
                });
                elt.click();
            });
            return;
        }

        if (!global.confirm(confirmMessage())) {
            evt.preventDefault();
            evt.stopImmediatePropagation();
        } else {
            // User chose to discard: clear baselines so we don't re-prompt.
            dirtyForms.forEach(function (f) {
                baseline(f);
            });
        }
    }, true);

    ns.dirty = {
        init: init,
        clean: clean,
        isDirty: isDirty,
        changed: changed,
        anyDirty: anyDirty,
        confirmLeave: confirmLeave,
        anyDirtyIn: anyDirtyIn,
        confirmLeaveIn: confirmLeaveIn,
        baseline: baseline,
    };
})(window);
