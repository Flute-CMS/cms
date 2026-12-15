// @ts-check
/**
 * Product Shell "where am I": the active nav row, the top-bar trail and the tab title follow history; visited screens feed the recents.
 * Loaded after shell-product-nav.js.
 */

(function () {
    if (!document.querySelector('.flute-shell')) { return; }

    /* Active row follows history (swap targets vary: hub tabs, boosted links,
       surfaces). Mirrors ProductShell::activeHref(): a row whose query the URL
       carries wins, then exact href, then exact also, else the longest href/also the path
       sits under; bare /admin only exactly. A pinned copy lights together with
       its original. */
    (function () {
        var navEl = document.querySelector('.flute-shell__nav');
        if (!navEl) { return; }
        var nav = navEl;

        function syncActive() {
            var path = '/' + window.location.pathname.replace(/^\/+|\/+$/g, '');
            var rows = nav.querySelectorAll('.flute-shell__menu-item[href]');
            /** @type {string|null} */
            var best = null;
            var bestLength = -1;
            var query = new URLSearchParams(window.location.search);
            rows.forEach(function (a) {
                if (bestLength === Infinity) { return; }
                var href = a.getAttribute('href');
                if (href === null) { return; }
                var url = new URL(href, document.baseURI);
                var wanted = Array.from(url.searchParams.entries());
                if (wanted.length && url.pathname.replace(/\/+$/, '') === path && wanted.every(function (kv) { return query.getAll(kv[0]).indexOf(kv[1]) !== -1; })) {
                    best = href; bestLength = Infinity;
                }
            });
            rows.forEach(function (a) {
                if (bestLength === Infinity) { return; }
                var href = (a.getAttribute('href') || '').replace(/\/+$/, '') || '/';
                if (href === path) { best = a.getAttribute('href'); bestLength = Infinity; }
            });
            rows.forEach(function (a) {
                if (bestLength === Infinity) { return; }
                var href = (a.getAttribute('href') || '').replace(/\/+$/, '') || '/';
                var also = (a.getAttribute('data-nav-also') || '').split(',').filter(Boolean);
                [href].concat(also).forEach(function (c) {
                    c = c.replace(/\/+$/, '') || '/';
                    if (c === path) { best = a.getAttribute('href'); bestLength = Infinity; return; }
                    if (c !== '/admin' && path.indexOf(c + '/') === 0 && c.length > bestLength) { best = a.getAttribute('href'); bestLength = c.length; }
                });
            });
            rows.forEach(function (a) {
                var on = best !== null && a.getAttribute('href') === best;
                a.classList.toggle('is-active', on);
                if (on) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
            });
            syncCrumb();
        }

        /* The top bar's trail is server-built (ShellCrumbs): full loads paint it,
           a swapped page ships the next one in a <template>. The template stays in
           the page, so Back (a restored snapshot) brings its trail too. A swap
           without one (legacy screens) falls back to the active row's label. */
        var crumbs = document.querySelector('[data-shell-crumbs]');
        if (crumbs) { crumbs.setAttribute('data-crumbs-for', window.location.pathname); }

        function syncCrumb() {
            if (!crumbs) { return; }
            var next = /** @type {HTMLTemplateElement | null} */ (document.querySelector('#screen-container template[data-shell-crumbs-next]'));
            var stale = crumbs.getAttribute('data-crumbs-for') !== window.location.pathname;
            crumbs.setAttribute('data-crumbs-for', window.location.pathname);
            if (next) {
                crumbs.replaceChildren(next.content.cloneNode(true));
                if (window.htmx) { window.htmx.process(crumbs); }
            } else if (stale || !crumbs.querySelector('[data-crumb-here]')) {
                var active = nav.querySelector('.flute-shell__menu-item.is-active .flute-shell__menu-label');
                var li = document.createElement('li');
                var span = document.createElement('span');
                var ol = document.createElement('ol');
                li.className = 'flute-shell__crumb';
                li.setAttribute('data-crumb-here', '');
                span.className = 'flute-shell__crumb-current';
                span.setAttribute('data-shell-crumb', '');
                span.setAttribute('aria-current', 'page');
                span.textContent = active ? active.textContent.trim() : '';
                ol.className = 'flute-shell__crumbs';
                li.appendChild(span);
                ol.appendChild(li);
                crumbs.replaceChildren(ol);
            }
            syncTabCrumb();
        }

        /* The page's own tab strip (record tabs, the settings rail) is the last
           level: "Servers › GL Test MC › Plugins". The record crumb then opens
           the first tab. */
        function syncTabCrumb() {
            tabCrumb();
            foldCrumbs();
        }

        /** @param {Element[]} items */
        function crumbCut(items) {
            return items.some(function (li) {
                var el = /** @type {HTMLElement|null} */ (li.firstElementChild);
                // Squeezed below its own 26ch cap, not merely capped.
                return !!el && el.scrollWidth > el.clientWidth + 1
                    && el.offsetWidth < parseFloat(getComputedStyle(el).maxWidth) - 1;
            });
        }

        /** @param {Element[]} folded */
        function fold(folded) {
            var more = document.createElement('li');
            var details = document.createElement('details');
            var summary = document.createElement('summary');
            var menu = document.createElement('div');
            more.className = 'flute-shell__crumb flute-shell__crumb--more';
            details.className = 'flute-more';
            summary.className = 'flute-shell__crumb-link';
            summary.textContent = '…';
            summary.setAttribute('aria-label', crumbs ? crumbs.getAttribute('aria-label') || '' : '');
            menu.className = 'flute-more__menu';
            menu.setAttribute('role', 'menu');
            menu.setAttribute('popover', 'manual');
            folded.forEach(function (li) {
                li.classList.add('is-folded');
                var src = li.firstElementChild;
                if (!src) { return; }
                var copy = /** @type {HTMLElement} */ (src.cloneNode(true));
                copy.className = '';
                copy.setAttribute('role', 'menuitem');
                copy.removeAttribute('data-tooltip');
                copy.removeAttribute('aria-current');
                menu.appendChild(copy);
            });
            details.appendChild(summary);
            details.appendChild(menu);
            more.appendChild(details);
            folded[0].before(more);
            if (window.htmx) { window.htmx.process(menu); }
            return more;
        }

        function foldCrumbs() {
            if (!crumbs) { return; }
            var list = crumbs.querySelector('.flute-shell__crumbs');
            if (!list) { return; }
            var old = list.querySelector('.flute-shell__crumb--more');
            if (old) { old.remove(); }
            var items = Array.prototype.slice.call(list.querySelectorAll(':scope > .flute-shell__crumb'));
            items.forEach(function (li) { li.classList.remove('is-folded'); });
            if (items.length < 2 || !crumbCut(items)) { return; }
            if (items.length > 2) {
                var more = fold(items.slice(1, -1));
                if (!crumbCut(items)) { return; }
                more.remove();
            }
            fold(items.slice(0, -1));
        }

        function tabCrumb() {
            if (!crumbs) { return; }
            var list = crumbs.querySelector('.flute-shell__crumbs');
            var here = crumbs.querySelector('[data-crumb-here] [data-shell-crumb]');
            var old = crumbs.querySelector('[data-crumb-tab]');
            if (old) { old.remove(); }
            if (!list || !here) { return; }
            var group = Array.prototype.find.call(
                document.querySelectorAll('#screen-container [data-flute-tabs]'),
                function (g) { return !g.closest('#modals-container, [data-flute-surface], dialog'); }
            );
            var tab = group && group.querySelector('[data-flute-tab][aria-selected="true"], [data-flute-tab].is-active');
            here.toggleAttribute('data-crumb-parent', !!tab);
            if (!tab) { here.setAttribute('aria-current', 'page'); return; }
            here.removeAttribute('aria-current');
            here.setAttribute('role', 'link');
            here.setAttribute('tabindex', '0');
            var label = tab.querySelector('.flute-tabs__tab-label, .flute-settings__navlabel') || tab;
            var li = document.createElement('li');
            var span = document.createElement('span');
            li.className = 'flute-shell__crumb';
            li.setAttribute('data-crumb-tab', '');
            span.className = 'flute-shell__crumb-current';
            span.setAttribute('aria-current', 'page');
            span.textContent = label.textContent.trim();
            li.appendChild(span);
            list.appendChild(li);
        }

        /** @param {Event} e */
        function firstTab(e) {
            var t = /** @type {Element} */ (e.target);
            var here = t.closest && t.closest('[data-crumb-parent]');
            var key = /** @type {KeyboardEvent} */ (e).key;
            if (!here || (e.type === 'keydown' && key !== 'Enter' && key !== ' ')) { return; }
            e.preventDefault();
            var first = document.querySelector('#screen-container [data-flute-tabs] [data-flute-tab]');
            if (first) { /** @type {HTMLElement} */ (first).click(); }
        }

        if (crumbs) {
            crumbs.addEventListener('click', firstTab);
            crumbs.addEventListener('keydown', firstTab);
            var barStart = crumbs.closest('.flute-shell__bar-start');
            if (barStart && 'ResizeObserver' in window) { new ResizeObserver(foldCrumbs).observe(barStart); }
            var main = document.getElementById('admin-content');
            if (main && window.MutationObserver) {
                new MutationObserver(function (records) {
                    if (records.some(function (r) { return /** @type {Element} */ (r.target).hasAttribute('data-flute-tab'); })) { syncTabCrumb(); }
                }).observe(main, { subtree: true, attributes: true, attributeFilter: ['aria-selected'] });
            }
        }

        function syncTitle() {
            var t = document.querySelector('#screen-container [data-shell-title]');
            if (t) { document.title = t.getAttribute('data-shell-title') || document.title; }
        }

        document.body.addEventListener('htmx:pushedIntoHistory', function () { syncActive(); syncTitle(); });
        document.body.addEventListener('htmx:replacedInHistory', syncActive);
        document.body.addEventListener('htmx:afterSettle', function () { syncActive(); syncTitle(); });
        window.addEventListener('popstate', function () { syncActive(); syncTitle(); });

        syncCrumb();
    })();

    (function () {
        var KEY = 'flute-admin-recents';

        function read() {
            try { return JSON.parse(localStorage.getItem(KEY) || '[]') || []; } catch (e) { return []; }
        }

        function activeLabel() {
            var tab = document.querySelector('.flute-page-tabs .flute-list-tabs__tab.is-active span');
            if (tab) { return (tab.textContent || '').trim(); }
            var el = document.querySelector('.flute-shell__menu-item.is-active .flute-shell__menu-label');
            if (el) { return (el.textContent || '').trim(); }
            return (document.title || '').split(' - ')[0].trim();
        }

        function record() {
            var href = window.location.pathname;
            if (href.indexOf('/admin') !== 0 || href === '/admin') { return; }
            var label = activeLabel();
            if (!label) { return; }
            var items = read().filter(/** @param {{ href: string }} i */ function (i) { return i.href !== href; });
            items.unshift({ href: href, label: label });
            try { localStorage.setItem(KEY, JSON.stringify(items.slice(0, 8))); } catch (e) { /* private mode */ }
        }

        record();
        document.body.addEventListener('htmx:afterSwap', function (e) {
            var t = /** @type {HTMLElement} */ (e.target);
            if (!t || t.id !== 'screen-container') { return; }
            setTimeout(record, 0);
        });
        window.addEventListener('popstate', function () { setTimeout(record, 0); });
    })();
})();
