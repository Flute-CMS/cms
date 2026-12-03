// @ts-check
document.addEventListener('click', function (e) {
    const link = /** @type {HTMLElement | null} */ (/** @type {Element} */ (e.target).closest('.tabs-nav a'));
    if (!link) return;

    const container = /** @type {HTMLElement | null} */ (link.closest('.tabs-container'));
    if (!container) return;

    const hasHxGet = link.hasAttribute('hx-get');

    const tabsContentContainer = getTabsContentContainer(container);
    const tabId = link.dataset.tabId;
    // Race-guard: remember last intended tab (late HTMX responses won't override it)
    try {
        container.dataset.lastTabId = tabId || '';
    } catch (_) { }
    const tabSlug = getTabSlugFromTabId(tabId);
    const paramKey = getQueryParamKeyForContainer(container);

    // Persist active tab in the URL so Yoyo requests keep correct active tab after swap.
    if (paramKey && tabSlug) {
        updateUrlQueryParam(paramKey, tabSlug);
    }

    rememberTab(container, tabSlug);

    // Ensure Yoyo save receives the currently active top-level settings tab
    // even if Yoyo.url doesn't include query params (it often doesn't).
    if (paramKey === 'tab-settings' && tabSlug) {
        const screen = document.getElementById('screen-container');
        if (screen) {
            let hidden = /** @type {HTMLInputElement | null} */ (screen.querySelector('input[name="tab-settings"]'));
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'tab-settings';
                screen.appendChild(hidden);
            }
            hidden.value = tabSlug;
        }
    }

    const fallbackWrapper = (() => {
        if (tabsContentContainer) return tabsContentContainer;
        if (!tabId) return null;
        const el = document.getElementById(tabId);
        return el ? el.closest('.tabs-content') : null;
    })();

    const tabElForLoadCheck =
        (fallbackWrapper ? findTabContent(fallbackWrapper, tabId) : null) ||
        (tabId ? document.getElementById(tabId) : null);

    const isLoaded =
        !!tabElForLoadCheck &&
        tabElForLoadCheck.getAttribute('data-tab-loaded') === '1' &&
        !tabElForLoadCheck.classList.contains('lazy-content');

    if (hasHxGet && isLoaded) {
        e.preventDefault();
        e.stopPropagation();
    } else if (!hasHxGet) {
        e.preventDefault();
    }

    if (fallbackWrapper) {
        const tabContents = /** @type {NodeListOf<HTMLElement>} */ (
            fallbackWrapper.querySelectorAll(':scope > .tab-content')
        );
        tabContents.forEach(function (tabContent) {
            tabContent.classList.remove('active');
            tabContent.style.display = 'none';
        });

        const targetTab =
            findTabContent(fallbackWrapper, tabId) ||
            document.getElementById(/** @type {string} */ (tabId));
        if (targetTab) {
            targetTab.classList.add('active');
            targetTab.style.display = '';
            try {
                if (!targetTab.classList.contains('lazy-content')) {
                    targetTab.setAttribute('data-tab-loaded', '1');
                }
            } catch (_) { }

            initializeNestedTabs(targetTab, new WeakSet());
            onTabActivated(targetTab);
        }
    }

    const tabItems = container.querySelectorAll('.tab-item');
    tabItems.forEach(function (tabItem) {
        tabItem.classList.remove('active');
    });

    /** @type {HTMLElement} */ (link.parentElement).classList.add('active');

    // The thumb takes over this item, so the hover ghost has to step aside.
    const nav = link.closest('.tabs-nav');
    if (nav) hideHoverInk(nav);

    updateUnderline(container);

    handleTabsFix();
}, true);

// This single handler replaces individual htmx listeners that were previously
// scattered across popover.js, select.js, and input.js.  Using afterSettle
// (fires after DOM is fully updated) ensures the elements are ready.
if (typeof htmx !== 'undefined') {
    htmx.on('htmx:afterSettle', function (evt) {
        const event = /** @type {FluteAdminHtmxEvent} */ (evt);
        const target = /** @type {Element | null} */ (event.detail && event.detail.target
            ? event.detail.target
            : event.target);
        if (!target) return;

        // The dedup WeakSet inside reinitializeComponents prevents double work
        // when the afterSwap handler above already scheduled an init.
        reinitializeComponents(target);
    });
}
