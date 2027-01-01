// @ts-check

(function () {
    'use strict';

    var SOUND_KEY = 'flute_notification_sound';
    var MENTION_KEY = 'flute_mention_sound';
    var SEEN_KEY = 'flute_notification_last_seen_id';
    var REDUCED = window.matchMedia('(prefers-reduced-motion: reduce)');
    /** @type {NotificationManager|null} */
    var instance = null;

    /** @param {any[]} list */
    function kindOf(list) { return list.some((n) => n.mention) ? 'mention' : ''; }

    /** @param {number} n */
    function ms(n) { return REDUCED.matches ? 0 : n; }

    /** @param {string} key */
    function stored(key) {
        try { return localStorage.getItem(key); } catch (e) { return null; }
    }

    /**
     * The account's choice wins; the device's stays only for an account that never chose.
     * @param {string|undefined} value @param {boolean} fallback
     */
    function choice(value, fallback) {
        return value === 'true' ? true : value === 'false' ? false : fallback;
    }

    /** @param {string} key @param {string} value */
    function store(key, value) {
        try { localStorage.setItem(key, value); } catch (e) { /* private mode */ }
    }

    /**
     * Counts are optimistic, reconciled by every poll.
     * @global
     */
    class NotificationManager {
        /** @param {FluteNotyf} notyf */
        constructor(notyf) {
            // The app may boot twice (tests, re-inits); document listeners must not.
            if (instance) return instance;
            instance = this;

            this.notyf = notyf;
            this.rev = 0; // bumped by every local mutation; responses started before it are stale
            this.unread = 0;
            this.total = 0;
            this.polling = false;
            /** @type {Map<Element, number>} */
            this.readTimers = new Map();
            this.soundOn = stored(SOUND_KEY) !== 'false';
            this.mentionOn = stored(MENTION_KEY) !== 'false';
            /** @type {HTMLAudioElement|null} */
            this.audio = null;
            /** @type {HTMLElement|null} */
            this.bd = null;

            var self = /** @type {FluteNotificationHost} */ (/** @type {unknown} */ (this));
            self.initCustomEvents();

            var dot = document.getElementById('notification-dot');
            if (!dot || !this.dropdown) return; // guest: no bell

            this.popupEnabled = dot.dataset.popupEnabled === 'true';
            this.soundEnabled = dot.dataset.soundEnabled === 'true';
            this.soundOn = choice(dot.dataset.sound, this.soundOn);
            this.mentionOn = choice(dot.dataset.mentionSound, this.mentionOn);
            this.newest = Number(dot.dataset.newestId) || 0;
            this.unread = self.badgeValue('[data-notification-count-unread]');
            this.total = self.badgeValue('[data-notification-count-all]');
            this.bellLabel = this.toggle?.getAttribute('aria-label') || '';

            this.seen = new IntersectionObserver((entries) => self.onSeen(entries), { threshold: 0.6 });
            self.bind();
            self.updateSoundIcons();
            self.greet();
        }

        get csrfToken() {
            return /** @type {FluteThemeUtils} */ (window.FluteTheme).csrfToken();
        }

        get toggle() {
            return /** @type {HTMLElement|null} */ (document.querySelector('[data-notification-toggle]'));
        }

        /**
         * Lives under <body>: inside the blurred header a fixed element is positioned and blurred relative to it.
         * @returns {HTMLElement|null}
         */
        get dropdown() {
            // Lent to the phone sheet: it comes back under <body> when the sheet closes.
            var lent = /** @type {HTMLElement|null} */ (document.querySelector('[data-sheet-slot] > [data-notification-dropdown]'));
            if (lent) return lent;
            var fresh = document.querySelector(':not(body) > [data-notification-dropdown]');
            if (fresh) {
                document.querySelectorAll('body > [data-notification-dropdown]').forEach((n) => n.remove());
                document.body.appendChild(fresh);
            }
            return document.querySelector('body > [data-notification-dropdown]');
        }

        get isOpen() {
            return !!this.dropdown?.classList.contains('is-open');
        }

        /** @param {string} url @param {string} [method] @param {boolean} [keepalive] */
        apiFetch(url, method = 'GET', keepalive = false) {
            /** @type {Record<string, string>} */
            var headers = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };
            if (method !== 'GET') headers['X-CSRF-Token'] = this.csrfToken || '';
            return fetch(u(url), { method, headers, keepalive, credentials: 'same-origin', cache: 'no-store' });
        }

        /** @this {FluteNotificationHost} */
        bind() {
            var menuKit = /** @type {FluteThemeMenuKit|undefined} */ (window.MenuKit);
            var pressed = menuKit ? menuKit.press('[data-notification-toggle]', () => this.setOpen(!this.isOpen)) : () => false;
            document.addEventListener('click', (e) => {
                if (!pressed()) return this.onClick(e);
                if (/** @type {Element} */ (e.target).closest?.('[data-notification-toggle]')) e.preventDefault();
            });
            // Capture: runs before the kit tabs swap panels, so the height can morph.
            document.addEventListener('click', (e) => {
                var t = /** @type {Element} */ (e.target);
                if (t.closest?.('[data-notification-dropdown] [role="tab"]')) this.morph(() => new Promise(requestAnimationFrame));
            }, true);
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && this.isOpen) this.setOpen(false);
            });
            document.addEventListener('pointerover', (e) => this.preload(e.target), { passive: true });
            document.addEventListener('focusin', (e) => this.preload(e.target));
            // Keyboard users tabbing out of the panel close it; clicks on non-focusable
            // parts of the panel report no relatedTarget and are ignored.
            document.addEventListener('focusout', (e) => {
                var next = /** @type {Element|null} */ (e.relatedTarget);
                // On a phone the panel sits in a modal sheet that owns focus (its close button lies outside the panel).
                var d = this.dropdown;
                if (d && window.FluteSheet?.holds(d)) return;
                if (this.isOpen && next && !next.closest('[data-notification-dropdown], [data-notification-toggle]')) this.setOpen(false);
            });
            document.addEventListener('notification:dismiss', (e) => {
                var item = /** @type {Element} */ (e.target).closest?.('.notification-item');
                if (item) this.removeItem(/** @type {HTMLElement} */ (item).dataset.id || '', false);
                this.schedulePoll();
            });
            document.body.addEventListener('visibilityPoll', () => this.poll());
            // A page that shows a mention live (no notification is sent to who is already looking) rings through here.
            document.addEventListener('flute:mention', () => this.playSound('mention'));

            var frame = 0;
            var follow = () => {
                if (!this.isOpen || frame) return;
                frame = requestAnimationFrame(() => { frame = 0; this.place(); });
            };
            window.addEventListener('resize', follow);
            window.addEventListener('scroll', follow, { passive: true, capture: true });

            document.addEventListener('change', (e) => {
                var el = /** @type {HTMLInputElement} */ (e.target);
                if (el.id === 'notification-sound-profile-toggle') this.setSound(el.checked);
                if (el.id === 'notification-mention-sound-toggle') {
                    this.setMentionSound(el.checked);
                    if (el.checked) this.playSound('mention');
                }
            });
            if (typeof htmx !== 'undefined') htmx.on('htmx:afterSettle', () => this.updateSoundIcons());
        }

        /** @param {MouseEvent} e @this {FluteNotificationHost} */
        onClick(e) {
            var t = /** @type {Element} */ (e.target);
            if (!t.closest) return;

            var more = this.dropdown?.querySelector('.notification-dropdown__more[open]');
            if (more && (!more.contains(t) || t.closest('.notification-dropdown__more-item'))) more.removeAttribute('open');

            if (t.closest('[data-notification-toggle]')) {
                e.preventDefault();
                this.setOpen(!this.isOpen, e.detail === 0);
                return;
            }
            if (!t.closest('[data-notification-dropdown]')) {
                // Outside click (the mobile backdrop included). Items rendered elsewhere
                // (the right sidebar) still get their actions below.
                if (this.isOpen) this.setOpen(false);
                if (!t.closest('.notification-item')) return;
            }

            var hit = (/** @type {string} */ sel) => /** @type {HTMLElement|null} */ (t.closest(sel));
            var el;
            if ((el = hit('[data-notification-delete]'))) {
                e.preventDefault();
                this.removeItem(el.dataset.notificationDelete || '', true);
            } else if ((el = hit('[data-notification-dismiss]'))) {
                e.preventDefault();
                this.removeItem(/** @type {HTMLElement} */ (el.closest('.notification-item'))?.dataset.id || '', false);
            } else if ((el = hit('[data-notification-handler]'))) {
                e.preventDefault();
                var fn = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window))[el.dataset.notificationHandler || ''];
                if (typeof fn === 'function') {
                    try { fn(); } catch (err) { console.error('Error executing notification handler:', err); }
                }
            } else if ((el = hit('[role="tab"]'))) {
                this.load(document.getElementById(el.getAttribute('aria-controls') || ''));
                this.watchSeen();
            } else if (hit('[data-mark-all-read]')) {
                e.preventDefault();
                this.markAllRead();
            } else if (hit('[data-clear-all]')) {
                e.preventDefault();
                this.clearAll();
            } else if (hit('[data-notification-sound-toggle]')) {
                e.preventDefault();
                this.setSound(!this.soundOn);
                if (this.soundOn) this.playSound();
            } else if ((el = hit('.notification-item')) && !t.closest('a, button')) {
                this.openItem(el, e);
            }
        }

        /** Fetch a list before it is needed: bell or tab hover/focus. @param {EventTarget|null} target @this {FluteNotificationHost} */
        preload(target) {
            var t = /** @type {Element} */ (target);
            if (!t || !t.closest) return;
            if (t.closest('[data-notification-toggle]')) {
                this.load(this.activeList());
                return;
            }
            var tab = t.closest('[data-notification-dropdown] [role="tab"]');
            if (tab) this.load(document.getElementById(tab.getAttribute('aria-controls') || ''));
        }

        /** @param {boolean} open @param {boolean} [viaKeyboard] @this {FluteNotificationHost} */
        setOpen(open, viaKeyboard = false) {
            var d = this.dropdown;
            var t = this.toggle;
            if (!d || !t || open === this.isOpen) return;

            // Phones: the kit bottom sheet carries the panel; it calls back once it has slid away.
            var sheet = window.FluteSheet;
            if (!open && sheet?.holds(d)) {
                sheet.dismiss(d);
                return;
            }
            clearTimeout(this.refreshTimer);
            if (open) this.pruneRead();
            var inSheet = open && !!sheet?.present(d, { trigger: t, onClose: () => this.setOpen(false) });
            if (open && !inSheet) this.place();
            d.classList.toggle('is-open', open);
            d.setAttribute('aria-hidden', String(!open));
            t.setAttribute('aria-expanded', String(open));
            if (!inSheet) this.backdrop(open);

            if (open) {
                this.load(this.activeList());
                this.watchSeen();
                if (viaKeyboard) (/** @type {HTMLElement|null} */ (d.querySelector('[role="tab"][aria-selected="true"]')))?.focus({ preventScroll: true });
                return;
            }

            d.querySelector('.notification-dropdown__more[open]')?.removeAttribute('open');
            this.seen?.disconnect();
            this.readTimers.forEach((timer) => clearTimeout(timer));
            this.readTimers.clear();
            if (d.contains(document.activeElement)) t.focus({ preventScroll: true });
            // Refresh while nobody is looking: read items leave the inbox, times update.
            this.refreshTimer = setTimeout(() => this.refreshAll(), 250);
        }

        /** @this {FluteNotificationHost} */
        place() {
            var d = this.dropdown;
            var t = this.toggle;
            if (!d || !t) return;
            var r = t.getBoundingClientRect();
            var vw = document.documentElement.clientWidth;
            var w = d.offsetWidth;
            var top = Math.round(r.bottom + 16);
            d.style.left = Math.round(Math.max(8, Math.min(r.right - w, vw - w - 8))) + 'px';
            d.style.top = top + 'px';
            d.style.setProperty('--notif-top', top + 'px');
        }

        /** Mobile only: the panel is a bottom sheet over a dimmed page. @param {boolean} show @this {FluteNotificationHost} */
        backdrop(show) {
            if (show && !/** @type {FluteThemeUtils} */ (window.FluteTheme).isMobileDevice()) return;
            var bd = this.bd;
            if (!bd) {
                if (!show) return;
                bd = this.bd = document.createElement('div');
                bd.className = 'dropdown-backdrop';
            }
            clearTimeout(this.bdTimer);
            if (show) {
                if (!bd.isConnected) document.body.appendChild(bd);
                bd.getBoundingClientRect(); // commit opacity:0 so the fade runs
                bd.classList.add('is-visible');
                return;
            }
            bd.classList.remove('is-visible');
            this.bdTimer = setTimeout(() => bd?.remove(), 300);
        }

        /** Local state is wrong (a write failed): take the server's word for everything. @this {FluteNotificationHost} */
        resync() {
            this.rev++;
            this.refreshAll();
            this.poll();
        }

        /** @param {HTMLElement} item @param {MouseEvent} e @this {FluteNotificationHost} */
        openItem(item, e) {
            var url = item.dataset.url;
            if (!url || !/^(https?:\/\/|\/)/.test(url)) return;
            if (item.classList.contains('unread')) this.markRead(item.dataset.id || '', true);
            if (e.metaKey || e.ctrlKey || e.shiftKey) {
                window.open(url, '_blank', 'noopener');
                return;
            }
            this.setOpen(false);
            this.navigate(url);
        }

        /**
         * Internal links are clicked through the boosted navbar (hx-boost); others load fully.
         * @param {string} url
         */
        navigate(url) {
            var target = new URL(url, location.href);
            var nav = document.querySelector('.navbar[hx-boost="true"]');
            if (target.origin !== location.origin || !nav || typeof htmx === 'undefined' || !document.getElementById('main')) {
                window.location.assign(url);
                return;
            }
            var a = document.createElement('a');
            a.href = target.href;
            a.hidden = true;
            nav.appendChild(a);
            htmx.process(a);
            var cleanup = (/** @type {Event} */ e) => {
                if (e && /** @type {CustomEvent} */ (e).detail?.elt !== a) return;
                document.removeEventListener('htmx:afterRequest', cleanup);
                a.remove();
            };
            document.addEventListener('htmx:afterRequest', cleanup);
            a.click();
        }

        /** @this {FluteNotificationHost} */
        watchSeen() {
            if (!this.isOpen || !this.seen) return;
            this.dropdown?.querySelectorAll("[data-notification-list='unread'] .notification-item.unread").forEach((i) => this.seen?.observe(i));
        }

        /** Unread items in the open inbox are marked read after being on screen a moment. @param {IntersectionObserverEntry[]} entries @this {FluteNotificationHost} */
        onSeen(entries) {
            entries.forEach((entry) => {
                var item = /** @type {HTMLElement} */ (entry.target);
                clearTimeout(this.readTimers.get(item));
                this.readTimers.delete(item);
                if (!entry.isIntersecting || !this.isOpen || !item.classList.contains('unread')) return;
                this.readTimers.set(item, setTimeout(() => {
                    this.readTimers.delete(item);
                    this.seen?.unobserve(item);
                    if (this.isOpen && item.isConnected && !item.closest('[hidden]')) this.markRead(item.dataset.id || '');
                }, 1200));
            });
        }

        /** @this {FluteNotificationHost} */
        schedulePoll() {
            clearTimeout(this.pollTimer);
            this.pollTimer = setTimeout(() => this.poll(), 600);
        }

        /** @this {FluteNotificationHost} */
        poll() {
            if (this.polling || !this.toggle) return;
            this.polling = true;
            var rev = this.rev;
            this.apiFetch('api/notifications/has-unread')
                .then((r) => (r.ok ? r.json() : null))
                .then((data) => {
                    if (!data) return;
                    // Counts from before a local change would undo its optimistic update.
                    if (rev === this.rev) this.setCounts(Number(data.unread) || 0, Number(data.total) || 0);
                    else this.schedulePoll();
                    var newest = Number(data.newestId) || 0;
                    var prev = this.newest;
                    this.newest = newest;
                    if (newest > prev) this.onArrival(prev);
                })
                .catch(() => {})
                .finally(() => { this.polling = false; });
        }

        /** Page load: chime if something arrived since the last page this browser showed. @this {FluteNotificationHost} */
        greet() {
            var seen = Number(stored(SEEN_KEY)) || 0;
            if (this.newest <= seen) return;
            store(SEEN_KEY, String(this.newest));
            if (seen) this.arrivals(seen).then((list) => { if (list.length) this.playSound(kindOf(list)); });
        }

        /**
         * Admin-panel alerts stay in the admin bell: no chime, no pop-up here.
         * @param {number} after
         * @returns {Promise<FluteNotificationData[]>}
         * @this {FluteNotificationHost}
         */
        arrivals(after) {
            return this.apiFetch('api/notifications/unread?after=' + (Number(after) || 0) + '&limit=20')
                .then((r) => (r.ok ? r.json() : { result: {} }))
                .then((data) => Object.values(data.result || {}).flat()
                    .filter((n) => n && n.id > after && this.isSiteNotification(n))
                    .sort((a, b) => b.id - a.id))
                .catch(() => []);
        }

        /** @param {number} prev newest unread id before this poll @this {FluteNotificationHost} */
        onArrival(prev) {
            this.refreshAll();
            // Another tab of this browser may have announced it already.
            var seen = Math.max(prev, Number(stored(SEEN_KEY)) || 0);
            if (this.newest <= seen) return;
            store(SEEN_KEY, String(this.newest));
            this.arrivals(seen).then((list) => {
                if (!list.length) return;
                this.playSound(kindOf(list));
                // Oldest first, so the newest ends up in front of the stack.
                if (!this.popupEnabled || this.isOpen) return;
                list.filter((n) => document.dispatchEvent(new CustomEvent('flute:notification', { detail: n, cancelable: true })))
                    .slice(0, 3).reverse().forEach((n) => this.showNotificationPopup(n));
            });
        }
    }

    [window.NotificationListsMixin, window.NotificationSurfacesMixin, window.NotificationStateMixin].forEach((Mixin) => {
        var from = /** @type {Record<string, unknown>} */ (/** @type {{ prototype: object }} */ (Mixin).prototype);
        var to = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (NotificationManager.prototype));
        Object.getOwnPropertyNames(from).forEach((key) => {
            if (key !== 'constructor') to[key] = from[key];
        });
    });

    window.NotificationManager = NotificationManager;
})();
