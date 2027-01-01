// @ts-check

/**
 * Moderation page: ticked-row selection (Shift for ranges, bulk bar) and counters polled on a timer.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    if (root.dataset.staffLive) return;
    root.dataset.staffLive = '1';

    /** Ids ticked in the queue named by `pickedIn`. @type {Set<string>} */
    let picked = new Set();
    let pickedIn = '';
    let anchor = '';
    const BULK_BUTTONS = 2;

    function desk() {
        return /** @type {HTMLElement | null} */ (document.querySelector('[data-staff]'));
    }

    function draw() {
        const el = desk();
        if (!el) return;

        const source = el.getAttribute('data-staff-source') || '';
        if (source !== pickedIn) {
            picked = new Set((new URL(location.href).searchParams.get('picked') || '').split(',').filter(Boolean));
            pickedIn = source;
        }

        /** @type {string[] | null} */
        /** @type {string[] | null} */
        let common = null;
        el.querySelectorAll('[data-staff-check]').forEach(function (node) {
            const box = /** @type {HTMLInputElement} */ (node);
            const on = picked.has(box.getAttribute('data-staff-check') || '');
            box.checked = on;
            const label = box.closest('.checkbox');
            if (label) label.setAttribute('data-selected', String(on));
            if (!on) return;
            const own = (box.getAttribute('data-staff-bulk') || '').split(',');
            common = common === null ? own : common.filter((id) => own.includes(id));
        });

        const all = /** @type {HTMLInputElement | null} */ (el.querySelector('[data-staff-check-all]'));
        if (all) {
            const on = boxes(el).filter((box) => box.checked).length;
            all.checked = on > 0 && on === boxes(el).length;
            all.indeterminate = on > 0 && !all.checked;
            const label = all.closest('.checkbox');
            if (label) {
                label.setAttribute('data-selected', String(all.checked));
                label.setAttribute('data-indeterminate', String(all.indeterminate));
            }
        }

        const bar = /** @type {HTMLElement | null} */ (el.querySelector('[data-staff-bulkbar]'));
        if (!bar) return;
        bar.hidden = picked.size === 0;
        const count = bar.querySelector('[data-staff-bulk-count]');
        if (count) count.textContent = (bar.getAttribute('data-staff-bulkbar') || '').replace(':count', String(picked.size));
        const ids = Array.from(picked).join(',');
        const offered = /** @type {string[]} */ (common || []);
        // Two buttons at most; what is left goes under "More".
        const lead = Array.from(bar.querySelectorAll('[data-staff-bulk-action]:not([data-staff-bulk-more])'))
            .map((slot) => slot.getAttribute('data-staff-bulk-action') || '')
            .filter((id) => offered.includes(id))
            .slice(0, BULK_BUTTONS);
        el.querySelectorAll('[data-staff-bulk-action]').forEach(function (slot) {
            const id = slot.getAttribute('data-staff-bulk-action') || '';
            const button = lead.includes(id) !== slot.hasAttribute('data-staff-bulk-more');
            /** @type {HTMLElement} */ (slot).hidden = !offered.includes(id) || !button;
            const run = slot.querySelector('[data-wire-action]');
            if (run) run.setAttribute('data-wire-param-items', ids);
        });
        const rest = /** @type {HTMLElement | null} */ (bar.querySelector('[data-staff-bulk-rest]'));
        if (rest) rest.hidden = offered.length <= lead.length;
    }

    /** @param {Element} el */
    function boxes(el) {
        return /** @type {HTMLInputElement[]} */ (Array.from(el.querySelectorAll('[data-staff-check]')));
    }

    document.addEventListener('change', function (event) {
        const input = event.target instanceof HTMLInputElement ? event.target : null;
        const el = desk();
        if (input && el && input.hasAttribute('data-staff-check-all')) {
            boxes(el).forEach(function (box) {
                const id = box.getAttribute('data-staff-check') || '';
                if (input.checked) picked.add(id);
                else picked.delete(id);
            });
            draw();

            return;
        }

        const box = input && input.hasAttribute('data-staff-check') ? input : null;
        if (!box) return;
        const id = box.getAttribute('data-staff-check') || '';
        if (box.checked) picked.add(id);
        else picked.delete(id);
        draw();
    });

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const box = target instanceof HTMLInputElement && target.hasAttribute('data-staff-check') ? target : null;
        const el = desk();
        if (box && el) {
            const list = boxes(el);
            const from = list.findIndex((one) => one.getAttribute('data-staff-check') === anchor);
            const to = list.indexOf(box);
            if (event.shiftKey && from >= 0 && from !== to) {
                list.slice(Math.min(from, to), Math.max(from, to) + 1).forEach(function (one) {
                    const id = one.getAttribute('data-staff-check') || '';
                    if (box.checked) picked.add(id);
                    else picked.delete(id);
                });
                draw();
            }
            anchor = box.getAttribute('data-staff-check') || '';

            return;
        }

        if (target.closest('[data-staff-bulk-clear]')) {
            picked.clear();
            draw();
        }

        const jump = target.closest('[data-staff-goto]');
        if (jump) {
            event.preventDefault();
            const tab = document.querySelector('[data-staff] [data-staff-tab="player"][aria-selected="false"]');
            if (tab instanceof HTMLElement) tab.click();
            const to = document.getElementById(jump.getAttribute('data-staff-goto') || '');
            if (to) to.scrollIntoView({ block: 'nearest' });
        }
    });

    // The form of an action over a selection is asked for with the ids it will run over.
    document.addEventListener('htmx:configRequest', function (event) {
        const detail = /** @type {CustomEvent} */ (event).detail;
        if (detail.elt instanceof Element && detail.elt.closest('[data-staff-bulkbar], [data-staff-bulk-action]')) {
            detail.parameters.items = Array.from(picked).join(',');
        }
    });

    // What a bulk action could not do stays ticked; the rest is done and gone.
    document.addEventListener('staff:bulk', function (event) {
        const failed = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.failed;
        picked = new Set(Array.isArray(failed) ? failed.map(String) : []);
        draw();
    });

    document.addEventListener('htmx:afterSettle', draw);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', draw);
    else draw();

    let asked = 0;

    /** @param {{waiting: number, counts: Record<string, number>, overdue?: Record<string, number>, working: number, online: number}} data */
    function show(data) {
        const el = desk();
        if (!el) return;

        const late = Object.values(data.overdue || {}).reduce((sum, value) => sum + Number(value || 0), 0);
        document.querySelectorAll('[data-staff-count]').forEach(function (node) {
            const key = node.getAttribute('data-staff-count') || '';
            const own = { ':mine': data.working, ':online': data.online, ':waiting': data.waiting, ':overdue': late };
            const value = Number(key in own ? own[/** @type {keyof typeof own} */ (key)] : data.counts[key] || 0);
            const stat = node.closest('[data-staff-stat]');
            node.textContent = key === ':waiting' && value > 99 && !stat ? '99+' : String(value);
            if (stat instanceof HTMLElement) stat.hidden = value === 0;
            else /** @type {HTMLElement} */ (node).hidden = value === 0 && key !== ':online';
        });
        const calm = /** @type {HTMLElement | null} */ (el.querySelector('[data-staff-calm]'));
        if (calm) calm.hidden = data.waiting > 0;

        // More waiting in the open queue than when it was drawn: offered above the list, never pushed in.
        const fresh = /** @type {HTMLElement | null} */ (el.querySelector('[data-staff-fresh]'));
        const source = el.getAttribute('data-staff-source') || '';
        if (fresh && source) {
            const arrived = Number(data.counts[source] || 0) - Number(el.getAttribute('data-staff-known') || 0);
            fresh.hidden = arrived <= 0;
            fresh.textContent = (fresh.getAttribute('data-staff-fresh') || '').replace(':count', String(arrived));
        }
    }

    function pulse() {
        const el = desk();
        const url = el ? el.getAttribute('data-staff-pulse') : '';
        if (!el || !url || document.hidden) return;

        asked = Date.now();
        fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            .then((data) => { if (data && data.counts) show(data); })
            .catch(function () { /* the next tick asks again */ });
    }

    const first = desk();
    const every = Number(first ? first.getAttribute('data-staff-pulse-every') : 0) * 1000;
    if (every > 0) {
        setInterval(pulse, every);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && Date.now() - asked >= every) pulse();
        });
    }
})();
