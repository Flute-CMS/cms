// @ts-check
/** Global search, recently visited pages: kept in localStorage, drawn on the landing screen. */
(function () {
    'use strict';

    const ns = (window.__fluteGlobalSearch = window.__fluteGlobalSearch
        || /** @type {FluteGlobalSearchNs} */ ({ parts: {}, st: /** @type {FluteGlobalSearchState} */ ({}) }));
    const st = ns.st;
    if (ns.parts.recents) return;

    const RECENTS_KEY = 'flute-search-recents';
    const RECENTS_MAX = 5;

    /** @returns {Array<{ url: string, title: string }>} */
    function readRecents() {
        try {
            const raw = JSON.parse(localStorage.getItem(RECENTS_KEY) || '[]');
            if (!Array.isArray(raw)) return [];
            const current = location.pathname + location.search;
            const seen = new Set();
            return raw.filter(i => {
                if (!i || typeof i.url !== 'string' || typeof i.title !== 'string') return false;
                if (new URL(i.url, location.href).origin !== location.origin) return false;
                if (i.url === current) return false;
                // Different urls can share a title (error pages, paginated views).
                const key = i.title.trim().toLowerCase();
                if (key === '' || seen.has(key)) return false;
                seen.add(key);
                return true;
            }).slice(0, RECENTS_MAX);
        } catch (e) {
            return [];
        }
    }

    /** @param {string} url @param {string} title */
    function pushRecent(url, title) {
        if (!url || !title) return;
        try {
            let list = JSON.parse(localStorage.getItem(RECENTS_KEY) || '[]');
            if (!Array.isArray(list)) list = [];
            list = list.filter((/** @type {{ url?: unknown }|null} */ i) => i && i.url !== url);
            list.unshift({ url, title });
            localStorage.setItem(RECENTS_KEY, JSON.stringify(list.slice(0, RECENTS_MAX)));
        } catch (e) { /* storage unavailable */ }
    }

    function trackVisit() {
        // Error pages are noise in the recents strip.
        if (document.querySelector('.err-page')) return;
        const title = (document.title || '').split(/[|–—]/)[0].trim();
        pushRecent(location.pathname + location.search, title || location.pathname);
    }

    /** @param {Element} el */
    function rememberLink(el) {
        const url = el.getAttribute('href');
        const title = (el.querySelector('.global-search__quick-label, .global-search__action-label')?.textContent
            || el.textContent || '').trim();
        if (url) pushRecent(url, title);
    }

    function renderRecents() {
        if (!st.recentsSection || !st.recentsChips) return;
        const recents = readRecents();
        if (recents.length === 0) {
            st.recentsSection.hidden = true;
            st.recentsChips.innerHTML = '';
            return;
        }
        const iconTpl = document.getElementById('global-search-recent-icon');
        st.recentsChips.innerHTML = '';
        recents.forEach(item => {
            const a = document.createElement('a');
            a.className = 'global-search__row';
            a.href = item.url;
            a.setAttribute('hx-boost', 'true');
            a.setAttribute('hx-target', '#main');
            a.setAttribute('hx-swap', 'outerHTML transition:true');
            a.setAttribute('data-gs-title', item.title);
            a.setAttribute('data-gs-sub', item.url);

            const icon = document.createElement('span');
            icon.className = 'global-search__row-icon';
            if (iconTpl instanceof HTMLTemplateElement) icon.appendChild(iconTpl.content.cloneNode(true));

            const label = document.createElement('span');
            label.className = 'global-search__row-label';
            label.textContent = item.title;

            const hint = document.createElement('span');
            hint.className = 'global-search__item-hint';
            hint.setAttribute('aria-hidden', 'true');
            hint.textContent = '\u23CE';

            a.append(icon, label, hint);
            /** @type {HTMLElement} */ (st.recentsChips).appendChild(a);
            if (typeof htmx !== 'undefined' && htmx.process) htmx.process(a);
        });
        st.recentsSection.hidden = false;
    }

    ns.readRecents = readRecents;
    ns.pushRecent = pushRecent;
    ns.trackVisit = trackVisit;
    ns.rememberLink = rememberLink;
    ns.renderRecents = renderRecents;
    ns.parts.recents = true;
    if (ns.boot) ns.boot();
})();
