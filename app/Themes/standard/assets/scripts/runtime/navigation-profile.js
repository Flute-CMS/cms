// @ts-check

(function () {
    'use strict';

    /**
     * Profile Dropdown Management with FloatingUI.
     *
     * @global
     */
    class ProfileDropdownManager {
        constructor() {
            /** @type {HTMLElement|null} */
            this.dropdown = null;
            /** @type {HTMLElement|null} */
            this.toggle = null;
            /** @type {HTMLElement|null} */
            this.originalParent = null;
            this.isOpen = false;
            /** @type {(() => void)|null} */
            this.cleanup = null;
            /** @type {HTMLElement|null} */
            this.backdrop = null;
            this.initDropdown();
            // Only a repaint carrying the profile block matters; a fresh menu replaces the old portal.
            document.addEventListener('studio:zone-painted', (e) => {
                const zone = e.target;
                if (!(zone instanceof Element) || !zone.querySelector('[data-profile-toggle], [data-profile-dropdown]')) return;
                this.closeDropdown();
                if (zone.querySelector('[data-profile-dropdown]')) document.querySelectorAll('body > [data-profile-dropdown]').forEach((n) => n.remove());
                else if (this.originalParent?.isConnected) this.restoreToParent();
                this.dropdown = this.toggle = this.originalParent = null;
            });
        }

        initDropdown() {
            const menuKit = /** @type {FluteThemeMenuKit|undefined} */ (window.MenuKit);
            const pressed = menuKit ? menuKit.press("[data-profile-toggle]", () => this.toggleDropdown()) : () => false;
            document.addEventListener("click", (e) => {
                const target = /** @type {Element} */ (e.target);
                const toggle = target.closest("[data-profile-toggle]");
                if (toggle) {
                    e.preventDefault();
                    e.stopPropagation();
                }
                if (pressed()) return;
                if (toggle) {
                    this.toggleDropdown();
                    return;
                }

                const dropdown = target.closest("[data-profile-dropdown]");
                if (!dropdown && this.isOpen) {
                    this.closeDropdown();
                }
            });

            document.addEventListener("keydown", (e) => {
                if (e.key === "Escape" && this.isOpen) {
                    this.closeDropdown();
                }
            });

            document.addEventListener("click", (e) => {
                const link = /** @type {Element} */ (e.target).closest("[data-profile-dropdown] a, [data-profile-dropdown] button[type='submit'], [data-profile-dropdown] [data-modal-open]");
                if (link && this.isOpen) {
                    setTimeout(() => this.closeDropdown(), 100);
                }
            });
        }

        toggleDropdown() {
            this.dropdown = document.querySelector("[data-profile-dropdown]");
            this.toggle = document.querySelector("[data-profile-toggle]");

            if (!this.dropdown) return;

            if (this.isOpen) {
                this.closeDropdown();
            } else {
                this.openDropdown();
            }
        }

        openDropdown() {
            if (!this.dropdown) {
                this.dropdown = document.querySelector("[data-profile-dropdown]");
            }
            if (!this.toggle) {
                this.toggle = document.querySelector("[data-profile-toggle]");
            }

            if (!this.dropdown || !this.toggle) return;

            const notifDropdown = document.querySelector("[data-notification-dropdown].is-open");
            if (notifDropdown) {
                notifDropdown.classList.remove("is-open");
                notifDropdown.setAttribute("aria-hidden", "true");
                const notifToggle = document.querySelector("[data-notification-toggle]");
                if (notifToggle) {
                    notifToggle.setAttribute("aria-expanded", "false");
                }
                this.removeBackdrop();
            }

            // Phones: the kit bottom sheet carries the menu (drag, backdrop, focus).
            if (window.FluteSheet?.present(this.dropdown, { trigger: this.toggle, onClose: () => this.closeDropdown() })) {
                this.toggle.setAttribute("aria-expanded", "true");
                this.isOpen = true;
                this.dropdown.classList.add("is-open");
                this.dropdown.setAttribute("aria-hidden", "false");
                return;
            }

            // Move to body for proper backdrop-filter
            this.moveToBody();
            this.showBackdrop();

            this.toggle.setAttribute("aria-expanded", "true");
            this.isOpen = true;

            this.positionDropdown(() => {
                this.dropdown?.classList.add("is-open");
                this.dropdown?.setAttribute("aria-hidden", "false");
            });
        }

        moveToBody() {
            if (!this.dropdown || this.dropdown.parentElement === document.body) return;
            this.originalParent = this.dropdown.parentElement;
            document.body.appendChild(this.dropdown);
        }

        restoreToParent() {
            if (!this.dropdown || !this.originalParent) return;
            if (this.dropdown.parentElement === document.body) {
                this.originalParent.appendChild(this.dropdown);
            }
        }

        showBackdrop() {
            if (window.innerWidth > 768) return;
            this.removeBackdrop();
            this.backdrop = document.createElement("div");
            this.backdrop.className = "dropdown-backdrop";
            this.backdrop.addEventListener("click", () => this.closeDropdown());
            document.body.appendChild(this.backdrop);
            requestAnimationFrame(() => this.backdrop && this.backdrop.classList.add("is-visible"));
        }

        removeBackdrop() {
            if (!this.backdrop) return;
            this.backdrop.classList.remove("is-visible");
            const el = this.backdrop;
            this.backdrop = null;
            setTimeout(() => el.remove(), 200);
        }

        /** @param {() => void} [onPositioned] */
        positionDropdown(onPositioned) {
            const floating = window.FloatingUIDOM;
            if (!this.toggle || !this.dropdown || !floating) {
                if (onPositioned) onPositioned();
                return;
            }

            let firstUpdate = true;
            const updatePosition = () => {
                if (!this.toggle || !this.dropdown) return;

                floating.computePosition(this.toggle, this.dropdown, {
                    placement: "bottom-end",
                    strategy: "fixed",
                    middleware: [
                        floating.offset(10),
                        floating.flip({
                            fallbackPlacements: ["top-end", "bottom-start", "top-start"],
                        }),
                        floating.shift({ padding: 8 }),
                    ],
                }).then(({ x, y, placement }) => {
                    if (!this.dropdown) return;

                    this.dropdown.style.left = `${x}px`;
                    this.dropdown.style.top = `${y}px`;
                    this.dropdown.setAttribute("data-placement", placement);

                    if (firstUpdate && onPositioned) {
                        firstUpdate = false;
                        requestAnimationFrame(onPositioned);
                    }
                });
            };

            if (this.cleanup) {
                this.cleanup();
            }
            this.cleanup = floating.autoUpdate(
                this.toggle,
                this.dropdown,
                updatePosition,
                {
                    ancestorScroll: true,
                    ancestorResize: true,
                    elementResize: true,
                    layoutShift: true,
                }
            );
        }

        closeDropdown() {
            if (!this.dropdown) {
                this.dropdown = document.querySelector("[data-profile-dropdown]");
            }
            if (!this.toggle) {
                this.toggle = document.querySelector("[data-profile-toggle]");
            }

            if (this.cleanup) {
                this.cleanup();
                this.cleanup = null;
            }

            if (!this.dropdown) return;

            if (window.FluteSheet?.holds(this.dropdown)) {
                window.FluteSheet.dismiss(this.dropdown);
                return;
            }

            this.dropdown.classList.remove("is-open");
            this.dropdown.setAttribute("aria-hidden", "true");
            if (this.toggle) {
                this.toggle.setAttribute("aria-expanded", "false");
            }
            this.isOpen = false;
            this.removeBackdrop();

            setTimeout(() => {
                if (!this.isOpen) {
                    this.restoreToParent();
                }
            }, 200);
        }
    }

    window.ProfileDropdownManager = ProfileDropdownManager;
})();
