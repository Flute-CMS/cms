// @ts-check
/** @type {ReturnType<typeof setTimeout> | undefined} */
let resizeTimeout;
window.addEventListener('resize', () => {
    clearTimeout(resizeTimeout);
    resizeTimeout = setTimeout(() => {
        handleTabsFix();
        document.querySelectorAll('.tabs-container').forEach(updateUnderline);
    }, 50);
}, { passive: true });

// One layout pass per frame, not per scroll event.
let tabsFixFrame = 0;
window.addEventListener('scroll', function () {
    if (tabsFixFrame) return;
    tabsFixFrame = requestAnimationFrame(function () {
        tabsFixFrame = 0;
        handleTabsFix();
    });
}, { passive: true });

document.addEventListener('keydown', handleTabKeydown);

document.addEventListener('DOMContentLoaded', function () {
    processAllTabs();
    handleTabsFix();
    restoreRememberedTabs();

    // Label metrics change once the webfont lands; the marker has to follow.
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(() => {
            document.querySelectorAll('.tabs-container').forEach(updateUnderline);
        }).catch(() => { });
    }
    try {
        const url = new URL(window.location.href);
        const tabSettings = url.searchParams.get('tab-settings');
        if (tabSettings) {
            const screen = document.getElementById('screen-container');
            if (screen) {
                let hidden = /** @type {HTMLInputElement | null} */ (screen.querySelector('input[name="tab-settings"]'));
                if (!hidden) {
                    hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'tab-settings';
                    screen.appendChild(hidden);
                }
                hidden.value = tabSettings;
            }
        }
    } catch (_) { }
});

if (typeof htmx !== 'undefined') {
    htmx.on('htmx:targetError', function (evt) {
        const event = /** @type {FluteAdminHtmxEvent} */ (evt);
        console.error('HTMX target error:', {
            target: event.detail.target,
            xhr: event.detail.xhr,
            element: event.target
        });

        const element = /** @type {HTMLElement} */ (event.target);
        const targetAttr = element.getAttribute('hx-target');
        const selectAttr = element.getAttribute('hx-select');

        if (selectAttr && !document.querySelector(/** @type {string} */ (targetAttr))) {
            const selectTarget = document.querySelector(selectAttr);
            if (selectTarget) {
                element.setAttribute('hx-target', selectAttr);
            }
        }
    });

    htmx.on('htmx:responseError', function (evt) {
        const event = /** @type {FluteAdminHtmxEvent} */ (evt);
        console.error('HTMX response error:', event.detail);
    });

    // Recovery: sometimes the request succeeds but the tab stays on skeleton
    // (usually because hx-select couldn't find the element to swap).
    // In that case, extract the desired element from the response and swap manually.
    htmx.on('htmx:afterRequest', function (evt) {
        const event = /** @type {FluteAdminHtmxEvent} */ (evt);
        try {
            const elt = event.detail.elt;
            const xhr = event.detail.xhr;
            if (!elt || !xhr) return;
            if (!elt.closest || !elt.closest('.tabs-nav')) return;

            const hxTarget = elt.getAttribute('hx-target');
            const hxSelect = elt.getAttribute('hx-select') || hxTarget;
            const url = elt.getAttribute('hx-get') || elt.getAttribute('href');

            if (!hxTarget || !hxSelect) return;

            const targetEl = document.querySelector(hxTarget);
            if (!targetEl) return;

            // Only intervene if we're still showing skeleton after a successful response.
            const ok = xhr.status >= 200 && xhr.status < 400;
            const hasSkeleton = !!targetEl.querySelector('.tab-skeleton-content');
            if (!ok || !hasSkeleton) return;

            const html = xhr.responseText || '';
            if (!html) return;

            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const selected = doc.querySelector(hxSelect);

            if (selected) {
                targetEl.outerHTML = selected.outerHTML;

                const newTarget = document.querySelector(hxTarget);
                if (newTarget) {
                    try { newTarget.classList.remove('lazy-content'); } catch (_) { }
                    try { newTarget.setAttribute('data-tab-loaded', '1'); } catch (_) { }

                    reinitializeComponents(newTarget);

                    try {
                        const tabsContainer = /** @type {HTMLElement | null} */ (newTarget.closest('.tabs-container'));
                        if (tabsContainer) {
                            updateUnderline(tabsContainer);
                            initializeTabContents(tabsContainer);
                        }
                    } catch (_) { }
                }
            } else if (url) {
                window.location.assign(url);
            }
        } catch (e) {
            // ignore
        }
    });

    htmx.on('htmx:beforeRequest', function (evt) {
        const event = /** @type {FluteAdminHtmxEvent} */ (evt);
        const target = event.detail.target;

        if (
            target &&
            target.classList.contains('tab-content') &&
            target.classList.contains('lazy-content')
        ) {
            // Keep the existing context-aware skeleton from the server if present,
            // otherwise fall back to the generic skeleton
            if (!target.querySelector('.tab-skeleton-content')) {
                target.innerHTML = generateTabSkeleton();
            }
        }
    });

    htmx.on('htmx:beforeSwap', function (evt) {
        const event = /** @type {FluteAdminHtmxEvent} */ (evt);
        const elt = event.detail.elt;
        if (!elt || !elt.closest || !elt.closest('.tabs-nav')) return;

        const hxSelect = elt.getAttribute('hx-select');
        const hxTarget = elt.getAttribute('hx-target');
        const url = elt.getAttribute('hx-get') || elt.getAttribute('href');

        if (!hxSelect || !hxTarget || !url) return;

        try {
            const html = event.detail.serverResponse;
            if (!html || typeof html !== 'string') return;

            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const selected = doc.querySelector(hxSelect);

            if (!selected) {
                try {
                    const targetEl = document.querySelector(hxTarget);
                    if (targetEl && targetEl.querySelector('.tab-skeleton-content')) {
                        targetEl.innerHTML = '';
                    }
                } catch (_) { }

                event.detail.shouldSwap = false;
                window.location.assign(url);
            }
        } catch (e) {
            // If parsing fails, don't block swap.
        }
    });

    htmx.on('htmx:abort', function (evt) {
        const event = /** @type {FluteAdminHtmxEvent} */ (evt);
        const elt = event.detail.elt;
        if (elt && elt.closest('.tabs-nav')) {
            const target = document.querySelector(/** @type {string} */ (elt.getAttribute('hx-target')));
            if (target && target.querySelector('.tab-skeleton-content')) {
                target.innerHTML = '';
            }
        }
    });
}

