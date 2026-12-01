// @ts-check

(function () {
    'use strict';

    const ns = (window.__fluteGlobalSearch = window.__fluteGlobalSearch
        || /** @type {FluteGlobalSearchNs} */ ({ parts: {}, st: /** @type {FluteGlobalSearchState} */ ({}) }));
    const st = ns.st;
    if (ns.parts.entry) return;
    ns.parts.entry = true;

    Object.assign(st, {
        searchModal: null,
        searchField: null,
        searchInput: null,
        modalSearchInput: null,
        triggerInput: null,
        searchResults: null,
        searchEmpty: null,
        searchNoResults: null,
        searchUnavailable: null,
        searchSpinner: null,
        searchClear: null,
        searchFilters: null,
        groupTemplate: null,
        itemTemplate: null,
        recentsSection: null,
        recentsChips: null,
        previewEmpty: null,
        previewCard: null,
        previewVisual: null,
        previewTitle: null,
        previewSub: null,
        previewMeta: null,
        previewBanner: null,
        previewEffect: null,
        debounceTimer: null,
        abortController: null,
        selectedIndex: -1,
        flatItems: [],
        currentFilter: 'all',
        lastResults: [],
        availableProviders: [],
        providersLoaded: false,
        activeTrigger: null,
        isDropdown: false,
        optionSeq: 0,
        initialized: false,
    });

    function bindTriggers() {
        // A repainted shell brings a new dropdown input: pick it up and wire it once.
        st.triggerInput = /** @type {HTMLInputElement|null} */ (document.getElementById('global-search-trigger-input'));
        if (st.triggerInput && !st.triggerInput.dataset.gsBound) {
            st.triggerInput.dataset.gsBound = '1';
            st.triggerInput.addEventListener('focus', () => {
                if (st.searchModal?.getAttribute('aria-hidden') !== 'false') open();
            });
            st.triggerInput.addEventListener('input', () => {
                if (st.searchModal?.getAttribute('aria-hidden') !== 'false') open();
                if (st.searchInput === st.triggerInput) ns.onInput();
            });
        }

        /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-global-search-open]')).forEach(el => {
            if (el.dataset.gsBound) return;
            el.dataset.gsBound = '1';
            el.addEventListener('click', open);
            el.addEventListener('keydown', (e) => {
                if (e.target instanceof HTMLElement && e.target.tagName === 'INPUT') return;
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    open(e);
                }
            });
        });

        /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-global-search-close]')).forEach(el => {
            if (el.dataset.gsBound) return;
            el.dataset.gsBound = '1';
            el.addEventListener('click', close);
        });
    }

    function init() {
        st.searchModal = document.getElementById('global-search');
        if (!st.searchModal) return;

        // Triggers can be re-rendered by htmx swaps; (re)bind them every pass.
        // The heavy one-time setup below must NOT run twice, or it duplicates
        // document listeners and clobbers flatItems mid-search.
        bindTriggers();
        if (st.initialized) return;
        st.initialized = true;

        st.modalSearchInput = /** @type {HTMLInputElement|null} */ (document.getElementById('global-search-input'));
        st.searchInput = st.modalSearchInput;
        st.searchField = st.searchInput?.closest('[data-field-root]') || null;
        st.searchResults = document.getElementById('global-search-results');
        st.searchEmpty = document.getElementById('global-search-empty');
        st.searchNoResults = document.getElementById('global-search-no-results');
        st.searchUnavailable = document.getElementById('global-search-unavailable');
        st.searchSpinner = st.searchModal.querySelector('.global-search__spinner');
        st.searchClear = st.searchModal.querySelector('[data-global-search-clear]');
        st.searchFilters = document.getElementById('global-search-filters');
        st.groupTemplate = document.getElementById('global-search-group-template');
        st.itemTemplate = document.getElementById('global-search-item-template');
        st.recentsSection = document.getElementById('global-search-recents');
        st.recentsChips = document.getElementById('global-search-recents-chips');
        st.previewEmpty = document.getElementById('global-search-preview-empty');
        st.previewCard = document.getElementById('global-search-preview-card');
        st.previewVisual = document.getElementById('global-search-preview-visual');
        st.previewTitle = document.getElementById('global-search-preview-title');
        st.previewSub = document.getElementById('global-search-preview-subtitle');
        st.previewMeta = document.getElementById('global-search-preview-meta');
        st.previewBanner = document.getElementById('global-search-preview-banner');
        st.previewEffect = document.getElementById('global-search-preview-effect');

        ns.trackVisit();

        st.searchModal.querySelectorAll('[data-global-search-suggest]').forEach(el => {
            el.addEventListener('click', () => ns.applySuggestion(el.getAttribute('data-global-search-suggest') || ''));
        });
        st.searchModal.querySelectorAll('[data-global-search-recent]').forEach(el => {
            el.addEventListener('click', () => ns.rememberLink(el));
        });
        st.searchEmpty?.addEventListener('click', (e) => {
            if (e.target instanceof Element && e.target.closest('a.global-search__row')) close(false);
        });

        st.searchModal.addEventListener('mouseover', ns.onItemHover);
        st.searchClear?.addEventListener('click', ns.clearInput);
        st.modalSearchInput?.addEventListener('input', () => {
            if (st.searchInput === st.modalSearchInput) ns.onInput();
        });
        st.searchFilters?.addEventListener('click', ns.onFilterClick);
        document.addEventListener('keydown', onKeyDown);
    }

    function dropdownConfigured() {
        return st.searchModal?.dataset.mode === 'dropdown';
    }

    function applyMode() {
        const desktop = window.matchMedia('(min-width: 769px)').matches;
        st.isDropdown = dropdownConfigured() && desktop;

        st.searchInput = (st.isDropdown && st.triggerInput) ? st.triggerInput : st.modalSearchInput;
        st.searchField = st.searchInput?.closest('[data-field-root]') || null;

        if (st.isDropdown) {
            st.searchModal?.setAttribute('aria-modal', 'false');
            st.searchInput?.setAttribute('role', 'combobox');
            st.searchInput?.setAttribute('aria-autocomplete', 'list');
            st.searchInput?.setAttribute('aria-controls', 'global-search-results');
            st.searchInput?.setAttribute('aria-haspopup', 'listbox');
            st.searchResults?.setAttribute('role', 'listbox');
        } else {
            st.searchModal?.setAttribute('aria-modal', 'true');
            ['role', 'aria-autocomplete', 'aria-controls', 'aria-haspopup', 'aria-expanded', 'aria-activedescendant']
                .forEach(attr => st.searchInput?.removeAttribute(attr));
            st.searchResults?.removeAttribute('role');
        }
    }

    function positionDropdown() {
        if (!st.searchModal) return;
        if (!st.activeTrigger) st.activeTrigger = document.querySelector('[data-global-search-open]');
        const container = st.searchModal.querySelector('.global-search__container');
        if (!(container instanceof HTMLElement) || !st.activeTrigger) return;

        const rect = st.activeTrigger.getBoundingClientRect();
        const gap = 8;
        const width = Math.min(520, window.innerWidth - 24);
        const left = Math.max(12, Math.min(rect.right - width, window.innerWidth - width - 12));

        container.style.width = width + 'px';
        container.style.left = left + 'px';
        container.style.top = (rect.bottom + gap) + 'px';
    }

    function onReposition() {
        if (!st.isDropdown || st.searchModal?.getAttribute('aria-hidden') !== 'false') return;
        const rect = st.activeTrigger?.getBoundingClientRect();
        if (!rect || rect.bottom < 0 || rect.top > window.innerHeight) {
            close();
            return;
        }
        positionDropdown();
    }

    /** @param {Event} e */
    function onOutsidePointer(e) {
        const container = st.searchModal?.querySelector('.global-search__container');
        if (!container || !(e.target instanceof Node)) return;
        if (container.contains(e.target)) return;
        if (st.activeTrigger && st.activeTrigger.contains(e.target)) return;
        close();
    }

    /** @param {Event} [e] */
    function open(e) {
        if (!st.searchModal) return;

        st.activeTrigger = (e && e.currentTarget instanceof HTMLElement)
            ? e.currentTarget
            : document.querySelector('[data-global-search-open]');

        if (st.triggerInput && st.activeTrigger === st.triggerInput) {
            st.activeTrigger = st.triggerInput.closest('.global-search-trigger') || st.activeTrigger;
        }

        applyMode();

        if (!st.isDropdown) {
            const container = st.searchModal.querySelector('.global-search__container');
            if (container instanceof HTMLElement) {
                container.style.left = '';
                container.style.top = '';
                container.style.width = '';
            }
        }

        st.searchModal.setAttribute('aria-hidden', 'false');

        if (st.isDropdown) {
            positionDropdown();
            document.addEventListener('pointerdown', onOutsidePointer, true);
            window.addEventListener('resize', onReposition);
            window.addEventListener('scroll', onReposition, true);
            st.searchInput?.setAttribute('aria-expanded', 'true');
        } else {
            document.body.classList.add('no-scroll');
        }

        ns.renderRecents();
        if (!(st.searchInput?.value || '').trim()) {
            ns.collectLanding();
        }
        setTimeout(() => st.searchInput?.focus(), 50);

        if (!st.providersLoaded) {
            ns.loadProviders();
        }
    }

    /** @param {boolean|Event} [reset] a click listener gets the event, which counts as true */
    function close(reset = true) {
        if (!st.searchModal) return;
        st.searchModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('no-scroll');

        document.removeEventListener('pointerdown', onOutsidePointer, true);
        window.removeEventListener('resize', onReposition);
        window.removeEventListener('scroll', onReposition, true);
        st.searchInput?.setAttribute('aria-expanded', 'false');

        const container = st.searchModal.querySelector('.global-search__container');
        if (container instanceof HTMLElement) {
            setTimeout(() => {
                if (/** @type {HTMLElement} */ (st.searchModal).getAttribute('aria-hidden') === 'true') {
                    container.style.left = '';
                    container.style.top = '';
                    container.style.width = '';
                }
            }, 320);
        }

        if (st.isDropdown && st.triggerInput) {
            st.triggerInput.blur();
        } else {
            st.activeTrigger?.focus?.();
        }

        ns.cancelSearch();
        if (reset) {
            ns.clearInput();
        }
    }

    /** @param {KeyboardEvent} e */
    function onKeyDown(e) {
        const isOpen = st.searchModal?.getAttribute('aria-hidden') === 'false';

        // Layout-independent: relies on physical key position (works for RU/FR/DE/etc.)
        if ((e.metaKey || e.ctrlKey) && e.code === 'KeyK') {
            e.preventDefault();
            if (isOpen) {
                close();
            } else {
                open();
            }
            return;
        }

        if (!isOpen) return;

        switch (e.key) {
            case 'Escape':
                e.preventDefault();
                close();
                break;

            case 'ArrowDown':
                e.preventDefault();
                if (st.flatItems.length > 0) {
                    st.selectedIndex = (st.selectedIndex + 1) % st.flatItems.length;
                    ns.updateSelection();
                }
                break;

            case 'ArrowUp':
                e.preventDefault();
                if (st.flatItems.length > 0) {
                    st.selectedIndex = (st.selectedIndex - 1 + st.flatItems.length) % st.flatItems.length;
                    ns.updateSelection();
                }
                break;

            case 'Enter':
                e.preventDefault();
                if (st.selectedIndex >= 0 && st.flatItems[st.selectedIndex]?.link) {
                    st.flatItems[st.selectedIndex].link.click();
                }
                break;

            case 'Tab':
                e.preventDefault();
                ns.cycleFilter(e.shiftKey ? -1 : 1);
                break;
        }
    }

    ns.open = open;
    ns.close = close;

    // The parts may arrive in any order when a swap brings the trigger in.
    ns.boot = function () {
        const p = ns.parts;
        if (ns.booted || !p.filters || !p.recents || !p.preview || !p.results) return;
        ns.booted = true;

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }

        document.addEventListener('htmx:afterSwap', init);
        document.addEventListener('htmx:afterSettle', init);
        document.addEventListener('studio:zone-painted', init);
    };
    ns.boot();
})();
