// @ts-check
/* Entry point: navigation-profile.js and navigation-priority.js load before it. */
(function () {
    'use strict';

    /**
     * Navbar dropdowns: one shared card under the tray that morphs between menus.
     */
    class NavbarMenu {
        constructor() {
            /** @type {FluteNavGroup|null} */
            this.openGroup = null;
            /** @type {number|undefined} */
            this.openTimer = undefined;
            /** @type {number|undefined} */
            this.closeTimer = undefined;
            /** @type {Element|undefined} */
            this.root = undefined;
            this.init();
            document.addEventListener('htmx:afterSettle', () => this.init());
            document.addEventListener('studio:zone-painted', () => this.init());
        }

        init() {
            const root = document.querySelector('[data-navbar-morph]');
            // The header lives in the persistent shell: bind once per node.
            if (!root || root === this.root) return;
            this.root = root;
            this.openGroup = null;
            /** @type {Element} */
            this.items = root.querySelector('.navbar-dropdown__items') || root;

            /** @type {HTMLDivElement} */
            this.viewport = document.createElement('div');
            this.viewport.className = 'navbar-dropdown__viewport';
            root.appendChild(this.viewport);
            this.viewport.addEventListener('mouseenter', () => clearTimeout(this.closeTimer));
            this.viewport.addEventListener('mouseleave', () => this.intendClose());
            this.viewport.addEventListener('focusout', (e) => {
                const next = /** @type {Node|null} */ (e.relatedTarget);
                if (!this.viewport.contains(next) && !this.openGroup?.contains(next)) this.intendClose();
            });

            /** @type {FluteNavGroup[]} */
            this.groups = [];
            root.querySelectorAll('[data-nav-group]').forEach((group) => this.addGroup(/** @type {FluteNavGroup} */ (group)));

            this.initGlider();

            if (!this.docBound) {
                this.docBound = true;
                document.addEventListener('click', (e) => {
                    const target = /** @type {Node|null} */ (e.target);
                    if (this.openGroup && !this.openGroup.contains(target) && !this.viewport.contains(target)) this.close();
                });
                // A followed link swaps #main; the menu must not stay hanging.
                document.addEventListener('htmx:beforeRequest', () => this.close());
                window.addEventListener('resize', () => this.openGroup && this.place(this.openGroup._panel));
            }
        }

        /**
         * Binds a trigger group; priority+ adds its overflow menu through this.
         * @param {FluteNavGroup} group
         */
        addGroup(group) {
            const trigger = /** @type {HTMLElement|null} */ (group.querySelector('[data-morph-trigger]'));
            const panel = /** @type {FluteNavPanel|null} */ (group.querySelector('[data-morph-content]'));
            if (!trigger || !panel || !this.viewport) return;
            group._panel = panel;
            group._index = this.groups.length;
            panel._group = group;
            this.groups.push(group);
            this.viewport.appendChild(panel);
            panel.addEventListener('keydown', (e) => this.onKey(e, group, trigger));

            group.addEventListener('mouseenter', () => this.intendOpen(group));
            group.addEventListener('mouseleave', () => this.intendClose());
            trigger.addEventListener('click', () => {
                this.openGroup === group ? this.close() : this.open(group);
            });
            group.addEventListener('keydown', (e) => this.onKey(e, group, trigger));
            group.addEventListener('focusout', (e) => {
                const next = /** @type {Node|null} */ (e.relatedTarget);
                if (!group.contains(next) && !this.viewport.contains(next)) this.intendClose();
            });
        }

        /** @param {FluteNavGroup} group */
        intendOpen(group) {
            clearTimeout(this.closeTimer);
            clearTimeout(this.openTimer);
            // Hover intent: a cold open waits for the pointer to settle; a
            // switch waits a beat, so sweeping across the bar (say, to the
            // search) does not flash every menu on the way.
            const delay = this.openGroup ? 90 : 140;
            this.openTimer = setTimeout(() => this.open(group), delay);
        }

        intendClose() {
            clearTimeout(this.openTimer);
            clearTimeout(this.closeTimer);
            this.closeTimer = setTimeout(() => this.close(), 220);
        }

        /** @param {FluteNavGroup} group */
        open(group) {
            clearTimeout(this.closeTimer);
            if (this.openGroup === group) return;

            const prev = this.openGroup;
            const panel = group._panel;
            this.openGroup = group;
            if (prev) this.setExpanded(prev, false);
            this.setExpanded(group, true);
            this.moveGlider(group.querySelector('[data-morph-trigger]'));

            if (!prev) {
                // From closed: the card appears in place, no morph from a stale size.
                this.groups.forEach((g) => g._panel && g !== group && this.hide(g._panel, null));
                this.viewport.setAttribute('data-snap', '');
                this.show(panel, null);
                this.place(panel);
                void this.viewport.offsetWidth;
                this.viewport.removeAttribute('data-snap');
                this.viewport.setAttribute('data-open', '');
                return;
            }

            // Switch: the card morphs, the old content leaves toward the side we
            // came from and the new one arrives from the side we are heading to.
            const forward = group._index > prev._index;
            this.hide(prev._panel, forward ? 'to-start' : 'to-end');
            this.show(panel, forward ? 'from-end' : 'from-start');
            this.place(panel);
        }

        close() {
            clearTimeout(this.openTimer);
            if (!this.openGroup) return;
            const group = this.openGroup;
            this.openGroup = null;
            this.setExpanded(group, false);
            this.viewport.removeAttribute('data-open');
            this.glider?.classList.remove('is-visible');
        }

        /** @param {HTMLElement} panel @param {string|null} from */
        show(panel, from) {
            if (from) {
                panel.setAttribute('data-motion', from);
                void panel.offsetWidth;
            }
            panel.removeAttribute('data-motion');
            panel.setAttribute('data-active', '');
        }

        /** @param {HTMLElement} panel @param {string|null} to */
        hide(panel, to) {
            panel.removeAttribute('data-active');
            if (to) panel.setAttribute('data-motion', to);
            else panel.removeAttribute('data-motion');
        }

        /** @param {Element} group @param {boolean} open */
        setExpanded(group, open) {
            group.toggleAttribute('data-open', open);
            group.querySelector('[data-morph-trigger]')?.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        /** Size the card to the panel and centre it under its trigger, inside the window. */
        /** @param {FluteNavPanel} panel */
        place(panel) {
            const trigger = /** @type {Element} */ (panel._group.querySelector('[data-morph-trigger]')).getBoundingClientRect();
            const rootLeft = /** @type {Element} */ (this.root).getBoundingClientRect().left;
            const width = panel.offsetWidth;
            const height = panel.offsetHeight;
            const edge = 12;
            let left = trigger.left + trigger.width / 2 - width / 2;
            left = Math.max(edge, Math.min(left, window.innerWidth - edge - width));
            this.viewport.style.setProperty('--vp-x', `${Math.round(left - rootLeft)}px`);
            this.viewport.style.setProperty('--vp-w', `${width}px`);
            this.viewport.style.setProperty('--vp-h', `${height}px`);
        }

        /** @param {KeyboardEvent} e @param {FluteNavGroup} group @param {HTMLElement} trigger */
        onKey(e, group, trigger) {
            const links = /** @type {HTMLElement[]} */ (Array.from(group._panel.querySelectorAll('a[href]')));
            const at = links.indexOf(/** @type {HTMLElement} */ (document.activeElement));

            if (e.key === 'Escape') {
                this.close();
                trigger.focus();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.open(group);
                links[Math.min(at + 1, links.length - 1)]?.focus();
            } else if (e.key === 'ArrowUp' && at >= 0) {
                e.preventDefault();
                at === 0 ? trigger.focus() : links[at - 1].focus();
            }
        }

        /** A capsule behind the triggers that slides to whichever one is hovered. */
        initGlider() {
            if (!this.items || this.items.querySelector('.navbar-dropdown__glider')) return;
            /** @type {HTMLSpanElement} */
            this.glider = document.createElement('span');
            this.glider.className = 'navbar-dropdown__glider';
            this.glider.setAttribute('aria-hidden', 'true');
            this.items.prepend(this.glider);

            this.items.addEventListener('mouseover', (e) => {
                const item = /** @type {Element} */ (e.target).closest('.navbar-dropdown__item');
                if (item && this.items.contains(item)) this.moveGlider(item);
            });
            this.items.addEventListener('mouseleave', () => {
                if (!this.openGroup) this.glider.classList.remove('is-visible');
            });
        }

        /** @param {Element|null} item */
        moveGlider(item) {
            if (!this.glider || !item) return;
            const box = item.getBoundingClientRect();
            const tray = this.items.getBoundingClientRect();
            // First appearance jumps into place; after that it travels.
            const snap = !this.glider.classList.contains('is-visible');
            this.glider.classList.toggle('is-snap', snap);
            this.glider.style.setProperty('--glider-x', `${box.left - tray.left}px`);
            this.glider.style.setProperty('--glider-w', `${box.width}px`);
            if (snap) void this.glider.offsetWidth;
            this.glider.classList.add('is-visible');
            if (snap) requestAnimationFrame(() => this.glider.classList.remove('is-snap'));
        }
    }

    /**
     * Sticky header state: `<html data-nav-scrolled>` once content scrolls under the bar. Script, not a CSS timeline: Firefox and older Safari lack those.
     * Capture-phase listener, so a page whose body is the scroller works too.
     */
    class TransparentNavbarHandler {
        constructor() {
            this.scrollThreshold = 8;
            this.ticking = false;
            /** @type {boolean|null} */
            this.isScrolled = null;
            this.update = this.update.bind(this);
            document.addEventListener('scroll', () => {
                if (this.ticking) return;
                this.ticking = true;
                requestAnimationFrame(this.update);
            }, { passive: true, capture: true });
            document.addEventListener('htmx:afterSettle', this.update);
            this.update();
        }

        update() {
            this.ticking = false;
            const y = Math.max(window.scrollY, document.documentElement.scrollTop, document.body ? document.body.scrollTop : 0);
            const scrolled = y > this.scrollThreshold;
            if (scrolled === this.isScrolled) return;
            this.isScrolled = scrolled;
            document.documentElement.setAttribute('data-nav-scrolled', scrolled ? 'true' : 'false');
        }
    }

    window.NavbarMenu = NavbarMenu;
    window.TransparentNavbarHandler = TransparentNavbarHandler;

    // Toggle bottom fade on scrollable gateway list (capture phase — scroll doesn't bubble)
    (function () {
        /** @param {Element} inner */
        function syncFade(inner) {
            const wrap = inner.closest(".lk-gw-scroll");
            if (!wrap) return;
            const atEnd = inner.scrollTop + inner.clientHeight >= inner.scrollHeight - 2;
            wrap.classList.toggle("is-scroll-end", atEnd);
        }
        document.addEventListener(
            "scroll",
            (e) => {
                const target = /** @type {Partial<Element>} */ (e.target);
                const inner = target.closest && target.closest("[data-lk-gw-scroll]");
                if (inner) syncFade(inner);
            },
            true
        );
        document.addEventListener("htmx:afterSettle", () => {
            document.querySelectorAll("[data-lk-gw-scroll]").forEach(syncFade);
        });
    })();
})();
