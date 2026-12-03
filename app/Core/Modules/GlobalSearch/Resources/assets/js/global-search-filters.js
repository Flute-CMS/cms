// @ts-check
/** Global search, the category filters: loaded from the API, switched by click or Tab. */
(function () {
    'use strict';

    const ns = (window.__fluteGlobalSearch = window.__fluteGlobalSearch
        || /** @type {FluteGlobalSearchNs} */ ({ parts: {}, st: /** @type {FluteGlobalSearchState} */ ({}) }));
    const st = ns.st;
    if (ns.parts.filters) return;

    async function loadProviders() {
        if (st.providersLoaded) return;

        try {
            const response = await fetch(u('api/search/providers'), {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (response.ok) {
                const data = await response.json();
                st.availableProviders = data.providers || [];
                st.providersLoaded = true;
                renderFilters();
            }
        } catch (err) {
            console.warn('Failed to load search providers:', err);
        }
    }

    /** @param {HTMLElement} btn @param {boolean} active */
    function setFilterActive(btn, active) {
        btn.dataset.selected = active ? 'true' : 'false';
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
    }

    /** @param {string} filter @param {string} text @param {boolean} active @returns {HTMLButtonElement} */
    function createFilterButton(filter, text, active) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'global-search__filter';
        btn.setAttribute('role', 'tab');
        btn.dataset.filter = filter;

        const label = document.createElement('span');
        label.className = 'global-search__filter-label';
        label.textContent = text;

        btn.appendChild(label);
        setFilterActive(btn, active);
        return btn;
    }

    function renderFilters() {
        if (!st.searchFilters) return;

        const existingAllBtn = st.searchFilters.querySelector('[data-filter="all"]');
        const allText = existingAllBtn?.querySelector('.global-search__filter-label')?.textContent?.trim()
            || existingAllBtn?.textContent?.trim() || window.searchTranslations?.all || 'All';

        st.searchFilters.innerHTML = '';
        st.searchFilters.appendChild(createFilterButton('all', allText, true));

        st.availableProviders.forEach(provider => {
            /** @type {HTMLElement} */ (st.searchFilters).appendChild(createFilterButton(provider.key, provider.title, false));
        });

        updateFiltersScroll();
    }

    function updateFiltersScroll() {
        if (!st.searchFilters) return;

        const activeBtn = st.searchFilters.querySelector('.global-search__filter[data-selected="true"]');
        if (activeBtn) {
            activeBtn.scrollIntoView({ 
                behavior: 'smooth', 
                block: 'nearest', 
                inline: 'center' 
            });
        }
    }

    /** @param {string} filter */
    function applyFilter(filter) {
        st.currentFilter = filter;
        /** @type {NodeListOf<HTMLElement>|undefined} */ (st.searchFilters?.querySelectorAll('[data-filter]'))?.forEach(el => {
            setFilterActive(el, el.dataset.filter === filter);
        });
    }

    /** @param {Event} e */
    function onFilterClick(e) {
        if (!(e.target instanceof Element) || !st.searchFilters) return;

        const btn = /** @type {HTMLElement|null} */ (e.target.closest('[data-filter]'));
        if (!btn) return;

        const filter = /** @type {string} */ (btn.dataset.filter);
        if (filter === st.currentFilter) return;

        applyFilter(filter);
        updateFiltersScroll();
        ns.refreshList();

        st.searchInput?.focus();
    }

    /** @param {number} direction */
    function cycleFilter(direction) {
        const filterButtons = st.searchFilters?.querySelectorAll('[data-filter]');
        if (!filterButtons || filterButtons.length === 0) return;

        const filters = Array.from(filterButtons).map(el => /** @type {HTMLElement} */ (el).dataset.filter || '');
        const currentIdx = filters.indexOf(st.currentFilter);
        const nextIdx = (currentIdx + direction + filters.length) % filters.length;
        const nextFilter = filters[nextIdx];

        applyFilter(nextFilter);
        updateFiltersScroll();
        ns.refreshList();
    }

    ns.loadProviders = loadProviders;
    ns.setFilterActive = setFilterActive;
    ns.createFilterButton = createFilterButton;
    ns.renderFilters = renderFilters;
    ns.updateFiltersScroll = updateFiltersScroll;
    ns.applyFilter = applyFilter;
    ns.onFilterClick = onFilterClick;
    ns.cycleFilter = cycleFilter;
    ns.parts.filters = true;
    if (ns.boot) ns.boot();
})();
