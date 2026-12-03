// @ts-check

(function () {
    'use strict';

    var REDUCED = window.matchMedia('(prefers-reduced-motion: reduce)');

    /** @param {number} n */
    function ms(n) { return REDUCED.matches ? 0 : n; }

    /**
     * Bell counts and row state: optimistic writes, reconciled by resync().
     *
     * @global
     */
    class NotificationStateMixin {
        /** @param {string} id @returns {HTMLElement[]} @this {FluteNotificationHost} */
        findItems(id) {
            return id ? Array.from(document.querySelectorAll('.notification-item[data-id="' + CSS.escape(id) + '"]')) : [];
        }

        /** @param {string} sel @this {FluteNotificationHost} */
        badgeEl(sel) {
            var host = document.querySelector(sel);
            return host ? host.querySelector('.badge__label') || host.querySelector('.badge') : null;
        }

        /** @param {string} sel @this {FluteNotificationHost} */
        badgeValue(sel) {
            return parseInt(this.badgeEl(sel)?.textContent || '0', 10) || 0;
        }

        /** @param {number} unread @param {number} total @this {FluteNotificationHost} */
        setCounts(unread, total) {
            this.unread = Math.max(0, unread);
            this.total = Math.max(this.unread, total);
            var unreadBadge = this.badgeEl('[data-notification-count-unread]');
            var allBadge = this.badgeEl('[data-notification-count-all]');
            if (unreadBadge) unreadBadge.textContent = String(this.unread);
            if (allBadge) allBadge.textContent = String(this.total);
            document.getElementById('notification-dot')?.classList.toggle('active', this.unread > 0);
            this.toggle?.setAttribute('aria-label', this.bellLabel + (this.unread ? ' (' + this.unread + ')' : ''));
        }

        /** @param {HTMLElement} item @this {FluteNotificationHost} */
        paintRead(item) {
            if (!item.classList.contains('unread')) return false;
            item.classList.replace('unread', 'viewed');
            item.classList.add('is-read-flash');
            item.addEventListener('animationend', () => item.classList.remove('is-read-flash'), { once: true });
            var dot = item.querySelector('.notification-unread-indicator');
            if (dot) {
                dot.classList.add('is-leaving');
                setTimeout(() => dot?.remove(), ms(260));
            }
            return true;
        }

        /** @param {string} id @param {boolean} [keepalive] navigation follows @this {FluteNotificationHost} */
        markRead(id, keepalive = false) {
            var items = this.findItems(id);
            var was = items.map((i) => this.paintRead(i)).some(Boolean);
            if (items.length && !was) return; // already read here
            this.rev++;
            if (was) this.setCounts(this.unread - 1, this.total);
            this.apiFetch('api/notifications/' + id, 'PUT', keepalive).finally(() => this.schedulePoll());
        }

        /** @param {string} id @param {boolean} server @this {FluteNotificationHost} */
        removeItem(id, server) {
            var items = this.findItems(id).filter((i) => !i.dataset.leaving);
            if (!items.length) return;
            this.rev++;
            if (server) {
                var wasUnread = items.some((i) => i.classList.contains('unread'));
                this.setCounts(this.unread - (wasUnread ? 1 : 0), this.total - 1);
                this.apiFetch('api/notifications/' + id, 'DELETE')
                    .then((r) => { if (!r.ok) this.resync(); })
                    .catch(() => this.resync());
            }
            this.collapseAll(items);
        }

        /** @this {FluteNotificationHost} */
        markAllRead() {
            this.rev++;
            document.querySelectorAll('.notification-item.unread').forEach((i) => this.paintRead(/** @type {HTMLElement} */ (i)));
            // The inbox holds unread ones only: they leave it together.
            var inbox = /** @type {HTMLElement|null|undefined} */ (this.dropdown?.querySelector("[data-notification-list='unread']"));
            if (inbox?.dataset.loaded) this.collapseAll(Array.from(inbox.querySelectorAll('.notification-item')));
            this.setCounts(0, this.total);
            this.apiFetch('api/notifications/read-all', 'PUT')
                .then((r) => { if (!r.ok) this.resync(); })
                .catch(() => this.resync());
        }

        /** @this {FluteNotificationHost} */
        clearAll() {
            this.rev++;
            this.lists().forEach((list) => {
                if (!list.dataset.loaded) return; // fetched on demand, already empty then
                var items = /** @type {HTMLElement[]} */ (Array.from(list.querySelectorAll('.notification-item')));
                if (items.length) this.collapseAll(items);
                else if (!list.querySelector('.notifications__empty')) this.showEmpty(list);
            });
            this.setCounts(0, 0);
            this.apiFetch('api/notifications/clear', 'DELETE')
                .then((r) => { if (!r.ok) this.resync(); })
                .catch(() => this.resync());
        }
    }

    window.NotificationStateMixin = NotificationStateMixin;
})();
