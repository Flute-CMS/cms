// @ts-check

/**
 * Avatar/banner upload from the cosmetics panel: crops, then posts to /profile/cosmetics/image as plain multipart
 * (the wire form drops files). On success dispatches `user-change`, which swaps avatars/banners across the theme.
 */
(function () {
    'use strict';

    /** @typedef {{ success?: boolean, message?: string, field?: string, avatar?: string, banner?: string }} ImageAnswer */

    /** @type {Record<string, FluteCropOptions>} */
    const CROP = {
        avatar: { aspectRatio: 1, round: true, width: 512, height: 512 },
        banner: { aspectRatio: 820 / 312, round: false, width: 820, height: 312 },
    };

    /**
     * @param {string} url
     * @param {FormData} form
     * @returns {Promise<ImageAnswer>}
     */
    function post(url, form) {
        return fetch(url, {
            method: "POST",
            body: form,
            credentials: "same-origin",
            headers: {
                "X-Requested-With": "XMLHttpRequest",
                Accept: "application/json",
            },
        }).then(function (r) {
            if (window.FluteProfileLive) window.FluteProfileLive.forward(r);
            return r.json().catch(function () {
                return { success: false, message: r.status === 403 ? "Forbidden" : "Error" };
            });
        });
    }

    /** @param {string} msg */
    function toastError(msg) {
        var notyf = /** @type {Partial<FluteNotyf> | undefined} */ (window.notyf);
        var kitApi = window.ToastKit && /** @type {FluteNotyf | undefined} */ (window.ToastKit.api);
        if (notyf && typeof notyf.error === "function") {
            notyf.error(msg);
        } else if (kitApi) {
            kitApi.error(msg);
        }
    }

    /** @param {string} url */
    function bust(url) {
        if (!url) return "";
        var sep = url.indexOf("?") >= 0 ? "&" : "?";
        return url + sep + "_=" + Date.now();
    }

    /**
     * @param {ImageAnswer | null} data
     * @param {boolean} isRemove
     */
    function reflect(data, isRemove) {
        if (!data || !data.success) {
            toastError((data && data.message) || "Error");
            return;
        }
        // Always repaint — reset returns default asset URLs.
        if (data.field === "avatar") {
            var avatarUrl = bust(data.avatar || "");
            document
                .querySelectorAll(/** @type {'img'} */ (
                    "#cosmetics-tiles .flute-avatar__img, [data-cos-preview-card] .flute-avatar__img, .profile__avatar img, .us-shell .flute-avatar__img, [data-us-avatar-preview]"
                ))
                .forEach(function (el) {
                    if (avatarUrl) el.src = avatarUrl;
                });
            if (isRemove) {
                document.querySelectorAll('[data-cos-remove="avatar"]').forEach(function (btn) {
                    btn.remove();
                });
            }
        }
        if (data.field === "banner") {
            var bannerUrl = bust(data.banner || "");
            document.querySelectorAll(/** @type {'div'} */ ("[data-cos-banner-preview], .profile__banner, .dc-card__banner")).forEach(function (el) {
                if (el.classList && el.classList.contains("profile__banner")) {
                    var img = el.querySelector("img");
                    if (img && bannerUrl) img.src = bannerUrl;
                    else if (bannerUrl) el.style.backgroundImage = "url('" + bannerUrl + "')";
                } else {
                    el.style.backgroundImage = bannerUrl ? "url('" + bannerUrl + "')" : "";
                }
            });
            if (isRemove) {
                document.querySelectorAll('[data-cos-remove="banner"]').forEach(function (btn) {
                    btn.remove();
                });
            }
        }
        document.dispatchEvent(
            new CustomEvent("user-change", {
                detail: { avatar: data.avatar, banner: data.banner },
            })
        );
    }

    /**
     * @param {Element} tile
     * @param {string} field
     * @param {File} file
     */
    function upload(tile, field, file) {
        const form = new FormData();
        form.append("image", file, file.name || field + ".png");
        form.append("field", field);
        form.append("_csrf_token", tile.getAttribute("data-csrf") || "");
        tile.classList.add("is-busy");
        post(/** @type {string} */ (tile.getAttribute("data-url")), form).then(function (data) {
            tile.classList.remove("is-busy");
            reflect(data, false);
        }).catch(function () { tile.classList.remove("is-busy"); });
    }

    /**
     * @param {Element} tile
     * @param {string} field
     */
    function pickAndUpload(tile, field) {
        const input = document.createElement("input");
        input.type = "file";
        input.accept = "image/png,image/jpeg,image/gif,image/webp";
        input.style.display = "none";
        document.body.appendChild(input);
        input.addEventListener("change", function () {
            const file = input.files && input.files[0];
            document.body.removeChild(input);
            if (!file) return;
            var cropper = /** @type {FluteImageCropper | undefined} */ (window.ImageCropper);
            if (cropper && typeof cropper.open === "function") {
                cropper.open(file, CROP[field]).then(function (cropped) {
                    upload(tile, field, cropped || file);
                }).catch(function () {});
            } else {
                upload(tile, field, file);
            }
        });
        input.click();
    }

    document.addEventListener("click", function (e) {
        const target = /** @type {Element} */ (e.target);
        const remove = target.closest("[data-cos-remove]");
        if (remove) {
            e.preventDefault();
            e.stopPropagation();
            const field = remove.getAttribute("data-cos-remove") || "";
            const form = new FormData();
            form.append("field", field);
            form.append("remove", "1");
            form.append("_csrf_token", remove.getAttribute("data-csrf") || "");
            const tile = remove.closest(".pe-tile") || remove;
            tile.classList.add("is-busy");
            remove.classList.add("is-busy");
            post(/** @type {string} */ (remove.getAttribute("data-url")), form)
                .then(function (data) {
                    tile.classList.remove("is-busy");
                    remove.classList.remove("is-busy");
                    reflect(data, true);
                })
                .catch(function () {
                    tile.classList.remove("is-busy");
                    remove.classList.remove("is-busy");
                    toastError("Error");
                });
            return;
        }

        const tile = target.closest("[data-cos-upload]");
        if (!tile) return;
        pickAndUpload(tile, tile.getAttribute("data-cos-upload") || "");
    });
})();

