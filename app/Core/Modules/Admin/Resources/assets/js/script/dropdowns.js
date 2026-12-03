// @ts-check
/** @type {WeakMap<Element, () => void>} */
const cleanupMap = new WeakMap();
/** @type {WeakMap<Element, FluteAdminDropdownState>} */
const dropdownStateMap = new WeakMap();

/**
 * @param {Element} menu
 * @returns {FluteAdminDropdownState}
 */
function getDropdownState(menu) {
    if (!dropdownStateMap.has(menu)) {
        dropdownStateMap.set(menu, {
            originalParent: null,
            nextSibling: null,
            ownerZIndexEl: null,
            prevOwnerZIndex: null,
        });
    }

    return /** @type {FluteAdminDropdownState} */ (dropdownStateMap.get(menu));
}

/** @param {string | null} name */
function getDropdownToggles(name) {
    return Array.from(/** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-dropdown-open]')))
        .filter((toggle) => toggle.getAttribute('data-dropdown-open') === name);
}

/** @param {string | null} name */
function getDropdownMenuByName(name) {
    return Array.from(/** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-dropdown]')))
        .find((menu) => menu.getAttribute('data-dropdown') === name) || null;
}

/**
 * @param {HTMLElement} menu
 * @param {boolean} expanded
 */
function setDropdownExpanded(menu, expanded) {
    const name = menu.getAttribute('data-dropdown');
    if (!name) return;

    getDropdownToggles(name).forEach((toggle) => {
        toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        if (menu.id) {
            toggle.setAttribute('aria-controls', menu.id);
        }
    });
}

/** @param {HTMLElement} menu */
function cleanupDropdownPosition(menu) {
    const cleanup = cleanupMap.get(menu);
    if (cleanup && typeof cleanup === 'function') {
        cleanup();
    }
    cleanupMap.delete(menu);

    const state = getDropdownState(menu);
    if (state.ownerZIndexEl) {
        state.ownerZIndexEl.style.zIndex = state.prevOwnerZIndex || '';
        state.ownerZIndexEl = null;
        state.prevOwnerZIndex = null;
    }
}

/** @param {HTMLElement} menu */
function restoreDropdownMenu(menu) {
    const state = getDropdownState(menu);
    if (!state.originalParent || !document.body.contains(state.originalParent)) return;

    try {
        if (state.nextSibling && state.nextSibling.parentNode === state.originalParent) {
            state.originalParent.insertBefore(menu, state.nextSibling);
        } else {
            state.originalParent.appendChild(menu);
        }
    } catch (_) {
    }

    delete menu.dataset.portal;
    state.originalParent = null;
    state.nextSibling = null;
}

/**
 * @param {HTMLElement | null} menu
 * @param {boolean} [immediate]
 */
function closeDropdownMenu(menu, immediate = false) {
    if (!menu) return;

    // Hiding the focused menu would drop focus to <body>: hand it back to its toggle.
    if (menu.contains(document.activeElement)) {
        const toggle = getDropdownToggles(menu.getAttribute('data-dropdown'))[0];
        if (toggle) toggle.focus();
    }
    menu.classList.remove('active');
    setDropdownExpanded(menu, false);
    cleanupDropdownPosition(menu);

    window.setTimeout(() => {
        if (menu.classList.contains('active')) return;
        menu.style.display = 'none';
        restoreDropdownMenu(menu);
    }, immediate ? 0 : 180);
}

/**
 * @param {HTMLElement} toggle
 * @param {HTMLElement} menu
 */
function openDropdownMenu(toggle, menu) {
    const isAdminDropdown = menu.classList?.contains('admin-dropdown');
    const state = getDropdownState(menu);

    if (!isAdminDropdown && menu.parentNode !== document.body) {
        state.originalParent = menu.parentNode;
        state.nextSibling = menu.nextSibling;
        document.body.appendChild(menu);
        menu.dataset.portal = '1';
    }

    if (!menu.id) {
        const name = menu.getAttribute('data-dropdown') || 'menu';
        menu.id = 'admin-dropdown-' + name.replace(/[^a-zA-Z0-9_-]/g, '-');
    }

    menu.style.display = 'block';
    menu.classList.add('active');
    menu.setAttribute('role', menu.getAttribute('role') || 'menu');
    setDropdownExpanded(menu, true);

    state.ownerZIndexEl = toggle.closest('.sortable-list-item') || toggle.closest('.sortable-container') || null;
    state.prevOwnerZIndex = state.ownerZIndexEl ? state.ownerZIndexEl.style.zIndex : null;
    if (state.ownerZIndexEl) {
        state.ownerZIndexEl.style.zIndex = '1000001';
    }

    const updatePos = updatePosition(toggle, menu);
    updatePos();

    if (window.FloatingUIDOM && typeof window.FloatingUIDOM.autoUpdate === 'function') {
        cleanupMap.set(menu, window.FloatingUIDOM.autoUpdate(toggle, menu, updatePos));
    }
}

function closeAllDropdowns() {
    const activeMenus = /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-dropdown].active'));
    activeMenus.forEach((menu) => {
        closeDropdownMenu(menu);
    });
}

window.closeAllDropdowns = closeAllDropdowns;

/**
 * @param {HTMLElement} toggle
 * @param {HTMLElement} menu
 */
function updatePosition(toggle, menu) {
    return () => {
        if (
            !toggle ||
            !menu ||
            !document.body.contains(toggle) ||
            !document.body.contains(menu)
        ) {
            return;
        }

        if (!window.FloatingUIDOM || typeof window.FloatingUIDOM.computePosition !== 'function') {
            const rect = toggle.getBoundingClientRect();
            menu.style.left = `${rect.left}px`;
            menu.style.top = `${rect.bottom + 8}px`;
            menu.style.position = 'fixed';
            return;
        }

        const middleware = [
            window.FloatingUIDOM.offset(8),
            window.FloatingUIDOM.flip({
                fallbackPlacements: ['top-start', 'bottom-start'],
            }),
            window.FloatingUIDOM.shift({ padding: 8 }),
        ];

        if (typeof window.FloatingUIDOM.size === 'function') {
            middleware.push(window.FloatingUIDOM.size({
                padding: 8,
                apply({ availableHeight }) {
                    menu.style.maxHeight = Math.max(120, Math.min(availableHeight, 480)) + 'px';
                },
            }));
        }

        window.FloatingUIDOM.computePosition(toggle, menu, {
            placement: toggle.getAttribute('data-dropdown-placement') || menu.getAttribute('data-dropdown-placement') || 'bottom-start',
            strategy: 'fixed',
            middleware,
        }).then(({ x, y, placement }) => {
            if (!menu || !document.body.contains(menu)) return;

            menu.style.left = `${x}px`;
            menu.style.top = `${y}px`;
            menu.style.position = 'fixed';
            menu.setAttribute('data-placement', placement);
        });
    };
}

/** @param {MouseEvent} event */
function handleDropdownToggle(event) {
    const toggle = /** @type {HTMLElement | null} */ (/** @type {Element} */ (event.target).closest('[data-dropdown-open]'));
    if (!toggle) return;

    event.preventDefault();
    event.stopPropagation();

    const dropdownName = toggle.getAttribute('data-dropdown-open');
    const menu = getDropdownMenuByName(dropdownName);

    if (!menu) {
        console.error(
            `Dropdown menu с data-dropdown="${dropdownName}" не найден.`,
        );
        return;
    }

    const allMenus = /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-dropdown]'));
    allMenus.forEach((otherMenu) => {
        if (otherMenu !== menu && otherMenu.classList.contains('active')) {
            closeDropdownMenu(otherMenu, true);
        }
    });

    if (menu.classList.contains('active')) {
        closeDropdownMenu(menu);
    } else {
        hideAllTooltips();
        openDropdownMenu(toggle, menu);
    }
}

let dropdownDelegationInitialized = false;

function initializeDropdowns() {
    // Use event delegation - attach single listener to document only once
    if (dropdownDelegationInitialized) return;
    dropdownDelegationInitialized = true;

    document.addEventListener('click', function(event) {
        const target = /** @type {Element} */ (event.target);
        
        const toggle = target.closest('[data-dropdown-open]');
        if (toggle) {
            handleDropdownToggle(event);
            return;
        }
        
        const command = target.closest('[data-dropdown] a, [data-dropdown] button, [data-dropdown] [data-handler], [data-dropdown-close]');
        if (command && !command.closest('[data-dropdown-keep-open]')) {
            const menu = /** @type {HTMLElement | null} */ (command.closest('[data-dropdown]'));
            closeDropdownMenu(menu);
            return;
        }
        
        if (!target.closest('[data-dropdown]')) {
            closeAllDropdowns();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeAllDropdowns();
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initializeDropdowns();
});

document.body.addEventListener('htmx:afterSettle', (event) => {
    // history-restore/OOB swaps fire with no detail.target
    const detail = /** @type {FluteAdminHtmxEvent} */ (event).detail;
    const t = detail && detail.target;
    if (t && t.id && t.id.toLowerCase() === 'main') {
        window.scrollTo({
            top: 0,
            behavior: 'smooth',
        });
    }
});

