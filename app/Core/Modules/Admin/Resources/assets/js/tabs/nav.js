// @ts-check
function isMobile() {
    return window.innerWidth < 768;
}

function generateTabSkeleton() {
    return `
        <div class="row gx-3 gy-3 tab-skeleton-content">
            <div class="col-md-8">
                <div class="tabs-skeleton-card">
                    <div class="tabs-skeleton-card__header">
                        <div class="skeleton tabs-skeleton-card__icon"></div>
                        <div class="tabs-skeleton-card__title-group">
                            <div class="skeleton tabs-skeleton-card__title"></div>
                            <div class="skeleton tabs-skeleton-card__subtitle"></div>
                        </div>
                    </div>
                    <div class="tabs-skeleton-card__content">
                        <div class="tabs-skeleton-card__row tabs-skeleton-card__row--split">
                            <div class="tabs-skeleton-card__field">
                                <div class="skeleton tabs-skeleton-card__label"></div>
                                <div class="skeleton tabs-skeleton-card__input"></div>
                            </div>
                            <div class="tabs-skeleton-card__field">
                                <div class="skeleton tabs-skeleton-card__label"></div>
                                <div class="skeleton tabs-skeleton-card__input"></div>
                            </div>
                        </div>
                        <div class="tabs-skeleton-card__row">
                            <div class="tabs-skeleton-card__field">
                                <div class="skeleton tabs-skeleton-card__label"></div>
                                <div class="skeleton tabs-skeleton-card__textarea"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="tabs-skeleton-card">
                    <div class="tabs-skeleton-card__header">
                        <div class="skeleton tabs-skeleton-card__icon"></div>
                        <div class="tabs-skeleton-card__title-group">
                            <div class="skeleton tabs-skeleton-card__title"></div>
                        </div>
                    </div>
                    <div class="tabs-skeleton-card__content">
                        <div class="tabs-skeleton-card__toggle">
                            <div class="skeleton tabs-skeleton-card__toggle-switch"></div>
                            <div class="skeleton tabs-skeleton-card__toggle-label"></div>
                        </div>
                        <div class="tabs-skeleton-card__toggle">
                            <div class="skeleton tabs-skeleton-card__toggle-switch"></div>
                            <div class="skeleton tabs-skeleton-card__toggle-label"></div>
                        </div>
                        <div class="tabs-skeleton-card__toggle">
                            <div class="skeleton tabs-skeleton-card__toggle-switch"></div>
                            <div class="skeleton tabs-skeleton-card__toggle-label"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-12">
                <div class="tabs-skeleton-card">
                    <div class="tabs-skeleton-card__header">
                        <div class="skeleton tabs-skeleton-card__icon"></div>
                        <div class="tabs-skeleton-card__title-group">
                            <div class="skeleton tabs-skeleton-card__title" style="width: 35%"></div>
                            <div class="skeleton tabs-skeleton-card__subtitle" style="width: 20%"></div>
                        </div>
                    </div>
                    <div class="tabs-skeleton-card__content">
                        <div class="tabs-skeleton-card__row tabs-skeleton-card__row--split">
                            <div class="tabs-skeleton-card__field">
                                <div class="skeleton tabs-skeleton-card__label"></div>
                                <div class="skeleton tabs-skeleton-card__input"></div>
                            </div>
                            <div class="tabs-skeleton-card__field">
                                <div class="skeleton tabs-skeleton-card__label"></div>
                                <div class="skeleton tabs-skeleton-card__input"></div>
                            </div>
                            <div class="tabs-skeleton-card__field">
                                <div class="skeleton tabs-skeleton-card__label"></div>
                                <div class="skeleton tabs-skeleton-card__input"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
}

function handleTabsFix() {
    const stickyThreshold = 0;
    const stickyThresholdPills = 10;

    if (isMobile()) return;

    /** @type {NodeListOf<FluteAdminTabsContainer>} */ (document.querySelectorAll('.tabs-container')).forEach(function (container) {
        const nav = container.querySelector('.tabs-nav');
        if (!nav) return;
        const scroller = /** @type {HTMLElement} */ (container.querySelector('.tabs-nav-scroll') || nav);

        if (container.dataset.sticky === 'false') {
            const existingPlaceholder = container.querySelector('.tabs-placeholder');
            if (existingPlaceholder) {
                scroller.classList.remove('tabs-nav--sticky');
                scroller.style.position = '';
                scroller.style.top = '';
                scroller.style.left = '';
                scroller.style.width = '';
                scroller.style.zIndex = '';
                existingPlaceholder.remove();
                container._stickyActive = false;
            }
            return;
        }

        const containerRect = container.getBoundingClientRect();
        const placeholder = container.querySelector('.tabs-placeholder');
        const isCurrentlySticky = !!placeholder;
        const isPills = container.classList.contains('pills');

        const shouldBeSticky = containerRect.top <= (isPills ? stickyThresholdPills : stickyThreshold);

        if (shouldBeSticky && !isCurrentlySticky) {
            const scrollerRect = scroller.getBoundingClientRect();
            const newPlaceholder = document.createElement('div');
            newPlaceholder.className = 'tabs-placeholder';
            newPlaceholder.style.height = scroller.offsetHeight + 'px';
            container.insertBefore(newPlaceholder, scroller);

            scroller.classList.add('tabs-nav--sticky');
            scroller.style.position = 'fixed';
            scroller.style.top = (isPills ? stickyThresholdPills : stickyThreshold) + 'px';
            scroller.style.left = scrollerRect.left + 'px';
            scroller.style.width = scrollerRect.width + 'px';
            scroller.style.zIndex = '10';
            container._stickyActive = true;

        } else if (!shouldBeSticky && isCurrentlySticky) {
            scroller.classList.remove('tabs-nav--sticky');
            scroller.style.position = '';
            scroller.style.top = '';
            scroller.style.left = '';
            scroller.style.width = '';
            scroller.style.zIndex = '';
            placeholder.remove();
            container._stickyActive = false;
        } else if (isCurrentlySticky) {
            const placeholderRect = placeholder.getBoundingClientRect();
            const scrollerRect = scroller.getBoundingClientRect();
            if (Math.abs(scrollerRect.left - placeholderRect.left) > 1 || Math.abs(scrollerRect.width - placeholderRect.width) > 1) {
                scroller.style.left = placeholderRect.left + 'px';
                scroller.style.width = placeholderRect.width + 'px';
            }
        }
    });
}

const TAB_INK_EASE = 'cubic-bezier(.32, .72, 0, 1)';

function prefersReducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
}

// Segmented-control motion: the thumb is parked on the target box, then played
// back from where it stood. Transform only, so the travel stays on the
// compositor, and it stretches a little along the direction of travel.
/**
 * @param {FluteAdminTabInk} ink
 * @param {FluteAdminTabBox} box
 * @param {boolean} vertical
 */
function moveTabInk(ink, box, vertical) {
    const prev = ink._inkBox;
    ink._inkBox = box;

    ink.style.opacity = '1';
    ink.style.width = box.w + 'px';
    ink.style.height = box.h + 'px';
    ink.style.transform = 'translate(' + box.x + 'px, ' + box.y + 'px)';

    if (!prev || typeof ink.animate !== 'function' || prefersReducedMotion()) return;
    if (prev.x === box.x && prev.y === box.y && prev.w === box.w && prev.h === box.h) return;

    const sx = prev.w / box.w;
    const sy = prev.h / box.h;
    const travel = vertical
        ? Math.abs(box.y - prev.y) / Math.max(box.h, 1)
        : Math.abs(box.x - prev.x) / Math.max(box.w, 1);
    const stretch = 1 + Math.min(0.14, travel * 0.07);
    const midX = (prev.x + box.x) / 2;
    const midY = (prev.y + box.y) / 2;
    const midSx = ((sx + 1) / 2) * (vertical ? 1 : stretch);
    const midSy = ((sy + 1) / 2) * (vertical ? stretch : 1);

    ink.animate(
        [
            { transform: 'translate(' + prev.x + 'px, ' + prev.y + 'px) scale(' + sx + ', ' + sy + ')' },
            {
                offset: 0.5,
                transform: 'translate(' + midX + 'px, ' + midY + 'px) scale(' + midSx + ', ' + midSy + ')',
            },
            { transform: 'translate(' + box.x + 'px, ' + box.y + 'px) scale(1, 1)' },
        ],
        { duration: 380, easing: TAB_INK_EASE },
    );
}

// Geometry is read in a frame, so swaps and font loads do not need a timer guess.
/** @param {Element} container */
function updateUnderline(container) {
    const nav = container.querySelector('.tabs-nav');
    const underline = /** @type {FluteAdminTabInk | null} */ (container.querySelector('.underline'));
    if (!nav || !underline) return;

    syncTabAria(nav);

    requestAnimationFrame(() => {
        if (!document.body.contains(nav)) return;

        const activeTab = /** @type {HTMLElement | null} */ (nav.querySelector(':scope > .tab-item.active'));

        if (!activeTab) {
            underline.style.opacity = '0';
            underline._inkBox = null;
            return;
        }

        moveTabInk(
            underline,
            {
                x: activeTab.offsetLeft,
                y: activeTab.offsetTop,
                w: activeTab.offsetWidth,
                h: activeTab.offsetHeight,
            },
            container.classList.contains('vertical'),
        );

        updateScrollAffordance(container);
        keepActiveTabVisible(container, activeTab);
    });
}

/**
 * @param {HTMLElement} item
 * @returns {FluteAdminTabBox}
 */
function tabBox(item) {
    return { x: item.offsetLeft, y: item.offsetTop, w: item.offsetWidth, h: item.offsetHeight };
}

// One shared hover highlight travels between items instead of blinking per item.
/** @param {Element} nav */
function ensureHoverInk(nav) {
    let ghost = /** @type {FluteAdminTabInk | null} */ (nav.querySelector(':scope > .hover-ink'));
    if (!ghost) {
        ghost = document.createElement('div');
        ghost.className = 'hover-ink';
        ghost.setAttribute('aria-hidden', 'true');
        nav.appendChild(ghost);
        nav.setAttribute('data-hover-ink', '1');
    }

    return ghost;
}

/** @param {Element} nav */
function hideHoverInk(nav) {
    const ghost = /** @type {FluteAdminTabInk | null} */ (nav.querySelector(':scope > .hover-ink'));
    if (!ghost) return;
    ghost.style.opacity = '0';
    ghost._inkBox = null;
}

document.addEventListener('mouseover', function (e) {
    const target = /** @type {Element} */ (e.target);
    const item = /** @type {HTMLElement | null} */ (target.closest ? target.closest('.tabs-nav > .tab-item') : null);
    if (!item) return;

    const nav = /** @type {HTMLElement} */ (item.parentElement);
    const container = nav.closest('.tabs-container');
    if (!container) return;

    if (item.classList.contains('active') || item.classList.contains('is-disabled')) {
        hideHoverInk(nav);
        return;
    }

    moveTabInk(ensureHoverInk(nav), tabBox(item), container.classList.contains('vertical'));
});

document.addEventListener('mouseout', function (e) {
    const target = /** @type {Element} */ (e.target);
    const nav = target.closest ? target.closest('.tabs-nav') : null;
    if (!nav) return;
    if (e.relatedTarget && nav.contains(/** @type {Node} */ (e.relatedTarget))) return;
    hideHoverInk(nav);
});

/** @param {Element} nav */
function syncTabAria(nav) {
    nav.querySelectorAll(':scope > .tab-item > a[role="tab"]').forEach((a) => {
        const active = /** @type {HTMLElement} */ (a.parentElement).classList.contains('active');
        a.setAttribute('aria-selected', active ? 'true' : 'false');
        a.setAttribute('tabindex', active ? '0' : '-1');
    });
}

/** @param {Element} container */
function updateScrollAffordance(container) {
    const scroller = container.querySelector('.tabs-nav-scroll');
    if (!scroller) return;
    scroller.classList.toggle('is-scrollable', scroller.scrollWidth - scroller.clientWidth > 2);
}

/**
 * @param {Element} container
 * @param {HTMLElement} activeTab
 */
function keepActiveTabVisible(container, activeTab) {
    const scroller = container.querySelector('.tabs-nav-scroll');
    if (!scroller || scroller.scrollWidth <= scroller.clientWidth) return;

    const left = activeTab.offsetLeft;
    const right = left + activeTab.offsetWidth;
    const viewLeft = scroller.scrollLeft;
    const viewRight = viewLeft + scroller.clientWidth;

    if (left < viewLeft + 24) {
        scroller.scrollLeft = Math.max(0, left - 24);
    } else if (right > viewRight - 24) {
        scroller.scrollLeft = right - scroller.clientWidth + 24;
    }
}

