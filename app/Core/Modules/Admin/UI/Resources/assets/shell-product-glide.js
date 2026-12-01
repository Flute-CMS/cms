// @ts-check
/**
 * Sidebar plate and hub tab underline: they glide on click, not when the server answers, and
 * keep travelling across the #screen-container swap. They stay out of the page
 * View Transition on purpose: the snapshot morph carried the row's label and
 * icon along, cross-faded two labels over the rows in between and left a hole
 * at the target, and it only started once the response came back.
 */
(function () {
    var navEl = document.querySelector('.flute-shell__nav');
    if (!navEl) { return; }
    var nav = navEl;

    /** @param {string} name */
    function token(name) {
        return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    }

    function motion() {
        return { duration: parseFloat(token('--dur-5')) || 0, easing: token('--ease-pop') || 'ease-out' };
    }

    /** A click htmx turns into a page swap (not a new-tab click). */
    /** @param {MouseEvent} e */
    function plainClick(e) {
        return e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey;
    }

    /** The interface scale zooms the shell: a rect is measured after the zoom, a style is written before it. @param {Element|null} host */
    function zoomIn(host) {
        return host && window.Flute ? window.Flute.zoomIn(host) : 1;
    }

    /**
     * FLIP: `el` already sits in its new box; play it back from `from` (a
     * viewport rect). Needs `transform-origin: 0 0` on the element.
     * @param {HTMLElement} el
     * @param {{left:number, top:number, width:number, height:number}|null} from
     * @returns {Animation|null}
     */
    function glide(el, from) {
        var t = motion();
        var to = el.getBoundingClientRect();
        if (!from || !from.width || !to.width || !to.height || !t.duration) { return null; }
        var zoom = zoomIn(el.parentElement);
        var dx = (from.left - to.left) / zoom;
        var dy = (from.top - to.top) / zoom;
        var sx = from.width / to.width;
        var sy = from.height / to.height;
        if (Math.abs(dx) < 0.5 && Math.abs(dy) < 0.5 && Math.abs(sx - 1) < 0.01 && Math.abs(sy - 1) < 0.01) { return null; }
        var base = el.style.transform || '';
        return el.animate([
            { transform: 'translate(' + dx + 'px, ' + dy + 'px) ' + base + ' scale(' + sx + ', ' + sy + ')' },
            { transform: 'translate(0px, 0px) ' + base + ' scale(1, 1)' }
        ], t);
    }

    /* Sidebar plate: one plate parked in the pane that holds the active row, outside the collapsible sections (which clip). */
    var plate = document.createElement('span');
    plate.className = 'flute-shell__nav-plate';
    plate.setAttribute('aria-hidden', 'true');
    /** @type {Element|null} */
    var parked = null;

    function activeRow() {
        var rows = nav.querySelectorAll('.flute-shell__menu-item.is-active');
        for (var i = 0; i < rows.length; i++) {
            if (!rows[i].closest('[data-nav-copy]')) { return rows[i]; }
        }
        return null;
    }

    /** @param {boolean} animate */
    function park(animate) {
        var row = activeRow();
        var menu = row && row.closest('.flute-shell__menu');
        var from = animate && parked && plate.isConnected ? plate.getBoundingClientRect() : null;
        plate.getAnimations().forEach(function (a) { a.cancel(); });
        parked = row;
        if (!row || !menu || row.closest('details:not([open])') || !row.getClientRects().length) {
            plate.style.opacity = '0';
            parked = null;
            return;
        }
        if (plate.parentNode !== menu) { menu.prepend(plate); from = null; }
        var m = menu.getBoundingClientRect();
        var r = row.getBoundingClientRect();
        var zoom = zoomIn(menu);
        plate.style.width = r.width / zoom + 'px';
        plate.style.height = r.height / zoom + 'px';
        plate.style.transform = 'translate(' + (r.left - m.left) / zoom + 'px, ' + (r.top - m.top) / zoom + 'px)';
        plate.style.opacity = '1';
        if (from) { glide(plate, from); }
    }

    park(false);
    nav.setAttribute('data-plate', '');

    new MutationObserver(function () {
        if (activeRow() !== parked) { park(true); }
    }).observe(nav, { subtree: true, attributes: true, attributeFilter: ['class'] });

    if (window.ResizeObserver) {
        var ro = new ResizeObserver(function () { park(false); });
        nav.querySelectorAll('.flute-shell__menu').forEach(function (m) { ro.observe(m); });
    }

    /** @type {{row: Element, prev: Element[]}|null} */
    var navFlight = null;

    // Optimistic: the plate leaves on click; the history sync after the swap
    // lands on the same row and changes nothing. A failed request puts it back.
    nav.addEventListener('click', function (e) {
        var row = /** @type {HTMLElement} */ (e.target).closest('.flute-shell__menu-item[hx-get]');
        if (!row || !plainClick(/** @type {MouseEvent} */ (e)) || row.classList.contains('is-active')) { return; }
        var href = row.getAttribute('href');
        var rows = nav.querySelectorAll('.flute-shell__menu-item[href]');
        navFlight = { row: row, prev: Array.prototype.filter.call(rows, function (/** @type {Element} */ a) { return a.classList.contains('is-active'); }) };
        rows.forEach(function (a) {
            a.classList.toggle('is-active', a.getAttribute('href') === href);
        });
    });

    document.body.addEventListener('htmx:afterRequest', function (e) {
        var d = /** @type {CustomEvent} */ (e).detail || {};
        var f = navFlight;
        if (!f || d.elt !== f.row) { return; }
        navFlight = null;
        if (d.successful) { return; }
        var prev = f.prev;
        nav.querySelectorAll('.flute-shell__menu-item[href]').forEach(function (a) {
            a.classList.toggle('is-active', prev.indexOf(a) !== -1);
        });
    });

    /* Link tab indicator (hub underline, list plate): moves into the clicked tab and glides through the screen swap; a failed request puts it back. */
    /** @type {{tab:Element, ink:HTMLElement, anim:Animation|null, prev:Element|null}|null} */
    var flight = null;

    document.addEventListener('click', function (e) {
        var tab = /** @type {HTMLElement} */ (e.target).closest('.flute-list-tabs .flute-list-tabs__tab');
        if (!tab || !plainClick(e) || tab.querySelector('.flute-list-tabs__ink')) { return; }
        var strip = tab.parentElement;
        var ink = strip && /** @type {HTMLElement|null} */ (strip.querySelector('.flute-list-tabs__ink'));
        if (!strip || !ink) { return; }
        var prev = strip.querySelector('.flute-list-tabs__tab.is-active');
        var from = ink.getBoundingClientRect();
        if (prev) { prev.classList.remove('is-active'); }
        tab.classList.add('is-active');
        tab.appendChild(ink);
        flight = { tab: tab, ink: ink, anim: glide(ink, from), prev: prev };
    });

    /** @param {Event} e */
    function screenSwap(e) {
        var d = /** @type {CustomEvent} */ (e).detail || {};
        return !!(d.target && d.target.id === 'screen-container');
    }

    // The travelling ink element itself survives the swap: it takes the new
    // strip's ink's place, its running animation untouched (the target tab
    // sits in the same spot, so the end box is the same).
    document.body.addEventListener('htmx:afterSwap', function (e) {
        if (!screenSwap(e)) { return; }
        var f = flight;
        flight = null;
        if (!f || !f.anim || f.anim.playState !== 'running') { return; }
        var ink = document.querySelector('#screen-container .flute-page-tabs .flute-list-tabs__tab.is-active .flute-list-tabs__ink');
        if (ink && ink !== f.ink) { ink.replaceWith(f.ink); }
    });

    document.body.addEventListener('htmx:afterRequest', function (e) {
        var d = /** @type {CustomEvent} */ (e).detail || {};
        var f = flight;
        if (!f || d.successful || d.elt !== f.tab || !f.prev || !f.ink.isConnected) { return; }
        flight = null;
        var from = f.ink.getBoundingClientRect();
        f.tab.classList.remove('is-active');
        f.prev.classList.add('is-active');
        f.prev.appendChild(f.ink);
        glide(f.ink, from);
    });
})();
