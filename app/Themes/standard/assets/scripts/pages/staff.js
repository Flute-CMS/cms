// @ts-check

/**
 * Moderation page: keyboard walk, click-to-copy, auto-applied filters and address-kept tabs; delegated to document.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    if (root.dataset.staffDesk) return;
    root.dataset.staffDesk = '1';

    const SKELETON_DELAY = 300;
    let skeletonTimer = 0;
    /** @type {Element | null} */
    let asked = null;
    const TAB_KEY = 'flute:staff-tab';

    /** @param {string} key @param {string} [value] */
    function memory(key, value) {
        try {
            if (value === undefined) return sessionStorage.getItem(key);
            sessionStorage.setItem(key, value);
        } catch (e) { /* private mode: the tab is simply not remembered */ }

        return null;
    }

    /** @param {EventTarget | null} target */
    function typing(target) {
        return target instanceof HTMLElement
            && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));
    }

    /** @param {Element} desk @param {boolean} on @param {string[]} names */
    function busy(desk, on, names) {
        desk.querySelectorAll('[data-staff-region]').forEach(function (region) {
            if (!on) region.removeAttribute('aria-busy');
            else if (names.includes(region.getAttribute('data-staff-region') || '')) region.setAttribute('aria-busy', 'true');
        });
    }

    // On a narrow screen the views scroll sideways: keep the open one in sight.
    function revealView() {
        const current = document.querySelector('[data-staff] .staff__view[aria-current]');
        const strip = current ? current.closest('.staff__views') : null;
        if (current instanceof HTMLElement && strip && strip.scrollWidth > strip.clientWidth) {
            strip.scrollLeft = current.offsetLeft - strip.clientWidth / 2 + current.offsetWidth / 2;
        }
    }

    revealView();
    document.addEventListener('htmx:afterSettle', revealView);

    document.addEventListener('keydown', function (event) {
        const note = event.key === 'Enter' && (event.metaKey || event.ctrlKey) && event.target instanceof Element
            ? /** @type {HTMLFormElement | null} */ (event.target.closest('[data-staff-note-form]'))
            : null;
        if (note) { event.preventDefault(); note.requestSubmit(); return; }

        const step = { j: 1, ArrowDown: 1, k: -1, ArrowUp: -1 }[event.key];
        if (!step || event.metaKey || event.ctrlKey || event.altKey || typing(event.target)) return;
        if (document.querySelector('dialog[open], [data-choice-popover]:not([hidden]), [data-dropdown].active')) return;

        const rows = /** @type {HTMLAnchorElement[]} */ (Array.from(document.querySelectorAll('[data-staff] [data-staff-row]')));
        if (!rows.length) return;

        const at = rows.findIndex((row) => row.hasAttribute('aria-current'));
        const next = rows[at < 0 ? (step > 0 ? 0 : rows.length - 1) : at + step];
        if (!next) return;

        event.preventDefault();
        next.scrollIntoView({ block: 'nearest' });
        // Focus follows the walk: left on a tab of the panel, it would light up there.
        next.focus({ preventScroll: true });
        next.click();
    });

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const copy = target.closest('[data-staff-copy]');
        if (copy && navigator.clipboard) {
            navigator.clipboard.writeText(copy.getAttribute('data-staff-copy') || '').then(function () {
                // An open menu may sit outside the page's own element.
                const desk = copy.closest('[data-staff]') || document.querySelector('[data-staff]');
                const kit = /** @type {any} */ (window).ToastKit;
                if (kit && desk) kit.show({ message: copy.getAttribute('data-staff-copied') || desk.getAttribute('data-copied'), type: 'success' });
            });
            const menu = copy.closest('[data-dropdown]');
            const menus = /** @type {any} */ (window).MenuKit;
            if (menu && menus) menus.close(menu);

            return;
        }

        const tab = target.closest('[data-staff-tab]');
        if (tab) {
            memory(TAB_KEY, tab.getAttribute('data-staff-tab') || '');
            setTimeout(addressTab, 0);
        }

        const drop = target.closest('[data-staff-note-delete]');
        if (drop) {
            const question = drop.getAttribute('data-staff-note-delete') || '';
            const go = function () { /** @type {any} */ (window).htmx.trigger(drop, 'confirmed'); };
            const ui = /** @type {any} */ (window).FluteUI;
            if (ui && ui.confirm) ui.confirm(question, drop, go);
            else if (window.confirm(question)) go();

            return;
        }

        const retry = target.closest('[data-staff-retry]');
        if (retry) {
            if (asked instanceof HTMLElement && asked.isConnected) asked.click();
            else location.reload();

            return;
        }

        // Kit toggles write their value on click: submit once they have.
        const toggle = target.closest('[data-staff-filters] [data-ui-toggle]');
        const form = toggle ? /** @type {HTMLFormElement | null} */ (toggle.closest('form')) : null;
        if (form) setTimeout(function () { form.requestSubmit(); }, 0);
    });

    document.addEventListener('change', function (event) {
        const field = event.target instanceof Element ? event.target : null;
        const form = field ? /** @type {HTMLFormElement | null} */ (field.closest('[data-staff-filters]')) : null;
        // Deferred: a kit select announces the change before its value lands in the field.
        if (form && field && !field.matches('[type="search"]')) setTimeout(function () { form.requestSubmit(); }, 0);
    });

    // The tab left open on one record opens on the next: the server draws it selected.
    // Sent as a header: the query of the address stays the record's own.
    document.addEventListener('htmx:configRequest', function (event) {
        const detail = /** @type {CustomEvent} */ (event).detail;
        const tab = memory(TAB_KEY);
        if (tab && detail.verb === 'get' && detail.elt instanceof Element && detail.elt.closest('[data-staff]')) {
            detail.headers['X-Staff-Tab'] = tab;
        }
    });

    // A page opened by its address knows nothing of that choice: apply it here.
    function restoreTab() {
        const kept = location.hash.slice(1) || memory(TAB_KEY) || '';
        if (!/^[a-z]+$/.test(kept)) return;
        const tab = document.querySelector('[data-staff] [data-staff-tab="' + kept + '"][aria-selected="false"]');
        if (tab instanceof HTMLElement) tab.click();
        else addressTab();
    }

    // The open tab is in the address as `#notes`: a reload or a sent link opens the same one. The first tab needs no mark.
    function addressTab() {
        const tabs = document.querySelectorAll('[data-staff] [data-staff-tab]');
        const named = function (/** @type {string} */ name) {
            return Array.prototype.some.call(tabs, function (tab) { return tab.getAttribute('data-staff-tab') === name; });
        };
        // A fragment that names something else on the page is not this script's to replace.
        if (location.hash && !named(location.hash.slice(1))) return;
        const open = Array.prototype.find.call(tabs, function (tab) { return tab.getAttribute('aria-selected') === 'true'; });
        const hash = open && open !== tabs[0] ? '#' + open.getAttribute('data-staff-tab') : '';
        if (hash !== location.hash) history.replaceState(history.state, '', location.pathname + location.search + hash);
    }
    document.addEventListener('htmx:pushedIntoHistory', addressTab);

    document.addEventListener('htmx:afterSwap', function (event) {
        const swapped = /** @type {CustomEvent} */ (event).detail.target;
        const notes = swapped instanceof Element && swapped.id === 'staff-notes' ? document.getElementById('staff-notes') : null;
        if (!notes) return;

        const field = document.getElementById('staff-note-text');
        if (field && !field.hasAttribute('aria-invalid')) field.focus();
        /** @type {Record<string, number>} */
        let tallies = {};
        try { tallies = JSON.parse(notes.getAttribute('data-staff-notes') || '{}'); } catch (e) { return; }
        document.querySelectorAll('[data-staff] [data-staff-noted]').forEach(function (mark) {
            const count = tallies[mark.getAttribute('data-staff-noted') || ''];
            const number = mark.querySelector('[data-staff-noted-count]');
            if (count === undefined || !number) return;
            number.textContent = String(count);
            /** @type {HTMLElement} */ (mark).hidden = count === 0;
        });
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', restoreTab);
    else restoreTab();

    /** The list row a link leads to gets the highlight. @param {Element} desk @param {string} href */
    function mark(desk, href) {
        const wanted = new URL(href, location.href).searchParams;
        const names = ['item', 'source', 'player', 'server'];
        desk.querySelectorAll('[data-staff-row]').forEach(function (row) {
            const own = new URL(/** @type {HTMLAnchorElement} */ (row).href).searchParams;
            const hit = (wanted.has('item') || wanted.has('player'))
                && names.every((name) => (own.get(name) || '') === (wanted.get(name) || ''));
            if (hit) row.setAttribute('aria-current', 'true');
            else row.removeAttribute('aria-current');
        });
    }

    document.addEventListener('htmx:beforeRequest', function (event) {
        const source = /** @type {CustomEvent} */ (event).detail.elt;
        const desk = source instanceof Element ? source.closest('[data-staff]') : null;
        if (!desk || !(source instanceof Element)) return;

        asked = source;
        const row = source.closest('[data-staff-row], [data-staff-step]');
        busy(desk, true, row ? ['detail'] : ['list', 'detail']);
        if (!row) return;

        // The click answers at once: the highlight moves before the server does, and on a
        // narrow screen the panel takes the place of the list.
        if (row instanceof HTMLAnchorElement && row.hasAttribute('hx-target')) {
            mark(desk, row.href);
            desk.classList.add('staff--picked');
        }

        // Nothing is open yet: a slow first load draws the panel's shape, not a spinner.
        const blank = desk.querySelector('[data-staff-region="detail"] .staff__blank');
        const shape = /** @type {HTMLTemplateElement | null} */ (desk.querySelector('template[data-staff-skeleton]'));
        const panel = blank ? blank.closest('.staff__panel') : null;
        clearTimeout(skeletonTimer);
        if (panel && shape) {
            skeletonTimer = window.setTimeout(function () {
                panel.replaceChildren(shape.content.cloneNode(true));
            }, SKELETON_DELAY);
        }
    });

    ['htmx:afterRequest', 'htmx:sendError', 'htmx:timeout'].forEach(function (name) {
        document.addEventListener(name, function (event) {
            const detail = /** @type {CustomEvent} */ (event).detail;
            const source = detail.elt;
            const desk = source instanceof Element ? source.closest('[data-staff]') : null;
            if (!desk) return;

            clearTimeout(skeletonTimer);
            busy(desk, false, []);
            // The theme's error handler cancels the swap of an error page into a part of the
            // page and clears the failure flag, so the status is the only thing to go by.
            const status = detail.xhr ? detail.xhr.status : 0;
            if (name === 'htmx:afterRequest' && !detail.failed && status > 0 && status < 400) return;

            // A failed load never leaves the skeleton or the old record standing as if it were the answer.
            const panel = desk.querySelector('[data-staff-region="detail"] .staff__panel');
            const failed = /** @type {HTMLTemplateElement | null} */ (desk.querySelector('template[data-staff-failed]'));
            if (panel && failed && source.closest('[data-staff-row], [data-staff-step]')) {
                panel.replaceChildren(failed.content.cloneNode(true));
            }
        });
    });
})();
