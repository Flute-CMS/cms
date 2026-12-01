// @ts-check

(function () {
    'use strict';

    class FluteApp {
        constructor() {
            const ctors = /** @type {FluteThemeRuntimeClasses} */ (/** @type {unknown} */ (window));
            this.notyf = /** @type {FluteNotyf} */ (/** @type {NonNullable<Window['ToastKit']>} */ (window.ToastKit).api);

            this.notifications = new ctors.NotificationManager(this.notyf);
            this.modals = {};
            this.tooltips = { hideAllTooltips() { } };
            this.dropdowns = {
                closeAllDropdowns() {
                    document.querySelectorAll('[data-dropdown]:not([hidden])').forEach(function (menu) {
                        /** @type {FluteThemeMenuKit} */ (window.MenuKit).close(menu);
                    });
                },
            };
            this.theme = new ctors.ThemeManager();
            this.forms = new ctors.FormManager();
            this.confirmations = new ctors.ConfirmationManager();

            this.initEvents();
        }

        initEvents() {
            // X-Toasts on htmx responses are read by the kit (toast.js) itself.
            window.addEventListener('htmx:sendError', () => this.reportSendError());

            this.forms.initInputHandlers();
        }

        reportSendError() {
            const lang = document.documentElement.getAttribute('lang');
            const message = lang === 'ru'
                ? 'Произошла ошибка при выполнении запроса. Пожалуйста, перезагрузите страницу.'
                : 'Error sending request. Please refresh the page and try again.';

            this.notyf.open({ type: 'error', message });
        }
    }

    function boot() {
        const app = new FluteApp();

        window.app = /** @type {NonNullable<Window['app']>} */ (/** @type {unknown} */ (app));

        // Wire actions ask through the site's dialog: the question is the title, the button repeats the action.
        if (window.FluteUI) {
            window.FluteUI.confirm = function (message, el, proceed) {
                if (!el) return;
                const label = el.matches('form') ? el.querySelector('[type="submit"]') : el;
                app.confirmations.showConfirmDialog({
                    title: message,
                    message: el.getAttribute('data-wire-confirm-text') || '',
                    confirmText: label ? (label.textContent || '').trim() : undefined,
                    type: /danger/.test((label || el).className) ? 'error' : 'accent',
                    onConfirm: proceed,
                });
            };
        }
        window.notyf = app.notyf;
        window.flute = Object.assign(window.flute || {}, {
            dropdowns: app.dropdowns,
            tooltips: app.tooltips,
        });

        const ctors = /** @type {FluteThemeRuntimeClasses & { NavbarMenu: new () => FluteNavbarMenu }} */ (/** @type {unknown} */ (window));
        window.navbarMenu = new ctors.NavbarMenu();
        window.navbarPriorityPlus = new ctors.NavbarPriorityPlus();
        window.transparentNavbarHandler = new ctors.TransparentNavbarHandler();
        window.profileDropdown = /** @type {Record<string, any>} */ (new ctors.ProfileDropdownManager());
    }

    window.FluteApp = FluteApp;
    /** @type {FluteThemeUtils} */ (window.FluteTheme).onReady(boot);
})();
