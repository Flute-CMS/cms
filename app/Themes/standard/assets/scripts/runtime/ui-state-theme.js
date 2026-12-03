// @ts-check

(function () {
    'use strict';

    const { showElement, hideElement } = /** @type {NonNullable<Window['__fluteUiState']>} */ (window.__fluteUiState);

    /**
     * Theme toggle handling.
     *
     * @global
     */
    class ThemeManager {
        constructor() {
            this.initTheme();
        }

        initTheme() {
            this.themeToggleButton = document.getElementById("theme-toggle");
            this.sunIcon = this.themeToggleButton
                ? this.themeToggleButton.querySelectorAll(".sun-icon")
                : [];
            this.moonIcon = this.themeToggleButton
                ? this.themeToggleButton.querySelectorAll(".moon-icon")
                : [];
            this.systemIcon = this.themeToggleButton
                ? this.themeToggleButton.querySelectorAll(".system-icon")
                : [];

            const changeThemeEnabled =
                document
                    .querySelector('meta[name="change-theme"]')
                    ?.getAttribute("content") === "true";

            if (!changeThemeEnabled) {
                if (this.themeToggleButton) hideElement(this.themeToggleButton);
                /** @type {NodeListOf<HTMLElement>} */ (document
                    .querySelectorAll(".navbar__theme-switcher"))
                    .forEach(hideElement);
            }

            const defaultTheme =
                document
                    .querySelector('meta[name="default-theme"]')
                    ?.getAttribute("content") || "dark";
            const pref = this.getThemePreference(defaultTheme);
            const currentTheme = changeThemeEnabled
                ? pref === "system"
                    ? this.detectSystemTheme() || defaultTheme
                    : pref
                : defaultTheme;
            this.applyTheme(currentTheme, pref);

            // Legacy binary toggle only when the button is NOT a dropdown trigger.
            this.themeToggleButton?.addEventListener("click", (event) => {
                if (
                    event.currentTarget instanceof Element &&
                    event.currentTarget.hasAttribute("data-dropdown-open")
                ) {
                    return;
                }

                if (!changeThemeEnabled) {
                    return;
                }

                const next =
                    document.documentElement.getAttribute("data-theme") === "light"
                        ? "dark"
                        : "light";
                this.setThemePreference(next);
            });

            document.addEventListener("click", (event) => {
                const target = event.target;
                if (!(target instanceof Element)) return;
                const btn = target.closest("[data-theme-set]");
                if (!btn) return;

                event.preventDefault();
                if (!changeThemeEnabled) return;

                const theme = btn.getAttribute("data-theme-set");
                if (!theme) return;

                this.setThemePreference(theme);

                const menu = btn.closest("[data-dropdown]");
                const menuKit = /** @type {FluteThemeMenuKit|undefined} */ (window.MenuKit);
                if (menu && menuKit && typeof menuKit.close === "function") {
                    menuKit.close(menu);
                }
            });

            this.initSystemThemeListener();

            window.addEventListener("switch-theme", (event) => {
                const theme = /** @type {CustomEvent<{ theme?: string } | null>} */ (event).detail?.theme;
                if (theme) this.setThemePreference(theme, false);
            });
        }

        /** @param {string} [fallback] */
        getThemePreference(fallback = "system") {
            const cookie = getCookie("theme");
            if (cookie === "light" || cookie === "dark") return cookie;
            if (cookie === "system") return "system";
            // Empty/missing cookie = follow OS (profile appearance "system").
            return cookie ? fallback : "system";
        }

        /** @param {string} theme @param {boolean} [emit] */
        setThemePreference(theme, emit = true) {
            const pref =
                theme === "system" || theme === "light" || theme === "dark"
                    ? theme
                    : "system";

            if (pref === "system") {
                setCookie("theme", "", -1);
                this.applyTheme(this.detectSystemTheme(), pref);
            } else {
                setCookie("theme", pref, 365);
                this.applyTheme(pref, pref);
            }

            // Other surfaces (profile appearance) listen for this. Prefer-cookie already
            // written above so re-entrant listeners can no-op on the same value.
            if (emit) {
                window.dispatchEvent(
                    new CustomEvent("switch-theme", { detail: { theme: pref } })
                );
            }
        }

        /** @param {string} pref */
        updateIcons(pref) {
            const mode =
                pref === "system" || pref === "light" || pref === "dark"
                    ? pref
                    : "system";
            const resolved =
                document.documentElement.getAttribute("data-theme") || "dark";

            /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll(".system-icon")).forEach((el) => {
                if (mode === "system") showElement(el);
                else hideElement(el);
            });
            /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll(".sun-icon")).forEach((el) => {
                // Navbar dropdown shows preference; profile/tabbar show resolved theme.
                const inTrigger = el.closest(
                    "#theme-toggle, .navbar__theme-trigger"
                );
                const show = inTrigger
                    ? mode === "light"
                    : mode === "system"
                      ? resolved === "light"
                      : mode === "light";
                if (show) showElement(el);
                else hideElement(el);
            });
            /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll(".moon-icon")).forEach((el) => {
                const inTrigger = el.closest(
                    "#theme-toggle, .navbar__theme-trigger"
                );
                const show = inTrigger
                    ? mode === "dark"
                    : mode === "system"
                      ? resolved === "dark"
                      : mode === "dark";
                if (show) showElement(el);
                else hideElement(el);
            });
        }

        /** @param {string} pref */
        updateThemeMenu(pref) {
            const mode =
                pref === "system" || pref === "light" || pref === "dark"
                    ? pref
                    : "system";

            document.querySelectorAll("[data-theme-set]").forEach((el) => {
                const active = el.getAttribute("data-theme-set") === mode;
                el.classList.toggle("active", active);
                el.setAttribute("aria-current", active ? "true" : "false");
            });

            document.querySelectorAll("[data-theme-pref]").forEach((el) => {
                el.setAttribute("data-theme-pref", mode);
            });

            // Appearance picker in the settings modal follows a change made elsewhere (sidebar switch).
            /** @type {NodeListOf<HTMLInputElement>} */ (document.querySelectorAll('input[name="theme"][data-save-theme]')).forEach((el) => {
                el.checked = el.value === mode;
            });

            const label = document.querySelector(
                `[data-theme-set="${mode}"] small, [data-theme-set="${mode}"] .navbar__theme-option-label`
            );
            document.querySelectorAll("[data-theme-label]").forEach((el) => {
                if (label && label.textContent) el.textContent = label.textContent.trim();
            });
        }

        /** @param {string} theme @param {string} pref */
        applyTheme(theme, pref) {
            const resolved = theme === "light" ? "light" : "dark";
            document.documentElement.setAttribute("data-theme", resolved);
            const preference =
                pref === "system" || pref === "light" || pref === "dark"
                    ? pref
                    : this.getThemePreference("system");
            this.updateIcons(preference);
            this.updateThemeMenu(preference);
        }

        detectSystemTheme() {
            return window.matchMedia("(prefers-color-scheme: dark)").matches
                ? "dark"
                : "light";
        }

        initSystemThemeListener() {
            const darkModeMediaQuery = window.matchMedia(
                "(prefers-color-scheme: dark)"
            );
            if (darkModeMediaQuery.addEventListener) {
                darkModeMediaQuery.addEventListener("change", (e) => {
                    if (!getCookie("theme")) {
                        const defaultTheme =
                            document
                                .querySelector('meta[name="default-theme"]')
                                ?.getAttribute("content") || "dark";
                        const newTheme = e.matches ? "dark" : "light";
                        const changeThemeEnabled =
                            document
                                .querySelector('meta[name="change-theme"]')
                                ?.getAttribute("content") === "true";
                        const finalTheme = changeThemeEnabled
                            ? newTheme
                            : defaultTheme;
                        this.applyTheme(finalTheme, "system");
                    }
                });
            }
        }
    }

    window.ThemeManager = ThemeManager;
})();
