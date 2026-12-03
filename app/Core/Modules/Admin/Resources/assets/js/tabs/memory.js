// @ts-check
// Remembering the open tab: keyed by path + tabs id, so a screen reopens where
// the user left it. An explicit `tab-<slug>` in the URL always wins.
const TAB_MEMORY_KEY = 'flute-admin-tabs';
const TAB_MEMORY_LIMIT = 40;

function readTabMemory() {
    try {
        return /** @type {Record<string, string>} */ (JSON.parse(/** @type {string} */ (localStorage.getItem(TAB_MEMORY_KEY))) || {});
    } catch (_) {
        return {};
    }
}

/** @param {HTMLElement} container */
function tabMemoryKey(container) {
    const tabsId = container.dataset.tabsId;
    if (!tabsId) return null;

    return window.location.pathname + '::' + tabsId;
}

/**
 * @param {HTMLElement} container
 * @param {string | null} tabSlug
 */
function rememberTab(container, tabSlug) {
    const key = tabMemoryKey(container);
    if (!key || !tabSlug) return;

    try {
        const store = readTabMemory();
        delete store[key];
        store[key] = tabSlug;

        const keys = Object.keys(store);
        for (let i = 0; i < keys.length - TAB_MEMORY_LIMIT; i++) {
            delete store[keys[i]];
        }

        localStorage.setItem(TAB_MEMORY_KEY, JSON.stringify(store));
    } catch (_) { }
}

function restoreRememberedTabs() {
    /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('.tabs-container')).forEach((container) => {
        if (container.dataset.tabRestored === '1') return;
        container.dataset.tabRestored = '1';

        const key = tabMemoryKey(container);
        const paramKey = getQueryParamKeyForContainer(container);
        if (!key || !paramKey) return;

        // The URL is authoritative: the server already rendered that tab.
        let fromUrl = null;
        try {
            fromUrl = new URL(window.location.href).searchParams.get(paramKey);
        } catch (_) { }

        if (fromUrl) {
            rememberTab(container, fromUrl);
            return;
        }

        const stored = readTabMemory()[key];
        if (!stored) return;

        const links = /** @type {NodeListOf<HTMLElement>} */ (container.querySelectorAll('.tabs-nav a[data-tab-id]'));
        for (const link of links) {
            if (getTabSlugFromTabId(link.dataset.tabId) !== stored) continue;
            if (/** @type {HTMLElement} */ (link.parentElement).classList.contains('active')) return;
            link.click();
            return;
        }
    });
}

/** @param {KeyboardEvent} e */
function handleTabKeydown(e) {
    const target = /** @type {Element} */ (e.target);
    const link = /** @type {HTMLElement | null} */ (target.closest ? target.closest('.tabs-nav a') : null);
    if (!link) return;

    const keys = ['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp', 'Home', 'End'];
    if (keys.indexOf(e.key) === -1) return;

    const container = link.closest('.tabs-container');
    if (!container) return;

    const vertical = container.classList.contains('vertical');
    const forward = vertical ? 'ArrowDown' : 'ArrowRight';
    const backward = vertical ? 'ArrowUp' : 'ArrowLeft';
    if (e.key !== 'Home' && e.key !== 'End' && e.key !== forward && e.key !== backward) return;

    const links = Array.from(
        /** @type {NodeListOf<HTMLElement>} */ (container.querySelectorAll('.tabs-nav > .tab-item:not(.is-disabled) > a')),
    );
    const index = links.indexOf(link);
    if (index === -1) return;

    let next = index;
    if (e.key === 'Home') next = 0;
    else if (e.key === 'End') next = links.length - 1;
    else if (e.key === forward) next = (index + 1) % links.length;
    else next = (index - 1 + links.length) % links.length;

    e.preventDefault();
    links[next].focus();
    links[next].click();
}

/** @param {string | null | undefined} tabId */
function getTabSlugFromTabId(tabId) {
    if (!tabId) return null;

    const raw = tabId.startsWith('tab__') ? tabId.slice('tab__'.length) : tabId;
    const separatorIndex = raw.indexOf('__');

    // New scheme: "<tabsSlug>__<tabSlug>" (tabsSlug itself may contain underscores)
    if (separatorIndex !== -1) {
        return raw.slice(separatorIndex + 2);
    }

    // Old scheme: "<tabSlug>"
    return raw;
}

/** @param {HTMLElement | null | undefined} container */
function getQueryParamKeyForContainer(container) {
    if (!container) return null;
    const tabsId = container.dataset.tabsId; // e.g. "tab__settings"
    if (!tabsId || !tabsId.startsWith('tab__')) return null;
    return 'tab-' + tabsId.slice('tab__'.length);
}

/**
 * @param {string | null} key
 * @param {string | null | undefined} value
 */
function updateUrlQueryParam(key, value) {
    if (!key) return;

    try {
        const url = new URL(window.location.href);
        if (value === null || value === undefined || value === '') {
            url.searchParams.delete(key);
        } else {
            url.searchParams.set(key, value);
        }
        url.searchParams.delete('yoyo-id');
        window.history.replaceState(window.history.state, '', url.toString());
    } catch (e) {
        // ignore
    }
}