/**
 * Profile colour: saves to /profile/cosmetics/color; the preview uses the dark variant.
 */
(function () {
    'use strict';

    /**
     * @typedef {{ dark: string | null, light?: string | null }} NameColor
     * @typedef {{ primary: string, secondary?: string, surface?: { dark?: string }, surface2?: { dark?: string }, name?: NameColor }} ServerTheme
     * @typedef {{ success?: boolean, theme?: ServerTheme | null, variants?: NameColor | null }} ColorAnswer
     */

    /**
     * @param {string} url
     * @param {FormData} form
     * @returns {Promise<ColorAnswer>}
     */
    function post(url, form) {
        return fetch(url, {
            method: "POST",
            body: form,
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" },
        }).then(function (r) {
            if (window.FluteProfileLive) window.FluteProfileLive.forward(r);
            return r.json().catch(function () {
                return { success: false };
            });
        });
    }

    /** @param {unknown} v */
    function isHex(v) {
        return typeof v === "string" && /^#[0-9a-fA-F]{6}$/.test(v);
    }

    // Mix two hex colors — mirrors ProfileColorService::mixToward (PHP) for live preview.
    /**
     * @param {string} from
     * @param {string} to
     * @param {number} amount
     */
    function mixHex(from, to, amount) {
        if (!isHex(from) || !isHex(to)) return from;
        amount = Math.max(0, Math.min(1, amount));
        var a = 1 - amount;
        var ch = function (/** @type {string} */ h, /** @type {number} */ i) { return parseInt(h.substr(i, 2), 16); };
        var h2 = function (/** @type {number} */ n) { return ("0" + Math.round(n).toString(16)).slice(-2); };
        return "#" +
            h2(ch(from, 1) * a + ch(to, 1) * amount) +
            h2(ch(from, 3) * a + ch(to, 3) * amount) +
            h2(ch(from, 5) * a + ch(to, 5) * amount);
    }

    /**
     * @param {Element} root
     * @param {string} slot
     */
    function readSlot(root, slot) {
        var s = root.querySelector('[data-cos-color-slot="' + slot + '"]');
        if (!s) return "";
        var el = /** @type {HTMLInputElement | null} */ (s.querySelector("[data-color-native]") || s.querySelector("[data-color-text]"));
        return el ? el.value : "";
    }

    /**
     * @param {HTMLElement} el
     * @param {NameColor | null | undefined} name
     */
    function setNameVars(el, name) {
        el.style.removeProperty("color");
        if (name && name.dark) {
            el.style.setProperty("--dc-name-dark", name.dark);
            el.style.setProperty("--dc-name-light", name.light || name.dark);
        } else {
            el.style.removeProperty("--dc-name-dark");
            el.style.removeProperty("--dc-name-light");
        }
    }

    // name is {dark, light}; CSS picks the variant for html[data-theme].
    /**
     * @param {string} primary
     * @param {string | undefined} secondary
     * @param {string | undefined} surfDark
     * @param {string | undefined} surf2Dark
     * @param {NameColor | null | undefined} name
     */
    function applyThemeVars(primary, secondary, surfDark, surf2Dark, name) {
        document.querySelectorAll(/** @type {'div'} */ ("[data-cos-preview-name]")).forEach(function (el) {
            setNameVars(el, name || (primary ? { dark: primary, light: primary } : null));
        });
        document.querySelectorAll(/** @type {'div'} */ ("[data-cos-preview-card]")).forEach(function (card) {
            card.removeAttribute("data-profile-auto");
            card.removeAttribute("data-profile-auto-done");
            if (card.classList.contains("dc-card")) card.classList.add("dc-card--themed");
            card.style.setProperty("--profile-theme-primary", primary || "");
            card.style.setProperty("--profile-theme-secondary", secondary || primary || "");
            card.style.setProperty("--profile-theme-surface-dark", surfDark || "");
            card.style.setProperty("--profile-theme-surface2-dark", surf2Dark || surfDark || "");
            card.style.setProperty("--profile-theme-surface-light", mixHex(primary, "#f2f3f5", 0.72));
            card.style.setProperty("--profile-theme-surface2-light", mixHex(secondary || primary, "#ebecef", 0.76));
        });
    }

    /** @param {string | null} roleColor */
    function clearThemeVars(roleColor) {
        document.querySelectorAll(/** @type {'div'} */ ("[data-cos-preview-name]")).forEach(function (el) {
            var role = el.getAttribute("data-role-dark")
                ? { dark: el.getAttribute("data-role-dark"), light: el.getAttribute("data-role-light") }
                : null;
            setNameVars(el, roleColor ? { dark: roleColor, light: roleColor } : role);
        });
        document.querySelectorAll(/** @type {'div'} */ ("[data-cos-preview-card]")).forEach(function (card) {
            card.classList.remove("dc-card--themed");
            [
                "--profile-theme-primary",
                "--profile-theme-secondary",
                "--profile-theme-surface-dark",
                "--profile-theme-surface2-dark",
                "--profile-theme-surface-light",
                "--profile-theme-surface2-light",
            ].forEach(function (k) {
                card.style.removeProperty(k);
            });
            card.setAttribute("data-profile-auto", card.getAttribute("data-auto-src") || "");
            if (window.FluteProfileLive) window.FluteProfileLive.auto(card);
        });
    }

    // Server response → authoritative theme.
    /**
     * @param {ServerTheme | null | undefined} theme
     * @param {NameColor | null | undefined} nameColor
     */
    function paintPreview(theme, nameColor) {
        if (!theme) {
            clearThemeVars(null);
            return;
        }
        applyThemeVars(
            theme.primary,
            theme.secondary,
            theme.surface && theme.surface.dark,
            (theme.surface2 && theme.surface2.dark) || (theme.surface && theme.surface.dark),
            nameColor || theme.name
        );
    }

    // Live drag preview → client-side approximation (ratios mirror ProfileColorService).
    /** @param {Element} root */
    function paintLive(root) {
        var p = readSlot(root, "primary");
        if (!isHex(p)) return;
        var s = readSlot(root, "secondary");
        if (!isHex(s)) s = p;
        // Light variant approximated by darkening toward the light-theme text colour.
        applyThemeVars(p, s, mixHex(p, "#141517", 0.62), mixHex(s, "#141517", 0.7), { dark: p, light: mixHex(p, "#1f2124", 0.35) });
    }

    /**
     * @param {Element | null} root
     * @param {boolean} custom
     */
    function markActive(root, custom) {
        if (!root) return;
        root.setAttribute("data-has-custom", custom ? "1" : "0");
        var def = root.querySelector("[data-cos-color-default]");
        var wrap = root.querySelector("[data-cos-color-custom-wrap]");
        if (def) {
            def.classList.toggle("is-active", !custom);
            def.setAttribute("aria-pressed", custom ? "false" : "true");
        }
        if (wrap) {
            wrap.classList.toggle("is-active", !!custom);
            wrap.querySelectorAll("[data-ui-color-picker]").forEach(function (picker) {
                picker.classList.toggle("is-active", !!custom);
            });
        }
    }

    /** @type {ReturnType<typeof setTimeout> | null} */
    var saveTimer = null;

    function cancelPendingSave() {
        if (!saveTimer) return;

        clearTimeout(saveTimer);
        saveTimer = null;
    }

    /** @param {Element} root */
    function debouncedSave(root) {
        cancelPendingSave();
        saveTimer = setTimeout(function () {
            saveTimer = null;
            save(root, false);
        }, 350);
    }

    /**
     * @param {Element | null} root
     * @param {boolean} remove
     */
    function save(root, remove) {
        if (!root) return;
        var form = new FormData();
        if (remove) {
            form.append("remove", "1");
        } else {
            var primary = readSlot(root, "primary");
            if (!isHex(primary)) return;
            form.append("color", primary);
            var secondary = readSlot(root, "secondary");
            if (isHex(secondary)) form.append("secondary", secondary);
        }
        form.append("_csrf_token", root.getAttribute("data-csrf") || "");
        var target = root;
        post(/** @type {string} */ (root.getAttribute("data-url")), form).then(function (data) {
            if (!data || !data.success) return;
            if (remove) {
                clearThemeVars(target.getAttribute("data-role-color"));
            } else {
                paintPreview(data.theme, data.variants);
            }
            markActive(target, !remove);
        });
    }

    // Picker may be portaled to body — walk from target, else find open cosmetics root.
    /** @param {Partial<Element> | null} el */
    function colorRootFrom(el) {
        var root = el && el.closest ? el.closest("[data-cos-color-root]") : null;
        if (root) return root;
        var pop = /** @type {FluteKitAnchored | null} */ (el && el.closest ? el.closest("[data-color-picker-popover]") : null);
        if (pop && pop._pickerRoot) {
            return pop._pickerRoot.closest
                ? pop._pickerRoot.closest("[data-cos-color-root]")
                : null;
        }
        return document.querySelector("[data-cos-color-root]");
    }

    // color.js fires only `input` while dragging: save on a trailing debounce, `change` saves at once.
    document.addEventListener("change", function (e) {
        var target = /** @type {Partial<Element>} */ (e.target);
        if (!target.matches || !target.matches("[data-color-native], [data-color-text]")) return;
        var root = colorRootFrom(target);
        if (!root) return;
        cancelPendingSave();
        paintLive(root);
        save(root, false);
    });

    document.addEventListener("input", function (e) {
        var target = /** @type {Partial<Element>} */ (e.target);
        if (!target.matches || !target.matches("[data-color-native], [data-color-text]")) return;
        var root = colorRootFrom(target);
        if (!root) return;
        paintLive(root);
        debouncedSave(root);
    });

    document.addEventListener("click", function (e) {
        var target = /** @type {Partial<Element>} */ (e.target);
        var def = target.closest && target.closest("[data-cos-color-default]");
        if (!def) return;
        var root = def.closest("[data-cos-color-root]");
        if (!root) return;
        e.preventDefault();
        cancelPendingSave();
        clearThemeVars(root.getAttribute("data-role-color") || null);
        save(root, true);
    });
})();

