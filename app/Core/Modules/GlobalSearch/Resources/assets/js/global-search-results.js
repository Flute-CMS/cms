// @ts-check
/** Global search, querying: debounced requests, the result list and its empty, unavailable and loading states. */
(function () {
    'use strict';

    const ns = (window.__fluteGlobalSearch = window.__fluteGlobalSearch
        || /** @type {FluteGlobalSearchNs} */ ({ parts: {}, st: /** @type {FluteGlobalSearchState} */ ({}) }));
    const st = ns.st;
    if (ns.parts.results) return;

    const SEARCH_ENDPOINT = 'api/search/global';
    const DEBOUNCE_MS = 150;
    const MIN_LENGTH = 2;

    /** @param {string} term */
    function applySuggestion(term) {
        if (!st.searchInput) return;
        st.searchInput.value = term;
        updateClearButton();
        st.searchInput.focus();
        onInput();
    }

    function cancelSearch() {
        if (st.debounceTimer) {
            clearTimeout(st.debounceTimer);
            st.debounceTimer = null;
        }
        if (st.abortController) {
            st.abortController.abort();
            st.abortController = null;
        }
        setLoading(false);
    }

    function clearInput() {
        cancelSearch();
        if (st.searchInput) st.searchInput.value = '';
        st.selectedIndex = -1;
        st.flatItems = [];
        st.lastResults = [];
        updateClearButton();

        // While open, keep the pinned category and fall back to browsing it;
        // once closed, reset to the landing screen for the next open.
        if (st.searchModal?.getAttribute('aria-hidden') === 'false') {
            refreshList();
            return;
        }

        ns.applyFilter('all');
        showEmpty();
    }

    function updateClearButton() {
        const hasValue = st.searchInput && st.searchInput.value.length > 0;
        st.searchField?.setAttribute('data-empty', hasValue ? 'false' : 'true');
    }

    function showEmpty() {
        if (st.searchEmpty) st.searchEmpty.style.display = '';
        if (st.searchNoResults) st.searchNoResults.style.display = 'none';
        if (st.searchUnavailable) st.searchUnavailable.style.display = 'none';
        if (st.searchResults) st.searchResults.innerHTML = '';
        ns.renderRecents();
        ns.collectLanding();
        syncFilled();
    }

    function showNoResults() {
        if (st.searchEmpty) st.searchEmpty.style.display = 'none';
        if (st.searchNoResults) st.searchNoResults.style.display = '';
        if (st.searchUnavailable) st.searchUnavailable.style.display = 'none';
        if (st.searchResults) st.searchResults.innerHTML = '';
        if (st.recentsSection) st.recentsSection.hidden = true;
        clearSelection();
        syncFilled();
    }

    function clearSelection() {
        st.flatItems = [];
        st.selectedIndex = -1;
        ns.setPreview(null);
    }

    /** @param {string|null} message */
    function showUnavailable(message) {
        if (st.searchEmpty) st.searchEmpty.style.display = 'none';
        if (st.searchNoResults) st.searchNoResults.style.display = 'none';
        if (st.searchUnavailable) st.searchUnavailable.style.display = '';
        if (st.searchResults) st.searchResults.innerHTML = '';
        clearSelection();

        if (message && st.searchUnavailable) {
            const p = st.searchUnavailable.querySelector('p');
            if (p) p.textContent = message;
        }
        syncFilled();
    }

    function showResults() {
        if (st.searchEmpty) st.searchEmpty.style.display = 'none';
        if (st.searchNoResults) st.searchNoResults.style.display = 'none';
        if (st.searchUnavailable) st.searchUnavailable.style.display = 'none';
        if (st.recentsSection) st.recentsSection.hidden = true;
        syncFilled();
    }

    // The dropdown shows its box only with something in it. A flag, not `:has()` on the box: that one made
    // every DOM change of any page restyle the whole document.
    function syncFilled() {
        const filled = !!(st.searchResults && st.searchResults.childElementCount > 0)
            || !!(st.searchNoResults && st.searchNoResults.style.display !== 'none');
        st.searchModal?.querySelector('.global-search__container')?.toggleAttribute('data-filled', filled);
    }

    /** @param {boolean} loading */
    function setLoading(loading) {
        st.searchSpinner?.classList.toggle('active', loading);
    }

    function onInput() {
        updateClearButton();

        const value = (st.searchInput?.value || '').trim();

        if (st.debounceTimer) clearTimeout(st.debounceTimer);
        if (st.abortController) st.abortController.abort();

        if (value.length < MIN_LENGTH) {
            // A selected category browses its own items instead of falling back
            // to the landing screen — like Mobbin's category switch.
            if (st.currentFilter !== 'all') {
                st.debounceTimer = setTimeout(() => doSearch(''), DEBOUNCE_MS);
                return;
            }
            showEmpty();
            st.selectedIndex = -1;
            st.flatItems = [];
            setLoading(false);
            return;
        }

        st.debounceTimer = setTimeout(() => doSearch(value), DEBOUNCE_MS);
    }

    // Re-runs the current view after a category change: query → search,
    // empty query → browse the category (or the landing screen for "all").
    function refreshList() {
        if (st.debounceTimer) clearTimeout(st.debounceTimer);
        if (st.abortController) st.abortController.abort();

        const value = (st.searchInput?.value || '').trim();

        if (value.length >= MIN_LENGTH) {
            doSearch(value);
            return;
        }

        if (st.currentFilter === 'all') {
            showEmpty();
            st.selectedIndex = -1;
            st.flatItems = [];
            setLoading(false);
            return;
        }

        doSearch('');
    }

    // An empty query with a provider pinned asks the API to browse that provider.
    /** @param {string} query */
    async function doSearch(query) {
        setLoading(true);

        st.abortController = new AbortController();

        try {
            const params = new URLSearchParams();
            if (query) {
                params.set('q', query);
            }
            if (st.currentFilter !== 'all') {
                params.set('providers', st.currentFilter);
            }

            const response = await fetch(u(SEARCH_ENDPOINT + '?' + params.toString()), {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: st.abortController.signal
            });

            let data = null;
            try {
                data = await response.json();
            } catch (e) {
                data = null;
            }

            if (!response.ok) {
                showUnavailable((data && data.error) ? data.error : null);
                return;
            }

            if (data && data.error) {
                showUnavailable(data.error);
                return;
            }

            st.lastResults = data.results || [];
            
            renderResults(st.lastResults);
        } catch (err) {
            if (/** @type {Error} */ (err).name !== 'AbortError') {
                console.error('Search error:', err);
                showUnavailable(null);
            }
        } finally {
            setLoading(false);
        }
    }

    /** @param {FluteGlobalSearchItem[]} results */
    function renderResults(results) {
        if (!st.searchResults || !(st.groupTemplate instanceof HTMLTemplateElement) || !(st.itemTemplate instanceof HTMLTemplateElement)) {
            showUnavailable(null);
            return;
        }

        if (!results || results.length === 0) {
            showNoResults();
            st.flatItems = [];
            st.selectedIndex = -1;
            return;
        }

        showResults();

        /** @type {Record<string, FluteGlobalSearchItem[]>} */
        const grouped = {};
        results.forEach(item => {
            const key = item.providerTitle || item.provider || 'Results';
            if (!grouped[key]) grouped[key] = [];
            grouped[key].push(item);
        });

        const resultsEl = st.searchResults;
        resultsEl.innerHTML = '';
        st.flatItems = [];

        Object.entries(grouped).forEach(([title, items]) => {
            const groupEl = /** @type {DocumentFragment} */ (/** @type {HTMLTemplateElement} */ (st.groupTemplate).content.cloneNode(true));
            const groupDiv = groupEl.querySelector('[data-group]');
            if (!groupDiv) return;

            const groupTitle = groupDiv.querySelector('.global-search__group-title');
            const list = groupDiv.querySelector('.global-search__group-items');
            if (!groupTitle || !list) return;

            groupTitle.textContent = title;

            items.forEach(item => {
                const itemEl = /** @type {DocumentFragment} */ (/** @type {HTMLTemplateElement} */ (st.itemTemplate).content.cloneNode(true));
                const li = /** @type {HTMLElement|null} */ (itemEl.querySelector('[data-item]'));
                if (!li) return;

                const link = /** @type {HTMLAnchorElement|null} */ (li.querySelector('.global-search__item-link'));
                const iconWrap = li.querySelector('.global-search__item-icon');
                const titleEl = li.querySelector('.global-search__item-title');
                const subtitleEl = li.querySelector('.global-search__item-subtitle');
                if (!link || !iconWrap || !titleEl || !subtitleEl) return;

                link.href = item.url || '#';
                link.setAttribute('hx-boost', 'true');
                link.setAttribute('hx-push-url', 'true');
                link.setAttribute('hx-target', '#main');
                link.setAttribute('hx-swap', 'outerHTML transition:true');
                link.addEventListener('click', () => {
                    ns.pushRecent(item.url || '', item.title || '');
                    ns.close(false);
                }, { capture: true });
                if (typeof htmx !== 'undefined' && htmx.process) {
                    htmx.process(link);
                }

                // Profiles render their own avatar markup so the equipped frame
                // shows in the row, not just in the preview.
                const rowHtml = item.meta && item.meta.card ? item.meta.card.rowHtml : null;

                if (rowHtml) {
                    iconWrap.innerHTML = rowHtml;
                    iconWrap.classList.add('global-search__item-icon--avatar');
                } else if (item.image) {
                    const thumb = document.createElement('img');
                    thumb.alt = '';
                    thumb.loading = 'lazy';
                    thumb.onerror = () => {
                        if (item.iconHtml) {
                            iconWrap.innerHTML = item.iconHtml;
                        } else {
                            iconWrap.classList.add('global-search__item-icon--hidden');
                        }
                    };
                    thumb.src = item.image;
                    iconWrap.replaceChildren(thumb);
                } else if (item.iconHtml) {
                    iconWrap.innerHTML = item.iconHtml;
                    if (item.meta && item.meta.card) {
                        iconWrap.classList.add('global-search__item-icon--round');
                    }
                } else {
                    iconWrap.classList.add('global-search__item-icon--hidden');
                }

                titleEl.innerHTML = highlightMatch(item.title || '', st.searchInput?.value || '');
                subtitleEl.textContent = item.subtitle || '';

                if (st.isDropdown) {
                    li.id = 'global-search-option-' + (++st.optionSeq);
                    li.setAttribute('role', 'option');
                    li.setAttribute('aria-selected', 'false');
                }

                st.flatItems.push({ el: li, link, data: item });
                list.appendChild(li);
            });

            resultsEl.appendChild(groupDiv);
        });

        st.selectedIndex = 0;
        ns.updateSelection();
        syncFilled();
    }

    /** @param {string} text @param {string} query @returns {string} */
    function highlightMatch(text, query) {
        if (!query || query.length < 2) return escapeHtml(text);
        
        const escaped = escapeHtml(text);
        const queryEscaped = escapeHtml(query);
        const regex = new RegExp('(' + queryEscaped.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi');
        
        return escaped.replace(regex, '<mark>$1</mark>');
    }

    // Shared with the admin runtime — see Core/Template/Resources/js/flute-bridge.js.
    // Resolved on call: a layout may load the bridge after this deferred script.
    const escapeHtml = (/** @type {unknown} */ value) => /** @type {FluteBridge} */ (window.Flute).escapeHtml(value);

    /** @param {Element} container */
    function processIcons(container) {
        if (typeof htmx !== 'undefined' && htmx.process) {
            htmx.process(container);
        }
    }

    ns.applySuggestion = applySuggestion;
    ns.cancelSearch = cancelSearch;
    ns.clearInput = clearInput;
    ns.updateClearButton = updateClearButton;
    ns.showEmpty = showEmpty;
    ns.showNoResults = showNoResults;
    ns.clearSelection = clearSelection;
    ns.showUnavailable = showUnavailable;
    ns.showResults = showResults;
    ns.syncFilled = syncFilled;
    ns.setLoading = setLoading;
    ns.onInput = onInput;
    ns.refreshList = refreshList;
    ns.doSearch = doSearch;
    ns.renderResults = renderResults;
    ns.highlightMatch = highlightMatch;
    ns.processIcons = processIcons;
    ns.parts.results = true;
    if (ns.boot) ns.boot();
})();
