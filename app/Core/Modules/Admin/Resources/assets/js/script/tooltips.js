// @ts-check
/** @type {HTMLElement | null | undefined} */
var tooltipEl;
/** @type {WeakMap<Element, () => void>} */
const tooltipCleanups = new WeakMap();
/** @type {Element | null} */
var activeTooltipElement = null;
/** @type {string | null} */
var activeTooltipPreviousDescribedBy = null;
/** @type {MutationObserver | null} */
var tooltipObserver = null;
var tooltipShowTimer = 0;
var tooltipHideTimer = 0;

function initTooltipObserver() {
    if (tooltipObserver) {
        tooltipObserver.disconnect();
    }
    
    tooltipObserver = new MutationObserver((mutations) => {
        if (!activeTooltipElement || !tooltipEl) return;
        
        for (const mutation of mutations) {
            if (mutation.type === 'childList') {
                const removed = Array.from(mutation.removedNodes);
                const elementRemoved = removed.some(node => {
                    if (node === activeTooltipElement) return true;
                    if (node.nodeType === 1 && node.contains(activeTooltipElement)) return true;
                    return false;
                });
                
                if (elementRemoved) {
                    hideAllTooltips();
                }
            }
            else if (mutation.type === 'attributes') {
                if (mutation.attributeName === 'data-tooltip') {
                    tooltipEl.textContent = activeTooltipElement.getAttribute('data-tooltip') || '';
                } else if (['style', 'class', 'hidden'].includes(/** @type {string} */ (mutation.attributeName))) {
                    const target = mutation.target;
                    if (activeTooltipElement === target || target.contains(activeTooltipElement)) {
                        const isVisible = isElementVisible(activeTooltipElement);
                        if (!isVisible) {
                            hideAllTooltips();
                        }
                    }
                }
            }
        }
    });
    
    tooltipObserver.observe(document.body, { 
        childList: true, 
        subtree: true,
        attributes: true,
        attributeFilter: ['style', 'class', 'hidden', 'data-tooltip']
    });
}

/** @param {Element | null} element */
function isElementVisible(element) {
    if (!element) return false;
    
    if (!document.body.contains(element)) return false;
    
    const style = window.getComputedStyle(element);
    if (style.display === 'none' || style.visibility === 'hidden') return false;
    
    const rect = element.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0) return false;
    
    return true;
}

/** @param {{ currentTarget: Element }} event */
function showTooltip({ currentTarget }) {
    const tooltipText = currentTarget.getAttribute('data-tooltip');
    const tooltipPlacement =
        currentTarget.getAttribute('data-tooltip-placement') ?? 'top';

    if (!tooltipText) return;

    if (!tooltipEl) {
        tooltipEl = document.createElement('div');
        tooltipEl.className = 'tooltip';
        tooltipEl.id = 'admin-tooltip';
        tooltipEl.setAttribute('role', 'tooltip');
        document.body.appendChild(tooltipEl);
    }

    if (activeTooltipElement && activeTooltipElement !== currentTarget) {
        hideTooltip({ currentTarget: activeTooltipElement });
    }

    tooltipEl.textContent = tooltipText;
    tooltipEl.classList.add('show');
    activeTooltipElement = currentTarget;
    activeTooltipPreviousDescribedBy = currentTarget.getAttribute('aria-describedby');
    currentTarget.setAttribute('aria-describedby', tooltipEl.id);

    const updatePosition = () => {
        if (
            !currentTarget ||
            !document.body.contains(currentTarget) ||
            !tooltipEl
        ) {
            hideAllTooltips();
            return;
        }
        
        if (!isElementVisible(currentTarget)) {
            hideAllTooltips();
            return;
        }

        if (!window.FloatingUIDOM || typeof window.FloatingUIDOM.computePosition !== 'function') {
            const rect = currentTarget.getBoundingClientRect();
            Object.assign(tooltipEl.style, {
                left: `${rect.left + rect.width / 2}px`,
                top: `${rect.top - 8}px`,
                position: 'fixed',
            });
            return;
        }

        window.FloatingUIDOM.computePosition(currentTarget, tooltipEl, {
            placement: tooltipPlacement,
            strategy: 'fixed',
            middleware: [
                window.FloatingUIDOM.offset(8),
                window.FloatingUIDOM.flip(),
                window.FloatingUIDOM.shift({ padding: 8 }),
            ],
        }).then(({ x, y, placement }) => {
            if (!tooltipEl) return;
            tooltipEl.setAttribute('data-placement', placement);
            Object.assign(tooltipEl.style, { left: `${x}px`, top: `${y}px`, position: 'fixed' });
        });
    };

    updatePosition();

    if (tooltipCleanups.has(currentTarget)) {
        const oldCleanup = tooltipCleanups.get(currentTarget);
        if (typeof oldCleanup === 'function') {
            oldCleanup();
        }
    }

    const cleanup = window.FloatingUIDOM && typeof window.FloatingUIDOM.autoUpdate === 'function'
        ? window.FloatingUIDOM.autoUpdate(currentTarget, tooltipEl, updatePosition)
        : () => {};

    tooltipCleanups.set(currentTarget, cleanup);
}