typeof htmx !== 'undefined' && htmx.on('htmx:afterSwap', function (evt) {
    const event = /** @type {FluteAdminHtmxEvent} */ (evt);
    let swappedElement = /** @type {HTMLElement} */ (
        event.detail && event.detail.target
            ? event.detail.target
            : event.target
    );

    try {
        if (swappedElement && swappedElement.id) {
            const live = document.getElementById(swappedElement.id);
            if (live) swappedElement = live;
        }
    } catch (_) { }

    if (swappedElement.classList.contains('tabs-container')) {
        updateUnderline(swappedElement);
        initializeTabContents(swappedElement);
        reinitializeComponents(swappedElement);
        return;
    }

    /** @type {NodeListOf<HTMLElement>} */ (swappedElement.querySelectorAll('.tabs-container')).forEach((container) => {
        updateUnderline(container);
        initializeTabContents(container);
    });

    /** @type {HTMLElement | null} */
    let tabContentEl = null;
    if (swappedElement && swappedElement.classList && swappedElement.classList.contains('tab-content')) {
        tabContentEl = swappedElement;
    } else {
        try {
            const trigger = event.detail ? event.detail.elt : null;
            const link = /** @type {HTMLElement | null} */ (trigger && trigger.closest ? trigger.closest('.tabs-nav a') : null);
            const tabId = link && link.dataset ? link.dataset.tabId : null;
            if (tabId) {
                const el = document.getElementById(tabId);
                if (el && el.classList && el.classList.contains('tab-content')) {
                    tabContentEl = el;
                }
            }
        } catch (_) { }
    }

    if (tabContentEl) {
        const contentEl = tabContentEl;
        const tabId = contentEl.id;
        try {
            contentEl.setAttribute('data-tab-loaded', '1');
            contentEl.classList.remove('lazy-content');
        } catch (_) { }

        const headingLink = document.querySelector(
            `.tabs-nav a[data-tab-id="${tabId}"]`,
        );
        if (!headingLink) {
            reinitializeComponents(swappedElement);
            return;
        }

        const tabsContainer = /** @type {HTMLElement} */ (headingLink.closest('.tabs-container'));
        try {
            const lastTabId = tabsContainer?.dataset?.lastTabId;
            if (lastTabId && lastTabId !== tabId) {
                contentEl.classList.remove('active');
                contentEl.style.display = 'none';
                return;
            }
        } catch (_) { }
        const wrapper = getTabsContentContainer(tabsContainer);

        if (wrapper) {
            tabsContainer
                .querySelectorAll('.tab-item')
                .forEach((li) => li.classList.remove('active'));
            /** @type {HTMLElement} */ (headingLink.parentElement).classList.add('active');

            /** @type {NodeListOf<HTMLElement>} */ (wrapper.querySelectorAll(':scope > .tab-content')).forEach((tc) => {
                tc.classList.remove('active');
                tc.style.display = 'none';
            });
            contentEl.classList.add('active');
            contentEl.style.display = '';

            updateUnderline(tabsContainer);

            initializeNestedTabs(contentEl, new WeakSet());

            contentEl.classList.remove('lazy-content');
            // onTabActivated calls reinitializeComponents — no separate call needed.
            onTabActivated(contentEl);
        }
    } else {
        reinitializeComponents(swappedElement);
    }

    setTimeout(() => {
        processAllTabs();
        handleTabsFix();
        restoreRememberedTabs();
    }, 100);
});

