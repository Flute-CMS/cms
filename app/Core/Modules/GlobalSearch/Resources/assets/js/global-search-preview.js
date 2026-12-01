// @ts-check
/** Global search, the selection and its preview card. */
(function () {
    'use strict';

    const ns = (window.__fluteGlobalSearch = window.__fluteGlobalSearch
        || /** @type {FluteGlobalSearchNs} */ ({ parts: {}, st: /** @type {FluteGlobalSearchState} */ ({}) }));
    const st = ns.st;
    if (ns.parts.preview) return;

    /** @param {Event} e */
    function onItemHover(e) {
        const el = e.target instanceof Element
            ? e.target.closest('.global-search__item, .global-search__row')
            : null;
        if (!el) return;
        const idx = st.flatItems.findIndex(x => x.el === el);
        if (idx < 0 || idx === st.selectedIndex) return;
        st.selectedIndex = idx;
        updateSelection();
    }

    /** @param {FluteGlobalSearchItem|null} data */
    function setPreview(data) {
        if (!st.previewCard || !st.previewEmpty) return;
        if (!data) {
            st.previewCard.hidden = true;
            st.previewEmpty.hidden = false;
            return;
        }
        st.previewEmpty.hidden = true;
        st.previewCard.hidden = false;

        if (applyPreviewCardChrome(data)) {
            if (st.previewTitle) st.previewTitle.textContent = data.title || '';
            if (st.previewSub) st.previewSub.textContent = data.subtitle || '';
            renderPreviewMeta(data.meta && Array.isArray(data.meta.preview) ? data.meta.preview : null);
            return;
        }

        if (st.previewVisual) {
            if (data.image) {
                st.previewCard.classList.toggle('has-frame', data.provider === 'pages');
                const img = document.createElement('img');
                img.alt = '';
                img.loading = 'lazy';
                img.src = data.image;
                img.onerror = () => {
                    /** @type {HTMLElement} */ (st.previewCard).classList.remove('has-frame');
                    /** @type {HTMLElement} */ (st.previewVisual).classList.remove('has-image');
                    /** @type {HTMLElement} */ (st.previewVisual).innerHTML = data.iconHtml || '';
                };
                st.previewVisual.replaceChildren(img);
                st.previewVisual.classList.add('has-image');
            } else {
                st.previewCard.classList.remove('has-frame');
                st.previewVisual.innerHTML = data.iconHtml || '';
                st.previewVisual.classList.remove('has-image');
            }
        }
        if (st.previewTitle) st.previewTitle.textContent = data.title || '';
        if (st.previewSub) st.previewSub.textContent = data.subtitle || '';
        renderPreviewMeta(data.meta && Array.isArray(data.meta.preview) ? data.meta.preview : null);
        applyClientThumb(data);
    }

    // Profile chrome (banner + framed round avatar + equipped effect) for
    // providers that ship a `meta.card`. Returns false for plain results.
    /** @param {FluteGlobalSearchItem} data @returns {boolean} */
    function applyPreviewCardChrome(data) {
        const card = data.meta && data.meta.card ? data.meta.card : null;
        if (!st.previewCard) return false;

        st.previewCard.classList.toggle('has-profile', !!card);
        st.previewCard.classList.remove('has-frame');

        if (st.previewBanner) {
            st.previewBanner.hidden = !card;
            st.previewBanner.style.backgroundImage = card && card.banner ? 'url("' + encodeURI(card.banner) + '")' : '';
        }

        if (st.previewEffect) {
            st.previewEffect.hidden = !(card && card.effect);
            st.previewEffect.style.backgroundImage = card && card.effect ? 'url("' + encodeURI(card.effect) + '")' : '';
        }

        if (!card) {
            st.previewCard.removeAttribute('style');
            return false;
        }

        st.previewCard.setAttribute('style', card.themeStyle || '');

        if (st.previewVisual) {
            st.previewVisual.classList.remove('has-image');
            // Server-rendered avatar markup: carries the equipped frame overlay.
            st.previewVisual.innerHTML = card.avatarHtml || data.iconHtml || '';
        }

        return true;
    }

    // Overlay a client-captured page snapshot (from page-thumbs.js) when one is
    // cached for this page — takes precedence over og:image / the icon.
    /** @param {FluteGlobalSearchItem} data */
    function applyClientThumb(data) {
        if (!window.FluteSearchThumbs || !data || data.provider !== 'pages') return;
        let path;
        try {
            path = new URL(data.url || '', location.href).pathname;
        } catch (e) {
            return;
        }
        window.FluteSearchThumbs.get(path).then(img => {
            if (!img) return;
            // The selection may have moved on during the async lookup.
            if (!st.flatItems[st.selectedIndex] || st.flatItems[st.selectedIndex].data !== data) return;
            /** @type {HTMLElement} */ (st.previewCard).classList.add('has-frame');
            const el = document.createElement('img');
            el.alt = '';
            el.src = img;
            /** @type {HTMLElement} */ (st.previewVisual).replaceChildren(el);
            /** @type {HTMLElement} */ (st.previewVisual).classList.add('has-image');
        }).catch(() => {});
    }

    /** @param {Array<{ label?: unknown, value?: unknown }|null>|null} rows */
    function renderPreviewMeta(rows) {
        if (!st.previewMeta) return;
        st.previewMeta.replaceChildren();
        if (!rows || !rows.length) {
            st.previewMeta.hidden = true;
            return;
        }
        rows.forEach(row => {
            if (!row || row.value == null || row.value === '') return;
            const dt = document.createElement('dt');
            dt.textContent = row.label == null ? '' : String(row.label);
            const dd = document.createElement('dd');
            dd.textContent = String(row.value);
            /** @type {HTMLElement} */ (st.previewMeta).appendChild(dt);
            /** @type {HTMLElement} */ (st.previewMeta).appendChild(dd);
        });
        st.previewMeta.hidden = st.previewMeta.childNodes.length === 0;
    }

    function collectLanding() {
        st.flatItems = [];
        const rows = st.searchEmpty ? st.searchEmpty.querySelectorAll('.global-search__row') : [];
        rows.forEach(row => {
            const iconEl = row.querySelector('.global-search__row-icon');
            /** @type {FluteGlobalSearchItem} */
            const data = {
                title: row.getAttribute('data-gs-title') || '',
                subtitle: row.getAttribute('data-gs-sub') || '',
                iconHtml: iconEl ? iconEl.innerHTML : '',
                image: null,
                url: row.getAttribute('href') || '',
            };
            st.flatItems.push({ el: /** @type {HTMLElement} */ (row), link: /** @type {HTMLElement} */ (row), data });
        });
        st.selectedIndex = st.flatItems.length ? 0 : -1;
        updateSelection();
    }

    function updateSelection() {
        st.flatItems.forEach((item, i) => {
            const active = i === st.selectedIndex;
            item.el.classList.toggle('active', active);
            item.link.setAttribute('data-hovered', active ? 'true' : 'false');
            if (st.isDropdown) {
                item.el.setAttribute('aria-selected', active ? 'true' : 'false');
            }
        });

        setPreview(st.selectedIndex >= 0 && st.flatItems[st.selectedIndex] ? st.flatItems[st.selectedIndex].data : null);

        if (st.isDropdown) {
            const current = st.flatItems[st.selectedIndex]?.el;
            if (current && current.id) {
                st.searchInput?.setAttribute('aria-activedescendant', current.id);
            } else {
                st.searchInput?.removeAttribute('aria-activedescendant');
            }
        }

        if (st.selectedIndex >= 0 && st.flatItems[st.selectedIndex]) {
            st.flatItems[st.selectedIndex].el.scrollIntoView({
                block: 'nearest',
                behavior: 'smooth'
            });
        }
    }

    ns.onItemHover = onItemHover;
    ns.setPreview = setPreview;
    ns.applyPreviewCardChrome = applyPreviewCardChrome;
    ns.applyClientThumb = applyClientThumb;
    ns.renderPreviewMeta = renderPreviewMeta;
    ns.collectLanding = collectLanding;
    ns.updateSelection = updateSelection;
    ns.parts.preview = true;
    if (ns.boot) ns.boot();
})();
