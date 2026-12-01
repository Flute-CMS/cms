// @ts-check

(function () {
    'use strict';

    const root = document.documentElement;
    const MOBILE = '(max-width: 768px)';
    const OPEN_DELAY = 60;
    const CLOSE_DELAY = 220;
    // Moving diagonally from a trigger into its open flyout crosses the triggers below;
    // while the pointer heads right, give it this long to reach the flyout before switching.
    const SWITCH_DELAY = 280;

    const isMobile = () => window.matchMedia(MOBILE).matches;
    const isCollapsed = () => root.getAttribute('data-sidebar-collapsed') === 'true';
    // Keep in sync with $sidebar-auto-rail in sidebar-nav/_collapsed.scss.
    const AUTO_RAIL = '(min-width: 769px) and (max-width: 1180px)';
    const isRail = () => root.getAttribute('data-nav-style') === 'sidebar' && !isMobile()
        && (isCollapsed() || window.matchMedia(AUTO_RAIL).matches);

    class SidebarNav {
        /** @param {HTMLElement} sidebar */
        constructor(sidebar) {
            this.sidebar = sidebar;
            this.overlay = document.getElementById('sidebar-overlay');
            this.toggleBtn = document.getElementById('sidebar-toggle');
            this.mobileToggle = document.getElementById('mobile-sidebar-toggle');
            this.mobileClose = document.getElementById('sidebar-mobile-close');
            /** @type {HTMLElement|null} */
            this.flyout = null;
            this.timer = 0;
            this.mobileOpen = false;
            this.abort = new AbortController();

            this.bind();
            this.syncActive();
            this.syncCollapsed();
        }

        bind() {
            const opts = { signal: this.abort.signal };
            this.toggleBtn?.addEventListener('click', () => this.setCollapsed(!isCollapsed()), opts);
            this.mobileToggle?.addEventListener('click', () => this.setMobile(!this.mobileOpen), opts);
            this.mobileClose?.addEventListener('click', () => this.setMobile(false), opts);
            this.overlay?.addEventListener('click', () => this.setMobile(false), opts);

            this.sidebar.addEventListener('click', (e) => {
                const target = /** @type {HTMLElement} */ (e.target);
                const trigger = /** @type {HTMLElement|null} */ (target.closest('[data-sidebar-group-trigger]'));
                if (trigger) {
                    this.onTrigger(trigger);
                    return;
                }
                if (target.closest('a[href]')) {
                    this.closeFlyout();
                    if (this.mobileOpen) this.setMobile(false);
                }
            }, opts);

            let lastX = 0;
            let headingRight = false;
            this.sidebar.addEventListener('mousemove', (e) => {
                headingRight = e.clientX > lastX;
                lastX = e.clientX;
            }, { ...opts, passive: true });
            this.sidebar.addEventListener('mouseover', (e) => {
                if (!isRail()) return;
                const group = /** @type {HTMLElement|null} */ (/** @type {HTMLElement} */ (e.target).closest('[data-sidebar-group]'));
                if (!group) {
                    if (this.flyout) this.schedule(() => this.closeFlyout(), CLOSE_DELAY);
                    return;
                }
                const current = this.flyout?.closest('[data-sidebar-group]');
                if (group === current) {
                    clearTimeout(this.timer);
                    return;
                }
                const delay = !this.flyout ? OPEN_DELAY : headingRight ? SWITCH_DELAY : 0;
                this.schedule(() => this.openFlyout(group), delay);
            }, opts);
            this.sidebar.addEventListener('mouseleave', () => {
                if (this.flyout) this.schedule(() => this.closeFlyout(), CLOSE_DELAY);
            }, opts);

            this.sidebar.addEventListener('transitionend', (e) => {
                if (e.target === this.sidebar && e.propertyName === 'width') this.syncCollapsed();
            }, opts);
            document.addEventListener('keydown', (e) => this.onKey(e), opts);
            document.addEventListener('pointerdown', (e) => {
                if (this.flyout && !this.sidebar.contains(/** @type {Node} */ (e.target))) this.closeFlyout();
            }, opts);
            this.sidebar.querySelector('[data-sidebar-scroll], .sidebar-nav__nav')?.addEventListener('scroll', () => this.closeFlyout(), { ...opts, passive: true });
            window.matchMedia(MOBILE).addEventListener('change', () => {
                this.closeFlyout();
                this.setMobile(false);
                this.syncCollapsed();
            }, opts);
            window.matchMedia(AUTO_RAIL).addEventListener('change', () => {
                this.closeFlyout();
                this.syncCollapsed();
            }, opts);
            document.body.addEventListener('htmx:afterSettle', () => this.syncActive(), opts);
            window.addEventListener('popstate', () => setTimeout(() => this.syncActive(), 50), opts);
        }

        /** @param {() => void} fn @param {number} ms */
        schedule(fn, ms) {
            clearTimeout(this.timer);
            this.timer = window.setTimeout(fn, ms);
        }

        /** @param {HTMLElement} trigger */
        onTrigger(trigger) {
            const group = /** @type {HTMLElement} */ (trigger.closest('[data-sidebar-group]'));
            if (isRail()) {
                // Hover may have opened it a moment ago; a click must not close it again.
                this.openFlyout(group);
                return;
            }
            const open = !group.classList.contains('is-open');
            group.classList.toggle('is-open', open);
            trigger.setAttribute('aria-expanded', String(open));
        }

        /** @param {HTMLElement} group */
        openFlyout(group) {
            clearTimeout(this.timer);
            const panel = /** @type {HTMLElement|null} */ (group.querySelector('[data-sidebar-submenu]'));
            if (!panel || panel === this.flyout) return;
            this.closeFlyout();
            const trigger = group.querySelector('[data-sidebar-group-trigger]');
            const rect = /** @type {HTMLElement} */ (trigger).getBoundingClientRect();
            panel.style.setProperty('--flyout-top', `${Math.max(8, rect.top - 6)}px`);
            panel.classList.add('is-flyout');
            const overflow = rect.top - 6 + panel.scrollHeight + 12 - window.innerHeight;
            if (overflow > 0) panel.style.setProperty('--flyout-top', `${Math.max(8, rect.top - 6 - overflow)}px`);
            trigger?.setAttribute('aria-expanded', 'true');
            this.flyout = panel;
        }

        closeFlyout() {
            clearTimeout(this.timer);
            const panel = this.flyout;
            if (!panel) return;
            this.flyout = null;
            panel.classList.remove('is-flyout');
            const group = panel.closest('[data-sidebar-group]');
            group?.querySelector('[data-sidebar-group-trigger]')
                ?.setAttribute('aria-expanded', String(!!group?.classList.contains('is-open') && !isRail()));
        }

        /** @param {KeyboardEvent} e */
        onKey(e) {
            if (e.key === 'Escape') {
                if (this.flyout) {
                    const trigger = /** @type {HTMLElement|null} */ (this.flyout.closest('[data-sidebar-group]')?.querySelector('[data-sidebar-group-trigger]') ?? null);
                    this.closeFlyout();
                    trigger?.focus();
                } else if (this.mobileOpen) {
                    this.setMobile(false);
                }
                return;
            }
            if (e.key === 'ArrowDown' && this.flyout && document.activeElement?.hasAttribute('data-sidebar-group-trigger')) {
                e.preventDefault();
                /** @type {HTMLElement|null} */ (this.flyout.querySelector('a[href]'))?.focus();
                return;
            }
            if (e.key === 'Tab' && this.mobileOpen) this.trapFocus(e);
        }

        /** @param {KeyboardEvent} e */
        trapFocus(e) {
            const nodes = /** @type {HTMLElement[]} */ ([...this.sidebar.querySelectorAll('a[href], button:not([disabled])')])
                .filter((el) => el.offsetParent !== null);
            if (!nodes.length) return;
            const first = nodes[0];
            const last = nodes[nodes.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && (document.activeElement === last || !this.sidebar.contains(document.activeElement))) {
                e.preventDefault();
                first.focus();
            }
        }

        /** @param {boolean} collapsed */
        setCollapsed(collapsed) {
            this.closeFlyout();
            root.setAttribute('data-sidebar-collapsed', String(collapsed));
            document.cookie = `sidebar_collapsed=${collapsed};max-age=31536000;path=/;SameSite=Lax`;
            this.syncCollapsed();
        }

        syncCollapsed() {
            const rail = isRail();
            const btn = this.toggleBtn;
            if (btn) {
                const label = btn.getAttribute(rail ? 'data-label-expand' : 'data-label-collapse') || '';
                btn.setAttribute('aria-label', label);
                btn.setAttribute('aria-expanded', String(!rail));
                btn.setAttribute('data-tooltip', label);
                btn.setAttribute('data-tooltip-placement', rail ? 'right' : 'top');
            }
            this.sidebar.querySelectorAll('.sidebar-nav__footer [data-tooltip]').forEach((el) => {
                el.setAttribute('data-tooltip-placement', rail ? 'right' : 'top');
            });
            this.sidebar.querySelectorAll('[data-sidebar-label]').forEach((el) => {
                const text = el.querySelector('.sidebar-nav__item-text');
                const truncated = !rail && !!text && text.scrollWidth > text.clientWidth;
                if ((rail && !el.hasAttribute('data-sidebar-group-trigger')) || truncated) {
                    el.setAttribute('data-tooltip', el.getAttribute('data-sidebar-label') || '');
                    el.setAttribute('data-tooltip-placement', 'right');
                } else {
                    el.removeAttribute('data-tooltip');
                }
            });
            this.sidebar.querySelectorAll('[data-sidebar-group]').forEach((group) => {
                group.querySelector('[data-sidebar-group-trigger]')
                    ?.setAttribute('aria-expanded', String(!rail && group.classList.contains('is-open')));
            });
        }

        syncActive() {
            window.FluteNavActive?.mark(location.pathname, this.sidebar);

            this.sidebar.querySelectorAll('[data-sidebar-group]').forEach((group) => {
                const hasActive = !!group.querySelector('[data-sidebar-submenu] a.active');
                const trigger = group.querySelector('[data-sidebar-group-trigger]');
                trigger?.classList.toggle('has-active', hasActive);
                if (hasActive && !group.classList.contains('is-open')) {
                    group.classList.add('is-open');
                    trigger?.setAttribute('aria-expanded', String(!isRail()));
                }
            });
        }

        /** @param {boolean} open */
        setMobile(open) {
            if (open === this.mobileOpen) return;
            this.mobileOpen = open;
            this.sidebar.classList.toggle('is-mobile-open', open);
            this.overlay?.classList.toggle('is-visible', open);
            document.body.classList.toggle('sidebar-mobile-open', open);
            this.mobileToggle?.setAttribute('aria-expanded', String(open));
            if (!isMobile()) return;
            if (open) this.mobileClose?.focus({ preventScroll: true });
            else this.mobileToggle?.focus({ preventScroll: true });
        }

        destroy() {
            this.closeFlyout();
            this.abort.abort();
        }
    }

    function initSidebarNav() {
        const el = document.getElementById('sidebar-nav');
        const current = /** @type {SidebarNav|null} */ (window.sidebarNav || null);
        if (current && current.sidebar === el) return;
        current?.destroy();
        window.sidebarNav = el ? new SidebarNav(el) : null;
    }

    window.initSidebarNav = initSidebarNav;

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initSidebarNav);
    else initSidebarNav();

    document.body.addEventListener('htmx:afterSwap', () => setTimeout(initSidebarNav, 50));
    // The aside survives a repaint, only its children change: rebind from scratch (destroy() aborts every listener).
    document.addEventListener('studio:zone-painted', () => setTimeout(() => {
        /** @type {SidebarNav|null} */ (window.sidebarNav || null)?.destroy();
        window.sidebarNav = null;
        initSidebarNav();
    }, 0));
})();
