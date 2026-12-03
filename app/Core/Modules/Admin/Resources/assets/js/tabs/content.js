// @ts-check
/** @param {Element | null} tabContentEl */
function onTabActivated(tabContentEl) {
    if (!tabContentEl) return;
    reinitializeComponents(tabContentEl);
}

/**
 * @param {HTMLElement | null | undefined} container
 * @returns {HTMLElement | null}
 */
function getTabsContentContainer(container) {
    if (!container) return null;

    const tabsId = container.dataset.tabsId;
    if (!tabsId) return null;

    const inside = /** @type {HTMLElement | null} */ (container.querySelector(`.tabs-content[data-name="${tabsId}"]`));
    if (inside) return inside;

    const parent = container.parentElement;
    if (!parent) return null;

    return /** @type {HTMLElement | null} */ (
        parent.querySelector(`.tabs-content[data-name="${tabsId}"]`) ||
        (parent.parentElement
            ? parent.parentElement.querySelector(`.tabs-content[data-name="${tabsId}"]`)
            : null) ||
        document.querySelector(`.tabs-content[data-name="${tabsId}"]`)
    );
}

/**
 * @param {Element | null} wrapper
 * @param {string | undefined} tabId
 * @returns {HTMLElement | null}
 */
function findTabContent(wrapper, tabId) {
    if (!wrapper || !tabId) return null;

    try {
        return /** @type {HTMLElement | null} */ (
            wrapper.querySelector(`:scope > #${CSS.escape(tabId)}`) ||
            wrapper.querySelector(`#${CSS.escape(tabId)}`)
        );
    } catch (e) {
        return /** @type {HTMLElement | null} */ (wrapper.querySelector('#' + tabId));
    }
}

/**
 * @param {HTMLElement | null} container
 * @param {WeakSet<Element>} [guard]
 */
function initializeTabContents(container, guard) {
    if (!container) return;

    guard = guard || new WeakSet();
    if (guard.has(container)) return;
    guard.add(container);

    const activeTabItem = container.querySelector('.tab-item.active');
    if (!activeTabItem) return;

    const activeTabLink = activeTabItem.querySelector('a');
    if (!activeTabLink) return;

    const tabId = activeTabLink.dataset.tabId;
    if (!tabId) return;

    const tabsId = container.dataset.tabsId;
    if (!tabsId) return;

    const tabsContentContainer = getTabsContentContainer(container);

    if (tabsContentContainer) {
        const tabContents = /** @type {NodeListOf<HTMLElement>} */ (
            tabsContentContainer.querySelectorAll(':scope > .tab-content')
        );
        tabContents.forEach(function (tabContent) {
            tabContent.classList.remove('active');
            tabContent.style.display = 'none';
        });

        const targetTab =
            findTabContent(tabsContentContainer, tabId) ||
            document.getElementById(tabId);
        if (targetTab) {
            targetTab.classList.add('active');
            targetTab.style.display = '';
            try {
                if (!targetTab.classList.contains('lazy-content')) {
                    targetTab.setAttribute('data-tab-loaded', '1');
                }
            } catch (_) { }

            const paramKey = getQueryParamKeyForContainer(container);
            const tabSlug = getTabSlugFromTabId(tabId);
            if (paramKey && tabSlug) {
                updateUrlQueryParam(paramKey, tabSlug);
            }

            initializeNestedTabs(targetTab, guard);
            onTabActivated(targetTab);
        }
    }
}

/**
 * @param {Element | null} element
 * @param {WeakSet<Element>} guard
 */
function initializeNestedTabs(element, guard) {
    if (!element) return;

    const nestedContainers = /** @type {NodeListOf<HTMLElement>} */ (element.querySelectorAll('.tabs-container'));

    nestedContainers.forEach((nestedContainer) => {
        updateUnderline(nestedContainer);
        initializeTabContents(nestedContainer, guard);

        initializeLazyNestedTabs(nestedContainer);
    });
}

/** @param {HTMLElement | null} container */
function initializeLazyNestedTabs(container) {
    if (!container) return;

    const activeTabItem = container.querySelector('.tab-item.active');
    if (!activeTabItem) return;

    const activeTabLink = /** @type {HTMLElement | null} */ (activeTabItem.querySelector('a[hx-get]'));
    if (!activeTabLink) return;

    const tabId = activeTabLink.dataset.tabId;
    const wrapper = getTabsContentContainer(container);
    const targetElement =
        (wrapper ? findTabContent(wrapper, tabId) : null) ||
        document.getElementById(/** @type {string} */ (tabId));

    if (targetElement && targetElement.classList.contains('lazy-content')) {
        const targetSelector = activeTabLink.getAttribute('hx-target');
        const actualTarget = targetSelector ? document.querySelector(targetSelector) : targetElement;

        if (!actualTarget) {
            console.warn('HTMX target not found:', targetSelector || '#' + tabId);
            return;
        }

        if (activeTabLink.hasAttribute('hx-trigger') && /** @type {string} */ (activeTabLink.getAttribute('hx-trigger')).includes('load')) {
            if (typeof htmx !== 'undefined') {
                htmx.trigger(activeTabLink, 'load');
            }
        } else {
            if (typeof htmx !== 'undefined') {
                const url = /** @type {string} */ (activeTabLink.getAttribute('hx-get'));
                const target = activeTabLink.getAttribute('hx-target') || '#' + tabId;
                const swap = activeTabLink.getAttribute('hx-swap') || 'innerHTML';

                htmx.ajax('GET', url, {
                    target: target,
                    swap: swap
                }).catch(error => {
                    console.error('HTMX request failed for nested tab:', error);
                });
            }
        }
    }
}

function processAllTabs() {
    const processContainer = (/** @type {HTMLElement} */ container) => {
        updateUnderline(container);
        initializeTabContents(container);
    };

    const rootContainers = /** @type {NodeListOf<HTMLElement>} */ (
        document.querySelectorAll('.tabs-container:not(.tabs-container .tabs-container)')
    );
    rootContainers.forEach(processContainer);

    const allContainers = /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('.tabs-container'));
    allContainers.forEach(container => {
        if (!container.classList.contains('processed')) {
            processContainer(container);
            container.classList.add('processed');
        }
    });

    setTimeout(() => {
        allContainers.forEach(container => {
            container.classList.remove('processed');
        });
    }, 100);
}

