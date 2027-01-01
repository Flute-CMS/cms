// @ts-check

(function () {
    'use strict';

    var SOUND_KEY = 'flute_notification_sound';
    var MENTION_KEY = 'flute_mention_sound';

    /**
     * A kit switch draws itself from its host's `data-selected`, which only a change event updates.
     * @param {string} id @param {boolean} on
     */
    function paint(id, on) {
        var input = /** @type {HTMLInputElement|null} */ (document.getElementById(id));
        if (!input) return;
        input.checked = on;
        var host = input.closest('[data-field-root]');
        host?.setAttribute('data-selected', String(on));
        host?.setAttribute('aria-checked', String(on));
    }

    /**
     * @global
     */
    class NotificationSurfacesMixin {

        /** @param {boolean} on @this {FluteNotificationHost} */
        setSound(on) {
            this.soundOn = on;
            try { localStorage.setItem(SOUND_KEY, on ? 'true' : 'false'); } catch (e) { /* private mode */ }
            this.saveSoundChoice('sound', on);
            this.updateSoundIcons();
        }

        /** @this {FluteNotificationHost} */
        updateSoundIcons() {
            var btn = /** @type {HTMLElement|null} */ (document.querySelector('[data-notification-sound-toggle]'));
            if (btn) {
                var on = btn.querySelector('[data-sound-icon-on]');
                var off = btn.querySelector('[data-sound-icon-off]');
                if (on) /** @type {HTMLElement} */ (on).style.display = this.soundOn ? '' : 'none';
                if (off) /** @type {HTMLElement} */ (off).style.display = this.soundOn ? 'none' : '';
                btn.classList.toggle('is-muted', !this.soundOn);
                var label = this.soundOn ? btn.dataset.labelOn || 'Sound enabled' : btn.dataset.labelOff || 'Sound disabled';
                btn.setAttribute('aria-label', label);
                btn.setAttribute('aria-pressed', String(this.soundOn));
            }
            paint('notification-sound-profile-toggle', this.soundOn);
            paint('notification-mention-sound-toggle', this.mentionOn);
        }

        /** @param {boolean} on @this {FluteNotificationHost} */
        setMentionSound(on) {
            this.mentionOn = on;
            try { localStorage.setItem(MENTION_KEY, on ? 'true' : 'false'); } catch (e) { /* private mode */ }
            this.saveSoundChoice('mention_sound', on);
        }

        /** @param {'sound'|'mention_sound'} field @param {boolean} on @this {FluteNotificationHost} */
        saveSoundChoice(field, on) {
            if (!document.getElementById('notification-dot')) return;
            this.apiFetch('api/notifications/settings/sound?' + field + '=' + (on ? '1' : '0'), 'PUT').catch(() => {});
        }

        /**
         * A mention rings higher when the person keeps the mention sound on; without it, it is any notification.
         * @param {string} [kind] `mention`
         * @this {FluteNotificationHost}
         */
        playSound(kind) {
            if (!this.soundEnabled) return;
            var mention = kind === 'mention' && this.mentionOn;
            if (!mention && !this.soundOn) return;
            try {
                if (!this.audio) {
                    this.audio = new Audio(u('assets/sounds/notification.wav'));
                    this.audio.volume = 0.5;
                }
                /** @type {any} */ (this.audio).preservesPitch = false;
                this.audio.playbackRate = mention ? 1.5 : 1;
                this.audio.currentTime = 0;
                this.audio.play().catch(() => {});
            } catch (e) { /* no audio */ }
        }

        /**
         * Admin-panel alerts stay in the admin bell: no popup or chime here.
         * @param {{url?: string|null}} n
         * @this {FluteNotificationHost}
         */
        isSiteNotification(n) {
            if (!n.url) return true;
            try {
                var admin = new URL(u('admin'), location.href).pathname.replace(/\/$/, '');
                var path = new URL(u(n.url), location.href).pathname;
                return path !== admin && path.indexOf(admin + '/') !== 0;
            } catch (e) {
                return true;
            }
        }

        /** @param {FluteNotificationData} notification @this {FluteNotificationHost} */
        showNotificationPopup(notification) {
            var plain = (/** @type {unknown} */ s) => String(s || '')
                .replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1') // markdown links/images → their text
                .replace(/<[^>]*>/g, '')
                .replace(/[*`#>~]+|(?<![\p{L}\p{N}])_+|_+(?![\p{L}\p{N}])/gu, '')
                .replace(/\s+/g, ' ')
                .trim();
            var url = notification.url && notification.type !== 'button' ? u(notification.url) : '';
            var open = () => {
                this.markRead(String(notification.id), !!url);
                if (url) this.navigate(url);
            };
            var label = document.getElementById('notification-dot')?.dataset.openLabel || 'Open';
            /** @type {NonNullable<Window['ToastKit']>} */ (window.ToastKit).show({
                title: plain(notification.title),
                message: plain(notification.content),
                className: 'toast--notification',
                duration: 6000,
                action: url ? { label: label, callback: () => { open(); return true; } } : undefined,
                events: {
                    click: (/** @type {MouseEvent} */ e, /** @type {any} */ el) => {
                        if (!url || /** @type {Element} */ (e.target).closest('.toast__action, .toast__close-button')) return;
                        open();
                        el._dismiss();
                    },
                },
            });
        }

        /** @param {unknown} str @this {FluteNotificationHost} */
        escapeHtml(str) {
            return /** @type {FluteThemeUtils} */ (window.FluteTheme).escapeHtml(str);
        }

        /** @param {FluteThemeHtmxEvent|null|undefined} evt @this {FluteNotificationHost} */
        handleToasts(evt) {
            var xhr = evt && evt.detail && evt.detail.xhr;
            if (!xhr || xhr.__fluteToastsRead) return;
            xhr.__fluteToastsRead = true;
            try {
                var toasts = JSON.parse(xhr.getResponseHeader('X-Toasts') || 'null');
                if (Array.isArray(toasts)) toasts.forEach((toast) => this.displayToast(toast));
            } catch (error) {
                console.error('Error handling toast notifications:', error);
            }
        }

        /** @param {Record<string, unknown>|null|undefined} toast @this {FluteNotificationHost} */
        displayToast(toast) {
            return toast ? this.notyf.open(toast) : null;
        }

        /** @this {FluteNotificationHost} */
        initCustomEvents() {
            window.addEventListener('delayed-redirect', (event) => {
                try {
                    var detail = /** @type {CustomEvent} */ (event).detail || {};
                    var safeUrl = String(detail.url || '');
                    if (safeUrl && detail.delay && /^(https?:\/\/|\/)/.test(safeUrl)) {
                        setTimeout(() => { window.location.href = safeUrl; }, detail.delay);
                    }
                } catch (error) {
                    console.error('Error handling delayed redirect:', error);
                }
            });
        }
    }

    window.NotificationSurfacesMixin = NotificationSurfacesMixin;
})();
