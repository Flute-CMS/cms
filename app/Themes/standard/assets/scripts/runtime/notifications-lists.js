// @ts-check

(function () {
    'use strict';

    var EASE = 'cubic-bezier(0.2, 0, 0, 1)';
    var REDUCED = window.matchMedia('(prefers-reduced-motion: reduce)');

    /** @param {number} n */
    function ms(n) { return REDUCED.matches ? 0 : n; }

    /**
     * Bell panel lists: fetched once, refreshed in place, and only changed rows animate.
     *
     * @global
     */
    class NotificationListsMixin {
        /**
         * Run a change and animate the panel between its old and new height, so
         * content swaps (empty state, tab switch, first load) never jump.
         * @param {() => (void|Promise<unknown>)} change
         * @this {FluteNotificationHost}
         */
        morph(change) {
            const d = this.dropdown;
            if (!d || !this.isOpen || !ms(1)) return void change();
            var from = d.getBoundingClientRect().height;
            this.morphAnim?.cancel();
            Promise.resolve(change()).then(() => {
                var to = d.getBoundingClientRect().height;
                if (Math.abs(to - from) < 1) return;
                this.morphAnim = d.animate([{ height: from + 'px' }, { height: to + 'px' }], { duration: 220, easing: EASE });
            });
        }

        /** @returns {FluteNotificationList[]} @this {FluteNotificationHost} */
        lists() {
            return Array.from(this.dropdown?.querySelectorAll('[data-notification-list]') || []);
        }

        /** @this {FluteNotificationHost} */
        activeList() {
            return this.lists().find((l) => !l.hidden) || null;
        }

        /** @param {FluteNotificationList|null} list @this {FluteNotificationHost} */
        load(list) {
            if (list && list.dataset.notificationSrc && !list.dataset.loaded) this.fetchList(list);
        }

        /** @this {FluteNotificationHost} */
        refreshAll() {
            this.lists().forEach((l) => { if (l.dataset.loaded) this.fetchList(l); });
        }

        /** @param {FluteNotificationList} list @this {FluteNotificationHost} */
        fetchList(list) {
            if (list._pending) return;
            var rev = this.rev;
            list._pending = fetch(u(list.dataset.notificationSrc || ''), {
                headers: { 'HX-Request': 'true', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin', cache: 'no-store',
            })
                .then((r) => (r.ok ? r.text() : Promise.reject(r.status)))
                .then((html) => {
                    list._pending = null;
                    // Something changed locally while this was in flight: its HTML
                    // would resurrect deleted items. Ask again.
                    if (rev !== this.rev) return this.fetchList(list);
                    this.render(list, html);
                })
                .catch(() => { list._pending = null; });
        }

        /** @param {HTMLElement} list @param {string} html @this {FluteNotificationHost} */
        render(list, html) {
            var tpl = document.createElement('template');
            tpl.innerHTML = html;
            var first = !list.dataset.loaded;
            list.dataset.loaded = '1';
            var inView = this.isOpen && !list.hidden;
            // Skeleton or empty state giving way to items: fade the list in once.
            var fade = inView && (first || !list.querySelector('.notification-item'));

            if (!first && inView) {
                // In view: only slide new arrivals in. Items read or removed elsewhere
                // leave on the next refresh, after the panel closes.
                var known = new Set(Array.from(list.querySelectorAll('.notification-item'), (i) => /** @type {HTMLElement} */ (i).dataset.id));
                var fresh = Array.from(tpl.content.querySelectorAll('.notification-item')).filter((i) => !known.has(/** @type {HTMLElement} */ (i).dataset.id));
                var ul = list.querySelector('.notifications__items');
                if (!fresh.length) return;
                if (ul) {
                    fresh.reverse().forEach((i) => { ul?.prepend(i); this.enter(/** @type {HTMLElement} */ (i)); });
                    if (typeof htmx !== 'undefined') fresh.forEach((i) => htmx.process(i));
                    this.watchSeen();
                    return;
                }
            }

            var swap = () => {
                list.replaceChildren(tpl.content);
                if (typeof htmx !== 'undefined') htmx.process(list);
            };
            if (inView) this.morph(swap); else swap();
            if (fade && ms(1)) list.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160, easing: 'ease-out' });
            this.watchSeen();
        }

        /** Rows read while the panel was open stay until it closes; they must not greet the next open. @this {FluteNotificationHost} */
        pruneRead() {
            var inbox = /** @type {HTMLElement|null|undefined} */ (this.dropdown?.querySelector("[data-notification-list='unread']"));
            if (!inbox?.dataset.loaded) return;
            inbox.querySelectorAll('.notification-item.viewed').forEach((i) => i.remove());
            if (!inbox.querySelector('.notification-item, .notifications__empty')) this.showEmpty(inbox);
        }

        /** @param {HTMLElement} list @this {FluteNotificationHost} */
        showEmpty(list) {
            var tpl = /** @type {HTMLTemplateElement|null} */ (this.dropdown?.querySelector('template[data-notification-empty]'));
            /** @type {DocumentFragment|HTMLParagraphElement} */
            var p;
            if (tpl) p = /** @type {DocumentFragment} */ (tpl.content.cloneNode(true));
            else {
                p = document.createElement('p');
                p.className = 'notifications__empty';
                p.textContent = this.dropdown?.querySelector('[data-notification-content]')?.getAttribute('data-empty-text') || '';
            }
            var swap = () => list.replaceChildren(p);
            if (this.isOpen && !list.hidden) this.morph(swap); else swap();
        }

        /** @param {HTMLElement} item @this {FluteNotificationHost} */
        shown(item) {
            return item.getClientRects().length > 0 && (this.isOpen || !item.closest('[data-notification-dropdown]'));
        }

        /** New arrival: grow from nothing and fade in. @param {HTMLElement} item @this {FluteNotificationHost} */
        enter(item) {
            if (!ms(1)) return;
            var cs = getComputedStyle(item);
            item.animate([
                { height: '0px', paddingTop: '0px', paddingBottom: '0px', opacity: 0, transform: 'translateY(-4px)' },
                { height: item.offsetHeight + 'px', paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom, opacity: 1, transform: 'none' },
            ], { duration: 260, easing: EASE });
        }

        /** Collapse and remove; resolves once gone. @param {FluteNotificationItem} item @returns {Promise<void>} @this {FluteNotificationHost} */
        collapse(item) {
            if (item._leaving) return item._leaving;
            if (!this.shown(item) || !ms(1)) {
                item.remove();
                return (item._leaving = Promise.resolve());
            }
            var cs = getComputedStyle(item);
            var anim = item.animate([
                { height: item.offsetHeight + 'px', paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom, borderTopWidth: cs.borderTopWidth, opacity: 1 },
                { height: '0px', paddingTop: '0px', paddingBottom: '0px', borderTopWidth: '0px', opacity: 0 },
            ], { duration: 220, easing: EASE, fill: 'forwards' });
            return (item._leaving = anim.finished.catch(() => {}).then(() => item.remove()));
        }

        /**
         * Remove items. A list losing its last rows fades them and morphs straight
         * into the empty state, instead of collapsing to nothing and growing back.
         * @param {HTMLElement[]} items
         * @this {FluteNotificationHost}
         */
        collapseAll(items) {
            /** @type {Map<HTMLElement|null, HTMLElement[]>} */
            var byList = new Map();
            items.forEach((i) => {
                if (i.dataset.leaving) return; // already on its way out (double click)
                i.dataset.leaving = '1';
                i.style.pointerEvents = 'none';
                var list = /** @type {HTMLElement|null} */ (i.closest('[data-notification-list]'));
                byList.set(list, (byList.get(list) || []).concat(i));
            });
            return Promise.all(Array.from(byList, ([list, rows]) => {
                if (!list || list.querySelectorAll('.notification-item').length > rows.length) {
                    return Promise.all(rows.map((i) => this.collapse(i)));
                }
                var fade = this.shown(rows[0]) && ms(1)
                    ? Promise.all(rows.map((i) => i.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 150, easing: 'ease-out', fill: 'forwards' }).finished.catch(() => {})))
                    : Promise.resolve();
                return fade.then(() => this.showEmpty(list));
            }));
        }
    }

    window.NotificationListsMixin = NotificationListsMixin;
})();
