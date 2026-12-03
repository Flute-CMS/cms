// @ts-check
/**
 * Menu and footer editor: keeps the hidden tree values in sync and redraws the preview; posts nothing itself.
 *   - new rows are cloned from the server-rendered `<template>` (key __KEY__),
 *     duplicates from the row itself, with every field renamed to a fresh key;
 *   - DOM building only, no innerHTML.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteStructure) {
        return;
    }
    var ns = (global.__fluteStructure = global.__fluteStructure || /** @type {FluteStructureNs} */ ({ parts: {}, openKey: {} }));

    function init() {
        doc.querySelectorAll('[data-structure-zone]').forEach(ns.normalizeLevels);
        ns.draw();
    }

    // The chunks may arrive in any order when the shell swaps the screen in.
    ns.boot = function () {
        if (ns.booted || !ns.parts.tree || !ns.parts.preview) return;
        ns.booted = true;

        doc.addEventListener('click', function (e) {
            var t = e.target instanceof Element ? e.target : null;
            if (!t) return;
            var op = t.closest('[data-op]');
            var li = op && op.closest('li[data-structure-item]');
            if (op && li && !(/** @type {HTMLButtonElement} */ (op).disabled)) {
                ns.run(li, op.getAttribute('data-op') || '');
                return;
            }
            var bare = t.closest('.stree__row');
            if (bare && !t.closest('input, textarea, button, a, summary, details, label, .flute-field, .stree__grip, .stree__icon')) {
                var owner = bare.closest('li[data-structure-item]');
                if (owner) ns.togglePanel(owner);
                return;
            }
            var add = t.closest('[data-structure-add], [data-structure-add-social]');
            if (add) {
                var section = add.closest('[data-structure-zone], [data-structure-socials]');
                var list = section && section.querySelector('.stree__branch--root');
                if (section && list) ns.addRow(section, list);
                return;
            }
            if (t.closest('[data-structure-preview]')) ns.fromPreview(t, true);
            if (t.closest('[data-i18n-bar]')) ns.schedule();
        });

        doc.addEventListener('keydown', function (e) {
            var t = e.target instanceof Element ? e.target : null;
            var row = t && t.closest('.stree__row');
            var li = row && row.closest('li[data-structure-item]');
            if (!t || !row || !li || e.defaultPrevented || e.metaKey || e.ctrlKey || e.altKey) return;
            var typing = t.matches('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea');
            if (e.key === 'Enter' && (typing || t.classList.contains('stree__toggle'))) {
                if (t.classList.contains('stree__toggle')) return;
                e.preventDefault();
                ns.togglePanel(li);
                return;
            }
            if ((e.key === 'Delete' || e.key === 'Backspace') && !typing && !t.closest('.flute-more__menu')) {
                e.preventDefault();
                ns.remove(li);
            }
        });

        doc.addEventListener('mouseover', function (e) {
            if (e.target instanceof Element && e.target.closest('[data-structure-preview="nav"]')) ns.fromPreview(e.target, false);
        });

        doc.addEventListener('focusin', function (e) {
            var t = e.target instanceof Element ? e.target : null;
            var li = t && t.closest('[data-structure-zone="nav"] li[data-structure-item]');
            if (!li) return;
            while (li.parentElement && li.parentElement.closest('li[data-structure-item]')) {
                li = /** @type {Element} */ (li.parentElement.closest('li[data-structure-item]'));
            }
            if (ns.openKey.nav !== ns.keyOf(li)) { ns.openKey.nav = ns.keyOf(li); ns.schedule(); }
        });

        ['input', 'change', 'picker:change'].forEach(function (type) {
            doc.addEventListener(type, function (e) {
                if (e.target instanceof Element && (e.target.closest('[data-structure-zone], [data-structure-socials]') || e.target.closest('form[data-flute-form="settings-footer-form"]'))) {
                    ns.schedule();
                }
            });
        });

        doc.addEventListener('toggle', function (e) {
            var d = e.target;
            if (d instanceof HTMLDetailsElement && d.open && d.closest('li[data-structure-item]')) ns.prepareMenu(d);
        }, true);

        doc.addEventListener('htmx:afterSettle', init);
        doc.addEventListener('flute:admin.component.reloaded', init);

        if (doc.readyState === 'loading') {
            doc.addEventListener('DOMContentLoaded', init, { once: true });
        } else {
            init();
        }

        global.FluteStructure = { refresh: ns.schedule };
    };
    ns.boot();
})(window);
