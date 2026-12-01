// @ts-check

/** @typedef {HTMLElement & { _popover?: HTMLElement|null, _popoverBound?: boolean }} AdminPopoverTrigger */

(function () {
    const showDelay = 150;
    const hideDelay = 150;
    /** @type {number|undefined} */
    let showTimeout;
    /** @type {number|undefined} */
    let hideTimeout;
    /** @type {AdminPopoverTrigger|null} */
    let currentPopoverTrigger = null;

    /** @param {Event} event */
    function onMouseEnter(event) {
        const trigger = event.currentTarget;
        clearTimeout(hideTimeout);
        showTimeout = setTimeout(() => {
            showPopover(trigger);
        }, showDelay);
    }

    /** @param {Event} event */
    function onMouseLeave(event) {
        const trigger = event.currentTarget;
        clearTimeout(showTimeout);
        hideTimeout = setTimeout(() => {
            hidePopover(trigger);
        }, hideDelay);
    }

    /** @param {Event} event */
    function onFocus(event) {
        const trigger = event.currentTarget;
        clearTimeout(hideTimeout);
        showTimeout = setTimeout(() => {
            showPopover(trigger);
        }, showDelay);
    }

    /** @param {Event} event */
    function onBlur(event) {
        const trigger = event.currentTarget;
        clearTimeout(showTimeout);
        hideTimeout = setTimeout(() => {
            hidePopover(trigger);
        }, hideDelay);
    }

    /** @param {KeyboardEvent} event */
    function onKeyDown(event) {
        const trigger = /** @type {AdminPopoverTrigger} */ (event.currentTarget);
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            if (trigger._popover) {
                hidePopover(trigger);
            } else {
                showPopover(trigger);
            }
        }
    }

    /** @param {EventTarget|null} trigger */
    function showPopover(trigger) {
        const FloatingUIDOM = window.FloatingUIDOM;
        if (!(trigger instanceof HTMLElement) || typeof FloatingUIDOM === 'undefined') return;
        /** @type {AdminPopoverTrigger} */
        const host = trigger;

        if (currentPopoverTrigger && currentPopoverTrigger !== trigger) {
            hidePopover(currentPopoverTrigger);
        }

        const content = trigger.getAttribute('data-popover-content');
        if (host._popover || !content) return;

        const popover = document.createElement('div');
        popover.classList.add('popover');
        popover.setAttribute('role', 'tooltip');
        const purify = window.DOMPurify;
        if (purify && purify.sanitize) {
            popover.innerHTML = purify.sanitize(content, { ADD_TAGS: ['use'] });
        } else {
            popover.textContent = new DOMParser().parseFromString(content, 'text/html').body.textContent;
        }

        const arrow = document.createElement('div');
        arrow.classList.add('popover-arrow');
        popover.appendChild(arrow);

        document.body.appendChild(popover);

        const {
            computePosition,
            offset,
            flip,
            shift,
            arrow: arrowMiddleware,
        } = FloatingUIDOM;

        (computePosition(trigger, popover, {
            placement: 'top',
            middleware: [
                offset(16),
                flip(),
                shift({ padding: 5 }),
                arrowMiddleware({ element: arrow }),
            ],
        })).then(({ x, y, placement, middlewareData }) => {
            Object.assign(popover.style, {
                left: `${x}px`,
                top: `${y}px`,
            });

            const { x: arrowX, y: arrowY } = middlewareData.arrow || {};
            const staticSide = /** @type {Record<string, string>} */ ({
                top: 'bottom',
                right: 'left',
                bottom: 'top',
                left: 'right',
            })[placement.split('-')[0]];

            /** @type {Record<string, string>} */
            const arrowStyles = {
                left: arrowX != null ? `${arrowX}px` : '',
                top: arrowY != null ? `${arrowY}px` : '',
            };
            if (staticSide) arrowStyles[staticSide] = '-4px';
            Object.assign(arrow.style, arrowStyles);

            requestAnimationFrame(() => {
                popover.classList.add('visible');
                trigger.setAttribute('aria-expanded', 'true');
            });

            host._popover = popover;
            currentPopoverTrigger = host;

            popover.addEventListener('mouseenter', () => {
                clearTimeout(hideTimeout);
            });

            popover.addEventListener('mouseleave', () => {
                hideTimeout = setTimeout(() => {
                    hidePopover(trigger);
                }, hideDelay);
            });
        });
    }

    /** @param {EventTarget|null} target */
    function hidePopover(target) {
        if (!(target instanceof HTMLElement)) return;
        /** @type {AdminPopoverTrigger} */
        const trigger = target;

        const popover = trigger._popover;
        if (popover) {
            popover.classList.remove('visible');
            const remove = () => popover.remove();
            popover.addEventListener('transitionend', remove, { once: true });
            // No transitionend fires under reduced motion (zero duration).
            setTimeout(remove, 400);
            trigger.setAttribute('aria-expanded', 'false');
            trigger._popover = null;
            currentPopoverTrigger = null;
        }
    }

    /** @param {ParentNode} [root] */
    function initializePopovers(root) {
        const scope = (root instanceof Element) ? root : document;
        const triggers = scope.querySelectorAll('[data-popover-trigger="true"]');

        triggers.forEach((el) => {
            const trigger = /** @type {AdminPopoverTrigger} */ (el);
            if (trigger._popoverBound) return;
            trigger._popoverBound = true;

            trigger.addEventListener('mouseenter', onMouseEnter);
            trigger.addEventListener('mouseleave', onMouseLeave);
            trigger.addEventListener('focus', onFocus);
            trigger.addEventListener('blur', onBlur);
            trigger.addEventListener('keydown', onKeyDown);
        });
    }

    window.initializePopovers = initializePopovers;

    document.addEventListener('DOMContentLoaded', () => {
        initializePopovers();
    });

})();