/** @param {{ currentTarget: Element }} event */
function hideTooltip({ currentTarget }) {
    clearTimeout(tooltipShowTimer);
    clearTimeout(tooltipHideTimer);

    if (tooltipEl?.classList.contains('show')) {
        tooltipEl.classList.remove('show');
        tooltipHiddenAt = Date.now();
    }
    
    if (activeTooltipElement === currentTarget) {
        if (activeTooltipPreviousDescribedBy) {
            currentTarget.setAttribute('aria-describedby', activeTooltipPreviousDescribedBy);
        } else {
            currentTarget.removeAttribute('aria-describedby');
        }
        activeTooltipPreviousDescribedBy = null;
        activeTooltipElement = null;
    }

    if (tooltipCleanups.has(currentTarget)) {
        const cleanup = tooltipCleanups.get(currentTarget);
        if (typeof cleanup === 'function') {
            cleanup();
        }
        tooltipCleanups.delete(currentTarget);
    }
}

function hideAllTooltips() {
    clearTimeout(tooltipShowTimer);
    clearTimeout(tooltipHideTimer);

    if (tooltipEl?.classList.contains('show')) {
        tooltipEl.classList.remove('show');
        tooltipHiddenAt = Date.now();
    }
    
    if (activeTooltipElement && tooltipCleanups.has(activeTooltipElement)) {
        const cleanup = tooltipCleanups.get(activeTooltipElement);
        if (typeof cleanup === 'function') {
            cleanup();
        }
        tooltipCleanups.delete(activeTooltipElement);
    }

    if (activeTooltipElement) {
        if (activeTooltipPreviousDescribedBy) {
            activeTooltipElement.setAttribute('aria-describedby', activeTooltipPreviousDescribedBy);
        } else {
            activeTooltipElement.removeAttribute('aria-describedby');
        }
    }
    
    activeTooltipElement = null;
    activeTooltipPreviousDescribedBy = null;
}

function cleanupTooltips() {
    if (tooltipEl) {
        tooltipEl.remove();
        tooltipEl = null;
    }
    
    if (tooltipObserver) {
        tooltipObserver.disconnect();
        tooltipObserver = null;
    }
    
    activeTooltipElement = null;
}

// A cold hover waits; a warm move swaps instantly; a press or scroll drops the tooltip.
const TOOLTIP_DELAY_MS = 400;
const TOOLTIP_WARM_MS = 400;
let tooltipHiddenAt = 0;
/** @type {Element | null} */
let tooltipPressed = null;

document.body.addEventListener('mouseover', (event) => {
    const target = /** @type {Element} */ (event.target).closest('[data-tooltip]');
    if (target && event.relatedTarget && target.contains(/** @type {Node} */ (event.relatedTarget))) return;
    if (target && target !== tooltipPressed) {
        clearTimeout(tooltipHideTimer);
        clearTimeout(tooltipShowTimer);
        const warm = !!activeTooltipElement || Date.now() - tooltipHiddenAt < TOOLTIP_WARM_MS;
        if (warm) {
            tooltipEl?.classList.add('instant');
            showTooltip({ currentTarget: target });
            return;
        }
        tooltipShowTimer = window.setTimeout(() => {
            tooltipEl?.classList.remove('instant');
            showTooltip({ currentTarget: target });
        }, TOOLTIP_DELAY_MS);
    }
});

document.addEventListener('pointerdown', (event) => {
    tooltipPressed = /** @type {Element} */ (event.target).closest?.('[data-tooltip]') || null;
    hideAllTooltips();
}, true);

window.addEventListener('scroll', () => {
    if (activeTooltipElement) hideAllTooltips();
}, { capture: true, passive: true });

document.body.addEventListener('mouseout', (event) => {
    const target = /** @type {Element} */ (event.target).closest('[data-tooltip]');
    if (target && event.relatedTarget && target.contains(/** @type {Node} */ (event.relatedTarget))) return;
    if (target) {
        if (target === tooltipPressed) tooltipPressed = null;
        clearTimeout(tooltipShowTimer);
        clearTimeout(tooltipHideTimer);
        if (activeTooltipElement !== target) return;
        hideTooltip({ currentTarget: target });
    }
});

document.body.addEventListener('focusin', (event) => {
    const target = /** @type {Element} */ (event.target).closest('[data-tooltip]');
    // Keyboard focus only: a click that focuses a button is not a request.
    if (target && target !== tooltipPressed && /** @type {Element} */ (event.target).matches(':focus-visible')) {
        showTooltip({ currentTarget: target });
    }
});

document.body.addEventListener('focusout', (event) => {
    const target = /** @type {Element} */ (event.target).closest('[data-tooltip]');
    if (target && event.relatedTarget && target.contains(/** @type {Node} */ (event.relatedTarget))) return;
    if (target) hideTooltip({ currentTarget: target });
});

window.addEventListener('beforeunload', () => {
    cleanupTooltips();
    closeAllDropdowns();
});

/** @type {NonNullable<typeof htmx>} */ (htmx).on('htmx:beforeSwap', (e) => {
    const evt = /** @type {FluteAdminHtmxEvent} */ (e);
    hideAllTooltips();
    closeAllDropdowns();

    var swapTarget = evt.detail && evt.detail.target;
    /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-dropdown][data-portal="1"]')).forEach(function (menu) {
        var state = getDropdownState(menu);
        var origParent = state.originalParent;
        var inTarget = swapTarget && origParent && swapTarget.contains(origParent);
        var inDoc = origParent && document.body.contains(origParent);

        if (!inTarget && inDoc) return;

        closeDropdownMenu(menu, true);

        if (inTarget && origParent) {
            restoreDropdownMenu(menu);
        } else {
            menu.remove();
        }
    });
});

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
        hideAllTooltips();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    initTooltipObserver();
});

