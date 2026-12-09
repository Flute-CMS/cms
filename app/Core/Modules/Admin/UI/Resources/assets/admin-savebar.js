// @ts-check
/**
 * Unsaved-changes bar for admin runtime forms: one quiet strip with Save and Reset for dirty forms.
 * Forms inside a modal or drawer keep their own footer Save; ⌘S submits that form.
 * Labels come from [data-flute-savebar-i18n]; no innerHTML.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminSavebar) {
        return;
    }

    var OVERLAY = '#flute-admin-overlay, .flute-surface[role="dialog"]';
    var isMac = /Mac|iP(hone|ad|od)/.test(global.navigator.platform || global.navigator.userAgent || '');

    /** @type {HTMLElement|null} */
    var bar = null;
    /** @type {HTMLElement|null} */
    var statusText = null;
    /** @type {HTMLElement|null} */
    var countBtn = null;
    /** @type {HTMLButtonElement|null} */
    var saveBtn = null;
    /** @type {HTMLButtonElement|null} */
    var resetBtn = null;
    /** @type {number|undefined} */
    var busyTimer;

    /** @param {string} key @param {string} fallback */
    function i18n(key, fallback) {
        var src = doc.querySelector('[data-flute-savebar-i18n]');
        return (src && src.getAttribute('data-' + key)) || fallback;
    }

    /**
     * @template {keyof HTMLElementTagNameMap} K
     * @param {K} tag @param {string} [className] @param {string|null} [text]
     * @returns {HTMLElementTagNameMap[K]}
     */
    function el(tag, className, text) {
        var node = doc.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text != null) {
            node.textContent = text;
        }
        return node;
    }

    /** Plural forms (one|few|many, or one|other) picked by the page language. @param {number} n @param {string} forms */
    function plural(n, forms) {
        var list = String(forms).split('|');
        var cat = 'other';
        try {
            cat = new Intl.PluralRules(doc.documentElement.lang || 'en').select(n);
        } catch (e) {
            cat = n === 1 ? 'one' : 'other';
        }
        var index = cat === 'one' ? 0 : (cat === 'few' ? 1 : list.length - 1);
        return n + ' ' + (list[index] || list[list.length - 1]);
    }

    /** @param {Element} node */
    function inOverlay(node) {
        return !!node.closest(OVERLAY);
    }

    /** @returns {HTMLFormElement[]} */
    function allDirty() {
        return Array.prototype.filter.call(
            doc.querySelectorAll('[data-flute-form][data-dirty-guard][data-dirty="true"]'),
            function (form) { return form.isConnected; }
        );
    }

    function editedForms() {
        return allDirty().filter(function (form) { return !inOverlay(form); });
    }

    /** Edited page forms, plus a page form for a new record: its Save must be reachable before the first keystroke. */
    function dirtyForms() {
        var forms = editedForms();
        Array.prototype.forEach.call(doc.querySelectorAll('[data-flute-form][data-creating]'), function (/** @type {HTMLFormElement} */ form) {
            if (form.isConnected && !inOverlay(form) && forms.indexOf(form) === -1) {
                forms.push(form);
            }
        });
        return forms;
    }

    function openOverlay() {
        var nodes = doc.querySelectorAll(OVERLAY);
        for (var i = 0; i < nodes.length; i++) {
            var node = /** @type {HTMLElement} */ (nodes[i]);
            if (!node.hidden && node.getAttribute('aria-hidden') !== 'true' && node.getClientRects().length > 0
                && node.querySelector('[data-flute-form]')) {
                return node;
            }
        }
        return null;
    }

    /** @param {HTMLFormElement[]} forms */
    function changedFields(forms) {
        /** @type {HTMLElement[]} */
        var out = [];
        forms.forEach(function (form) {
            Array.prototype.forEach.call(form.querySelectorAll('.flute-field[data-changed]'), function (/** @type {HTMLElement} */ f) {
                out.push(f);
            });
        });
        return out;
    }

    /** @param {HTMLFormElement[]} forms */
    function submit(forms) {
        forms.forEach(function (form) {
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            }
        });
    }

    function save() {
        var forms = dirtyForms();
        if (!forms.length) {
            return;
        }
        if (saveBtn) {
            saveBtn.setAttribute('aria-busy', 'true');
            global.clearTimeout(busyTimer);
            // The answer (clean or errors) clears it; this is only the net.
            busyTimer = global.setTimeout(unbusy, 6000);
        }
        submit(forms);
    }

    /** The save came back with field errors: the strip says how many, the fields themselves are already marked. @param {number} n */
    function flagInvalid(n) {
        var text = bar && bar.querySelector('.flute-savebar__text');
        if (!bar || !text) {
            return;
        }
        bar.classList.toggle('is-invalid', n > 0);
        /** @type {HTMLElement} */ (text).hidden = n === 0 && editedForms().length === 0;
        text.textContent = n > 0
            ? i18n('fix', 'Fix') + ' ' + plural(n, i18n('fields', 'field|fields'))
            : i18n('message', 'Unsaved changes');
    }

    function unbusy() {
        global.clearTimeout(busyTimer);
        if (saveBtn) {
            saveBtn.removeAttribute('aria-busy');
        }
    }

    function reset() {
        editedForms().forEach(function (form) {
            // Native reset first, so the rendered values come back instantly…
            form.reset();
            form.querySelectorAll('select').forEach(function (select) {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
            form.dispatchEvent(new Event('input', { bubbles: true }));
            form.dispatchEvent(new Event('change', { bubbles: true }));
            // …then re-render the fragment: reset() cannot fully restore enhanced
            // controls (datepicker, custom select, media).
            var componentId = form.getAttribute('data-flute-component');
            var tables = /** @type {FluteAdminTablesApi|undefined} */ (global.FluteAdminTables);
            if (componentId && tables && typeof tables.reloadComponent === 'function') {
                form.removeAttribute('data-dirty');
                tables.reloadComponent(componentId);
            }
        });
        sync();
    }

    function ensureBar() {
        if (bar && bar.isConnected) {
            return bar;
        }

        // Zero-height sticky anchor at the end of the shell's scroller: the
        // strip docks to the content column, not the viewport, and clears the
        // profiler bar (the shell height already excludes it).
        bar = el('div', 'flute-savebar flute-ui');
        bar.setAttribute('role', 'region');
        bar.setAttribute('aria-label', i18n('message', 'Unsaved changes'));
        bar.inert = true;

        var strip = el('div', 'flute-savebar__strip');
        var inner = el('div', 'flute-savebar__inner');

        var status = el('p', 'flute-savebar__status');
        status.setAttribute('aria-live', 'polite');
        statusText = el('span', 'flute-savebar__text', i18n('message', 'Unsaved changes'));
        status.appendChild(statusText);
        countBtn = el('button', 'flute-savebar__count');
        /** @type {HTMLButtonElement} */ (countBtn).type = 'button';
        countBtn.addEventListener('click', function () {
            var first = changedFields(dirtyForms())[0];
            if (!first) {
                return;
            }
            first.scrollIntoView({ block: 'center', behavior: 'smooth' });
            var control = /** @type {HTMLElement|null} */ (first.querySelector('input:not([type=hidden]), select, textarea, [tabindex]'));
            if (control) {
                control.focus({ preventScroll: true });
            }
        });
        status.appendChild(countBtn);

        // .flute-ui-page scopes the kit button styles (ui/_core.scss).
        var actions = el('div', 'flute-savebar__actions flute-ui-page');
        resetBtn = el('button', 'flute-ui-button flute-ui-button--ghost flute-ui-button--small', i18n('reset', 'Reset'));
        resetBtn.type = 'button';
        resetBtn.setAttribute('data-tooltip', 'Esc');
        resetBtn.setAttribute('aria-keyshortcuts', 'Escape');
        resetBtn.addEventListener('click', reset);

        saveBtn = el('button', 'flute-ui-button flute-ui-button--primary flute-ui-button--small');
        // In an element, not a bare text node: the busy spinner hides the button's children.
        saveBtn.appendChild(el('span', 'flute-ui-button__label', i18n('save', 'Save')));
        saveBtn.type = 'button';
        saveBtn.setAttribute('data-tooltip', isMac ? '⌘S' : 'Ctrl+S');
        saveBtn.setAttribute('aria-keyshortcuts', isMac ? 'Meta+S' : 'Control+S');
        saveBtn.addEventListener('click', save);

        actions.appendChild(resetBtn);
        actions.appendChild(saveBtn);
        inner.appendChild(status);
        inner.appendChild(actions);
        strip.appendChild(inner);
        bar.appendChild(strip);

        var main = doc.getElementById('admin-content');
        if (main) {
            var footer = main.querySelector(':scope > .flute-shell__footer');
            main.insertBefore(bar, footer);
        } else {
            bar.classList.add('is-fixed');
            doc.body.appendChild(bar);
        }
        // Commit the hidden state before the first show, or it would not animate.
        void strip.offsetHeight;

        return bar;
    }

    /** Overlay forms: a quiet note in the footer that already holds Save. */
    function syncOverlays() {
        var footers = doc.querySelectorAll('.flute-admin-overlay__footer');
        Array.prototype.forEach.call(footers, function (footer) {
            var overlay = footer.closest('#flute-admin-overlay');
            // A new record has nothing saved to lose yet: the note would only mark every first keystroke.
            var dirty = !!overlay && allDirty().some(function (form) { return overlay.contains(form) && !form.hasAttribute('data-creating'); });
            var note = footer.querySelector(':scope > .flute-savebar-note');
            if (dirty && !note) {
                note = el('span', 'flute-savebar-note', i18n('message', 'Unsaved changes'));
                note.setAttribute('role', 'status');
                footer.insertBefore(note, footer.firstChild);
            } else if (!dirty && note) {
                note.remove();
            }
        });
    }

    function sync() {
        var forms = dirtyForms();
        syncOverlays();
        if (forms.length > 0) {
            var node = ensureBar();
            // Fields of a row added since load are not edits the admin made one by one: they are not counted.
            var n = changedFields(forms).filter(function (f) { return f.getAttribute('data-changed') !== 'added'; }).length;
            var edited = editedForms().length > 0;
            if (resetBtn) {
                resetBtn.hidden = !edited;
            }
            // A new record's Save shows before any edit: there is nothing unsaved to announce yet.
            if (statusText) {
                statusText.hidden = !edited && !node.classList.contains('is-invalid');
            }
            if (countBtn) {
                countBtn.hidden = n === 0;
                countBtn.textContent = n > 0 ? plural(n, i18n('fields', 'field|fields')) : '';
            }
            node.inert = false;
            node.classList.add('is-visible');
            doc.documentElement.setAttribute('data-savebar', '');
        } else if (bar) {
            bar.classList.remove('is-visible');
            bar.inert = true;
            doc.documentElement.removeAttribute('data-savebar');
            unbusy();
        }
    }

    /** @returns {FluteAdminDirtyGuard|null} */
    function dirtyGuard() {
        return /** @type {FluteAdminDirtyGuard|undefined} */ (global.FluteAdminUI && global.FluteAdminUI.dirty) || null;
    }

    /** @param {Element|null} node */
    function isTextEntry(node) {
        if (!node) {
            return false;
        }
        var tag = node.tagName;
        if (tag === 'TEXTAREA' || tag === 'SELECT' || /** @type {HTMLElement} */ (node).isContentEditable) {
            return true;
        }
        if (tag !== 'INPUT') {
            return false;
        }
        var type = (/** @type {HTMLInputElement} */ (node).type || '').toLowerCase();
        return ['checkbox', 'radio', 'button', 'submit', 'reset', 'range', 'color', 'file'].indexOf(type) === -1;
    }

    /** @param {Event} evt */
    function onKey(evt) {
        var e = /** @type {KeyboardEvent} */ (evt);
        if ((e.metaKey || e.ctrlKey) && !e.altKey && !e.shiftKey && (e.key === 's' || e.key === 'S')) {
            const overlay = openOverlay();
            if (overlay) {
                var inside = allDirty().filter(function (form) { return overlay.contains(form); });
                if (inside.length) {
                    e.preventDefault();
                    submit(inside);
                }
                return;
            }
            if (dirtyForms().length) {
                e.preventDefault();
                save();
            }
            return;
        }

        // The bar's Save is not a submit button, so the browser would not save on Enter by itself.
        // A widget's own text box carries no name and keeps its Enter.
        if (e.key === 'Enter' && !e.defaultPrevented && !e.isComposing && !e.metaKey && !e.ctrlKey && !e.altKey && !e.shiftKey) {
            var field = /** @type {HTMLInputElement|null} */ (e.target instanceof HTMLInputElement ? e.target : null);
            var single = field && field.name && ['text', 'email', 'url', 'tel', 'number'].indexOf(field.type) !== -1
                && field.getAttribute('role') !== 'combobox';
            if (single && field && field.form && !inOverlay(field.form) && dirtyForms().indexOf(field.form) !== -1) {
                e.preventDefault();
                save();
            }
            return;
        }

        // Esc resets only when nothing else wants it: no open dialog/menu, and
        // not while typing (the first Esc just leaves the field).
        if (e.key !== 'Escape' || e.defaultPrevented || !bar || !bar.classList.contains('is-visible')) {
            return;
        }
        if (openOverlay() || doc.querySelector('[aria-haspopup][aria-expanded="true"], [role="combobox"][aria-expanded="true"]')) {
            return;
        }
        var active = doc.activeElement;
        if (isTextEntry(active)) {
            /** @type {HTMLElement} */ (active).blur();
            return;
        }
        reset();
    }

    function boot() {
        // The product shell loads DirtyGuard standalone, so this module owns its lifecycle; all calls are idempotent.
        var guard = dirtyGuard();
        if (guard) {
            guard.init();
        }
        doc.body.addEventListener('htmx:afterSettle', function () {
            var g = dirtyGuard();
            if (g) {
                g.init();
            }
        });
        doc.body.addEventListener('flute:form.clean', function (evt) {
            var g = dirtyGuard();
            var detail = /** @type {CustomEvent} */ (evt).detail;
            if (g && detail) {
                g.clean(detail);
            }
            unbusy();
            sync();
        });
        doc.body.addEventListener('flute:form.errors', function (evt) {
            unbusy();
            var detail = /** @type {CustomEvent} */ (evt).detail;
            var errors = (detail && detail.errors) || {};
            if (!openOverlay()) {
                flagInvalid(Object.keys(errors).filter(function (key) { return key !== '_form'; }).length);
            }
        });
        doc.addEventListener('input', function () { flagInvalid(0); });
        // Fragment reloads (reset, post-save refresh) replace the form node —
        // re-baseline the fresh element and recompute bar visibility.
        doc.body.addEventListener('flute:admin.component.reloaded', function () {
            var g = dirtyGuard();
            if (g) {
                g.init();
            }
            sync();
        });

        // data-dirty / data-changed flips are attribute mutations; DirtyGuard
        // only writes them on a real change, so typing does not churn this.
        var observer = new global.MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var name = mutations[i].attributeName;
                if (name === 'data-dirty' || name === 'data-changed') {
                    sync();
                    return;
                }
            }
        });
        observer.observe(doc.body, {
            subtree: true,
            attributes: true,
            attributeFilter: ['data-dirty', 'data-changed'],
        });

        // Swaps can drop a dirty form (or the whole page) without an attribute
        // mutation — re-sync after htmx settles.
        doc.body.addEventListener('htmx:afterSettle', sync);
        doc.addEventListener('keydown', onKey);

        sync();
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }

    global.FluteAdminSavebar = { sync: sync, save: save, reset: reset };
})(window);
