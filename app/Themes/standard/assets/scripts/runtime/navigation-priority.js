// @ts-check

(function () {
    'use strict';

    class NavbarPriorityPlus {
        constructor() {
            /** @type {HTMLElement|null} */
            this.navbar = null;
            /** @type {HTMLDivElement|null} */
            this.overflowEl = null;
            /** @type {ResizeObserver|null} */
            this.ro = null;
            this.init();
            // Only a swap in or around the header changes what fits in it: re-measuring the bar
            // after every fragment elsewhere forced layout ~170 ms per settle (a profile tab = 6 settles).
            document.addEventListener('htmx:afterSettle', (e) => {
                const detail = /** @type {FluteThemeHtmxEvent} */ (e).detail;
                const target = detail && detail.target;
                const header = this.navbar && this.navbar.closest('.navbar');
                if (!target || !this.navbar || !this.navbar.isConnected || target.contains(this.navbar) || (header && header.contains(target))) {
                    this.reinit();
                }
            });
            document.addEventListener('studio:zone-painted', () => this.reinit());
        }

        init() {
            this.navbar = document.querySelector('[data-navbar-morph]');
            if (!this.navbar) return;

            /** @type {HTMLElement|null} */
            this.itemsContainer = this.navbar.querySelector('.navbar-dropdown__items');
            /** @type {HTMLElement|null} */
            this.actionsEl = document.querySelector('.navbar__actions');
            if (!this.itemsContainer || !this.actionsEl) return;

            /** @type {HTMLElement[]} */
            this.items = Array.from(
                this.itemsContainer.querySelectorAll(':scope > .navbar-dropdown__item, :scope > .navbar-dropdown__group')
            );
            if (!this.items.length) return;

            if (window.matchMedia('(max-width: 767px)').matches) return;

            this.createOverflow();
            this.bindEvents();

            this.ro = new ResizeObserver(() => requestAnimationFrame(() => this.update()));
            this.ro.observe(/** @type {Element} */ (this.navbar.closest('.navbar__content')));
            // reinit() runs on every htmx:afterSettle and recreates the ResizeObserver,
            // but the window 'resize' listener targets the persistent window — bind it
            // once, else every navigation leaks another resize handler.
            if (!this._resizeBound) {
                this._resizeBound = true;
                this._onResize = () => requestAnimationFrame(() => this.update());
                window.addEventListener('resize', this._onResize);
            }
            this.update();
        }

        reinit() {
            // The header is persistent: same nav node → just re-measure. A soft refresh morphs the
            // same node back to the server markup and drops the overflow group, so that one starts over.
            if (this.navbar && this.navbar === document.querySelector('[data-navbar-morph]') && this.overflowEl && this.overflowEl.isConnected) {
                this.update();
                return;
            }
            if (this.ro) this.ro.disconnect();
            this.overflowEl = null;
            this.init();
        }

        /**
         * The overflow is a regular menu group, bound by NavbarMenu like the others.
         */
        createOverflow() {
            if (!this.navbar || !this.itemsContainer) return;
            this.overflowEl = document.createElement('div');
            this.overflowEl.className = 'navbar-dropdown__group navbar-dropdown__overflow';
            this.overflowEl.setAttribute('data-nav-group', '');

            this.overflowBtn = document.createElement('button');
            this.overflowBtn.type = 'button';
            this.overflowBtn.className = 'navbar-dropdown__item navbar-dropdown__trigger navbar-dropdown__overflow-btn';
            this.overflowBtn.setAttribute('data-morph-trigger', 'overflow');
            this.overflowBtn.setAttribute('aria-expanded', 'false');
            this.overflowBtn.setAttribute('aria-controls', 'navbar-panel-overflow');

            const label = document.createElement('span');
            label.textContent = this.navbar.dataset.moreLabel || 'More';
            this.overflowBtn.appendChild(label);
            const chevron = this.itemsContainer.querySelector('.navbar-dropdown__chevron');
            if (chevron) this.overflowBtn.appendChild(chevron.cloneNode(true));

            this.overflowPanel = document.createElement('div');
            this.overflowPanel.className = 'navbar-dropdown__panel';
            this.overflowPanel.id = 'navbar-panel-overflow';
            this.overflowPanel.setAttribute('data-morph-content', 'overflow');
            this.overflowPanel.setAttribute('hx-boost', 'true');
            this.overflowPanel.setAttribute('hx-target', '#main');
            this.overflowPanel.setAttribute('hx-swap', 'outerHTML transition:true');

            this.overflowEl.appendChild(this.overflowBtn);
            this.overflowEl.appendChild(this.overflowPanel);
            this.itemsContainer.appendChild(this.overflowEl);
            window.navbarMenu?.addGroup(this.overflowEl);
        }

        bindEvents() {}

        checkOverflow() {
            if (!this.navbar || !this.itemsContainer || !this.actionsEl) return false;
            // Edge check, not scrollWidth: absolutely positioned panels would count as overflow.
            const visible = this.items.filter(item => !item.hasAttribute('data-priority-hidden'));
            const last = visible[visible.length - 1];
            if (last && last.getBoundingClientRect().right > this.itemsContainer.getBoundingClientRect().right + 1) {
                return true;
            }

            const navStyle = document.documentElement.getAttribute('data-nav-style') || '';
            const isFitPill = navStyle === 'pill' || navStyle === 'pill-transparent';

            if (isFitPill) {
                const navbarEl = this.navbar.closest('.navbar');
                if (navbarEl) {
                    const contentEl = navbarEl.querySelector('.navbar__content');
                    if (contentEl) {
                        let totalWidth = 0;
                        for (const child of /** @type {HTMLCollectionOf<HTMLElement>} */ (contentEl.children)) {
                            if (child.offsetParent !== null) {
                                totalWidth += child.getBoundingClientRect().width;
                            }
                        }
                        const style = getComputedStyle(contentEl);
                        const gap = parseFloat(style.gap) || parseFloat(style.columnGap) || 0;
                        const visibleChildren = Array.from(/** @type {HTMLCollectionOf<HTMLElement>} */ (contentEl.children)).filter(c => c.offsetParent !== null).length;
                        totalWidth += gap * Math.max(0, visibleChildren - 1);

                        const padding = parseFloat(getComputedStyle(navbarEl).paddingLeft) + parseFloat(getComputedStyle(navbarEl).paddingRight);
                        const maxAvailable = window.innerWidth - 48;
                        return (totalWidth + padding) > maxAvailable;
                    }
                }
            }

            // Right-aligned nav: free space is on the left; collapse only when items actually collide.
            const itemsRect = this.itemsContainer.getBoundingClientRect();
            const actionsLeft = this.actionsEl.getBoundingClientRect().left;
            const leftBoundary = this.getLeftBoundary();
            const leftGap = itemsRect.left - leftBoundary;
            const rightGap = actionsLeft - itemsRect.right;
            return leftGap < 16 || rightGap < 8;
        }

        getLeftBoundary() {
            if (!this.navbar) return 0;
            let boundary = 0;
            let sib = /** @type {HTMLElement|null} */ (this.navbar.previousElementSibling);
            while (sib) {
                if (sib.offsetParent !== null) {
                    boundary = Math.max(boundary, sib.getBoundingClientRect().right);
                }
                sib = /** @type {HTMLElement|null} */ (sib.previousElementSibling);
            }
            if (!boundary) {
                // Centred layout: the menu sits in its own zone, so the logo
                // cluster to its left is what it must not run into.
                const left = this.navbar.closest('.navbar__content')?.querySelector('.navbar__left');
                if (left) boundary = left.getBoundingClientRect().right;
            }
            return boundary;
        }

        update() {
            if (!this.items.length || !this.overflowEl || !this.navbar) return;

            const navContent = this.navbar.closest('.navbar__content');
            const navLeft = navContent?.querySelector('.navbar__left');

            const collapsibles = {
                socials: navLeft?.querySelector('.navbar__socials'),
                widgets: navLeft?.querySelector('.navbar__widgets'),
                separators: navLeft?.querySelectorAll('.navbar__separator'),
                actionWidgets: navContent?.querySelector('.navbar__action-widgets'),
            };

            this.items.forEach(item => item.removeAttribute('data-priority-hidden'));
            this.overflowEl.style.display = 'none';

            if (collapsibles.socials) collapsibles.socials.removeAttribute('data-priority-hidden');
            if (collapsibles.widgets) collapsibles.widgets.removeAttribute('data-priority-hidden');
            if (collapsibles.actionWidgets) collapsibles.actionWidgets.removeAttribute('data-priority-hidden');
            collapsibles.separators?.forEach(s => s.removeAttribute('data-priority-hidden'));

            if (!this.checkOverflow()) {
                if (window.navbarMenu?.openGroup === this.overflowEl) window.navbarMenu.close();
                return;
            }

            this.overflowEl.style.display = '';

            const hidden = [];
            for (let i = this.items.length - 1; i >= 0; i--) {
                this.items[i].setAttribute('data-priority-hidden', '');
                hidden.unshift({
                    el: this.items[i],
                    triggerId: this.items[i].querySelector('[data-morph-trigger]')?.getAttribute('data-morph-trigger') || null,
                });
                if (!this.checkOverflow()) break;
            }

            if (this.checkOverflow() && collapsibles.actionWidgets) {
                collapsibles.actionWidgets.setAttribute('data-priority-hidden', '');
            }

            if (this.checkOverflow() && collapsibles.widgets) {
                collapsibles.widgets.setAttribute('data-priority-hidden', '');
            }

            if (this.checkOverflow() && collapsibles.socials) {
                collapsibles.socials.setAttribute('data-priority-hidden', '');
            }

            if (this.checkOverflow()) {
                collapsibles.separators?.forEach(s => s.setAttribute('data-priority-hidden', ''));
            }

            this.buildMenu(hidden);
        }

        /**
         * Fills the overflow panel with the hidden menus as titled sections.
         * @param {{el: HTMLElement, triggerId: string|null}[]} hidden
         */
        buildMenu(hidden) {
            const panel = this.overflowPanel;
            if (!panel) return;
            panel.replaceChildren();

            const grid = document.createElement('div');
            grid.className = 'navbar-dropdown__grid';
            /** @type {(HTMLAnchorElement|null)[]} */
            const loose = [];
            let sections = 0;

            hidden.forEach(({ el, triggerId }) => {
                if (!triggerId) {
                    loose.push(this.plainRow(el));
                    return;
                }
                const content = document.querySelector(`[data-morph-content="${triggerId}"]`);
                const links = content ? content.querySelectorAll('a[href]') : [];
                if (!links.length) return;

                const section = document.createElement('div');
                section.className = 'navbar-dropdown__section';
                const title = document.createElement('div');
                title.className = 'navbar-dropdown__section-title';
                title.textContent = el.querySelector('[data-morph-trigger] span')?.textContent?.trim() || '';
                section.appendChild(title);
                links.forEach(link => section.appendChild(link.cloneNode(true)));
                grid.appendChild(section);
                sections++;
            });

            if (loose.length) {
                const section = document.createElement('div');
                section.className = 'navbar-dropdown__section';
                if (sections) {
                    const title = document.createElement('div');
                    title.className = 'navbar-dropdown__section-title';
                    title.textContent = '\u00a0';
                    section.appendChild(title);
                }
                loose.forEach(row => row && section.appendChild(row));
                grid.appendChild(section);
                sections++;
            }

            if (sections > 1) {
                grid.classList.add('has-sections');
                grid.style.setProperty('--dd-cols', String(Math.min(sections, 4)));
            } else {
                grid.classList.add('cols-1');
            }
            panel.appendChild(grid);

            if (window.htmx) window.htmx.process(panel);
            // Open while the set changed (resize): re-size the morphing card.
            if (window.navbarMenu?.openGroup === this.overflowEl) window.navbarMenu.place(panel);
        }

        /**
         * A hidden top-level link rendered as a menu row.
         * @param {HTMLElement & Partial<Pick<HTMLAnchorElement, 'href' | 'target' | 'rel'>>} el
         */
        plainRow(el) {
            const text = (el.querySelector('span[itemprop="name"]') || el.querySelector('span'))?.textContent?.trim();
            if (!text) return null;
            const a = document.createElement('a');
            a.href = el.href || '#';
            a.className = 'navbar-dropdown__menu-link';
            if (el.target) { a.target = el.target; a.rel = el.rel || 'noopener'; }
            const icon = el.querySelector('.navbar-dropdown__item-icon');
            if (icon) {
                const glyph = /** @type {Element} */ (icon.cloneNode(true));
                glyph.setAttribute('class', 'navbar-dropdown__menu-icon');
                a.classList.add('navbar-dropdown__menu-link--icon');
                a.appendChild(glyph);
            }
            const title = document.createElement('span');
            title.className = 'navbar-dropdown__menu-title';
            title.textContent = text;
            a.appendChild(title);
            return a;
        }
    }

    window.NavbarPriorityPlus = NavbarPriorityPlus;
})();
