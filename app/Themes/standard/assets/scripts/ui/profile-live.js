// @ts-check

/**
 * Live profile appearance: [data-profile-auto="<image url>"] gets --profile-theme-* from the image's two dominant colours
 * (empty url = the theme accent), mirroring ProfileColorService::theme(). The `user-change` HX-Trigger is re-sent as
 * `flute:profile-updated` and patches [data-avatar-user], [data-user-name], [data-profile-theme-user], .pf-layer[data-pf-user].
 */
(function () {
    'use strict';

    var CACHE_PREFIX = 'flute:auto-color:';

    /**
     * @typedef {{ primary: string, secondary: string, surface: { dark: string, light: string }, surface2: { dark: string, light: string } }} ProfileTheme
     * @typedef {[string, string | null]} ProfileColors
     * @typedef {{
     *   id?: string | number | null, avatar?: string, frame?: string | null, name?: string, nickStyle?: string | null,
     *   profileFrame?: string | null, themeStyle?: string | null, autoSource?: string | null, effect?: unknown,
     *   effectFx?: string | null, bannerUrl?: string | null, nameColor?: { dark: string, light: string } | null,
     * }} ProfilePatch
     */

    /**
     * @param {unknown} hex
     * @returns {number[] | null}
     */
    function hexToRgb(hex) {
        var h = String(hex || '').replace('#', '');
        if (h.length === 3) h = h.replace(/./g, '$&$&');
        if (!/^[0-9a-f]{6}$/i.test(h)) return null;
        return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
    }

    /** @param {number[]} rgb */
    function rgbToHex(rgb) {
        return '#' + rgb.map(function (c) { return ('0' + Math.round(Math.max(0, Math.min(255, c))).toString(16)).slice(-2); }).join('');
    }

    /**
     * @param {string} from
     * @param {string} to
     * @param {number} amount
     */
    function mix(from, to, amount) {
        var a = hexToRgb(from), b = hexToRgb(to);
        if (!a || !b) return from;
        var target = b;
        return rgbToHex(a.map(function (c, i) { return c * (1 - amount) + target[i] * amount; }));
    }

    /** @param {number[]} rgb */
    function rgbToHsl(rgb) {
        var r = rgb[0] / 255, g = rgb[1] / 255, b = rgb[2] / 255;
        var max = Math.max(r, g, b), min = Math.min(r, g, b), l = (max + min) / 2, h = 0, s = 0;
        if (max !== min) {
            var d = max - min;
            s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
            h = max === r ? (g - b) / d + (g < b ? 6 : 0) : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
            h *= 60;
        }
        return [h, s * 100, l * 100];
    }

    /**
     * Darker, slightly desaturated companion hue (ProfileColorService::deriveSecondary).
     * @param {string} hex
     */
    function deriveSecondary(hex) {
        var rgb = hexToRgb(hex);
        if (!rgb) return hex;
        var hsl = rgbToHsl(rgb);
        var s = Math.max(8, hsl[1] * 0.72) / 100, l = Math.max(12, Math.min(42, hsl[2] * 0.55)) / 100;
        var c = (1 - Math.abs(2 * l - 1)) * s, x = c * (1 - Math.abs(((hsl[0] / 60) % 2) - 1)), m = l - c / 2;
        var seg = Math.floor(hsl[0] / 60) % 6;
        var parts = [[c, x, 0], [x, c, 0], [0, c, x], [0, x, c], [x, 0, c], [c, 0, x]][seg];
        return rgbToHex(parts.map(function (v) { return (v + m) * 255; }));
    }

    /**
     * Same shape and ratios as ProfileColorService::theme().
     * @param {string} primary
     * @param {string | null} [secondary]
     * @returns {ProfileTheme}
     */
    function theme(primary, secondary) {
        var sec = secondary || deriveSecondary(primary);
        return {
            primary: primary,
            secondary: sec,
            surface: { dark: mix(primary, '#141517', 0.62), light: mix(primary, '#f2f3f5', 0.72) },
            surface2: { dark: mix(sec, '#141517', 0.70), light: mix(sec, '#ebecef', 0.76) },
        };
    }

    /**
     * @param {HTMLElement} el
     * @param {ProfileTheme} t
     */
    function applyTheme(el, t) {
        el.style.setProperty('--profile-theme-primary', t.primary);
        el.style.setProperty('--profile-theme-secondary', t.secondary);
        el.style.setProperty('--profile-theme-surface-dark', t.surface.dark);
        el.style.setProperty('--profile-theme-surface-light', t.surface.light);
        el.style.setProperty('--profile-theme-surface2-dark', t.surface2.dark);
        el.style.setProperty('--profile-theme-surface2-light', t.surface2.light);
        if (el.classList.contains('dc-card')) el.classList.add('dc-card--themed');
    }

    /**
     * Two dominant, reasonably saturated colours of an image (null if unreadable).
     * @param {string} url
     * @returns {Promise<ProfileColors | null>}
     */
    function dominant(url) {
        return new Promise(function (resolve) {
            var img = new Image();
            img.crossOrigin = 'anonymous';
            img.decoding = 'async';
            img.onload = function () {
                try {
                    var size = 32, canvas = document.createElement('canvas');
                    canvas.width = size;
                    canvas.height = size;
                    var ctx = canvas.getContext('2d', { willReadFrequently: true });
                    if (!ctx) return resolve(null);
                    ctx.drawImage(img, 0, 0, size, size);
                    /** @typedef {{ n: number, r: number, g: number, b: number, h: number, s: number }} ColorBucket */
                    /** @type {Record<string, ColorBucket>} */
                    var buckets = {};
                    var data = ctx.getImageData(0, 0, size, size).data;
                    for (var i = 0; i < data.length; i += 4) {
                        if (data[i + 3] < 128) continue;
                        var hsl = rgbToHsl([data[i], data[i + 1], data[i + 2]]);
                        if (hsl[2] < 12 || hsl[2] > 92) continue;
                        var key = Math.round(hsl[0] / 20) + ':' + Math.round(hsl[1] / 25);
                        var b = buckets[key] || (buckets[key] = { n: 0, r: 0, g: 0, b: 0, h: hsl[0], s: hsl[1] });
                        b.n++; b.r += data[i]; b.g += data[i + 1]; b.b += data[i + 2];
                    }
                    var ranked = Object.keys(buckets).map(function (k) { return buckets[k]; })
                        .sort(function (a, b) { return b.n * (0.35 + b.s / 100) - a.n * (0.35 + a.s / 100); });
                    if (!ranked.length) return resolve(null);
                    var toHex = function (/** @type {ColorBucket} */ b) { return rgbToHex([b.r / b.n, b.g / b.n, b.b / b.n]); };
                    var first = ranked[0];
                    var second = ranked.find(function (b) { return Math.min(Math.abs(b.h - first.h), 360 - Math.abs(b.h - first.h)) > 30; });
                    resolve([toHex(first), second ? toHex(second) : null]);
                } catch (e) {
                    resolve(null); // tainted canvas (cross-origin image without CORS)
                }
            };
            img.onerror = function () { resolve(null); };
            img.src = url;
        });
    }

    /**
     * @param {string} url
     * @returns {ProfileColors | null}
     */
    function readCache(url) {
        try { var v = localStorage.getItem(CACHE_PREFIX + url); return v ? JSON.parse(v) : null; } catch (e) { return null; }
    }

    /**
     * @param {string} url
     * @param {ProfileColors} value
     */
    function writeCache(url, value) {
        try { localStorage.setItem(CACHE_PREFIX + url, JSON.stringify(value)); } catch (e) { /* storage unavailable */ }
    }

    function accentTheme() {
        var accent = getComputedStyle(document.documentElement).getPropertyValue('--accent').trim();
        return hexToRgb(accent) ? theme(accent, null) : null;
    }

    /** @param {Element} el */
    function auto(el) {
        if (!(el instanceof HTMLElement)) return;
        var url = el.getAttribute('data-profile-auto') || '';
        el.setAttribute('data-profile-auto-done', url);
        if (!url) {
            var t = accentTheme();
            if (t) applyTheme(el, t);
            return;
        }
        var cached = readCache(url);
        if (cached) return applyTheme(el, theme(cached[0], cached[1]));
        dominant(url).then(function (colors) {
            // The element may have been re-pointed (new banner) or left auto mode meanwhile.
            if (el.getAttribute('data-profile-auto') !== url) return;
            if (!colors) {
                var t2 = accentTheme();
                if (t2) applyTheme(el, t2);
                return;
            }
            writeCache(url, colors);
            applyTheme(el, theme(colors[0], colors[1]));
        });
    }

    /** @param {ParentNode} root */
    function autoAll(root) {
        root.querySelectorAll('[data-profile-auto]').forEach(function (el) {
            if (el.getAttribute('data-profile-auto-done') !== el.getAttribute('data-profile-auto')) auto(el);
        });
    }

    /** @param {string | null | undefined} style */
    function parseStyle(style) {
        /** @type {Record<string, string>} */
        var out = {};
        String(style || '').split(';').forEach(function (part) {
            var i = part.indexOf(':');
            if (i > 0) out[part.slice(0, i).trim()] = part.slice(i + 1).trim();
        });
        return out;
    }

    /**
     * @param {Element} avatar
     * @param {string | null | undefined} frame
     */
    function setFrame(avatar, frame) {
        var layer = /** @type {HTMLImageElement | null} */ (avatar.querySelector('.flute-avatar__frame'));
        if (!frame) { if (layer) layer.remove(); return; }
        if (!layer) {
            layer = document.createElement('img');
            layer.className = 'flute-avatar__frame';
            layer.alt = '';
            layer.setAttribute('aria-hidden', 'true');
            avatar.appendChild(layer);
        }
        layer.setAttribute('src', frame);
    }

    /**
     * Patch every stable hook on the page for one user.
     * @param {ProfilePatch} d
     */
    function patch(d) {
        if (!d || d.id === undefined || d.id === null) return;
        var id = String(d.id);
        /** @param {string} sel */
        var q = function (sel) { return /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll(sel.replace(/ID/g, id.replace(/"/g, '')))); };

        if (d.avatar) {
            q('[data-avatar-user="ID"] .flute-avatar__img, img[data-avatar-user="ID"]').forEach(function (img) { img.setAttribute('src', /** @type {string} */ (d.avatar)); });
        }
        if ('frame' in d) q('.flute-avatar[data-avatar-user="ID"]').forEach(function (a) { setFrame(a, d.frame); });
        // Rendered names nest the text in .user-name__text (UserNameRenderer); keep that span and its classes.
        var nameTarget = function (/** @type {Element} */ el) { return el.querySelector('.user-name__text, .user-name__link') || el; };
        if (d.name) q('[data-user-name="ID"]').forEach(function (el) { nameTarget(el).textContent = /** @type {string} */ (d.name); });
        if ('nickStyle' in d) {
            q('[data-user-name="ID"]').forEach(function (el) {
                var t = nameTarget(el);
                Array.from(t.classList).forEach(function (c) { if (c.indexOf('nick-style') === 0) t.classList.remove(c); });
                String(d.nickStyle || '').split(/\s+/).forEach(function (c) { if (c) t.classList.add(c); });
            });
        }
        if ('profileFrame' in d) {
            q('.pf-layer[data-pf-user="ID"]').forEach(function (el) {
                var layer = /** @type {HTMLElement} */ (el);
                if (d.profileFrame) layer.style.setProperty('--pf-img', 'url("' + String(d.profileFrame).replace(/["\\\n]/g, '') + '")');
                else layer.style.removeProperty('--pf-img');
                layer.hidden = !d.profileFrame;
            });
        }

        if ('themeStyle' in d) {
            var vars = parseStyle(d.themeStyle);
            q('[data-profile-theme-user="ID"]').forEach(function (el) {
                ['primary', 'secondary', 'name-dark', 'name-light', 'surface-dark', 'surface-light', 'surface2-dark', 'surface2-light']
                    .forEach(function (k) { el.style.removeProperty('--profile-theme-' + k); });
                if (d.themeStyle) {
                    el.removeAttribute('data-profile-auto');
                    el.removeAttribute('data-profile-auto-done');
                    Object.keys(vars).forEach(function (k) { el.style.setProperty(k, vars[k]); });
                    if (el.classList.contains('dc-card')) el.classList.add('dc-card--themed');
                } else if (!el.hasAttribute('data-profile-plain')) {
                    // [data-profile-plain]: no auto tint, the card falls back to the neutral surface.
                    el.setAttribute('data-profile-auto', d.autoSource || '');
                    auto(el);
                }
            });
        }

        if ('autoSource' in d) {
            q('[data-profile-theme-user="ID"]').forEach(function (el) {
                el.setAttribute('data-auto-src', d.autoSource || '');
                if (!el.hasAttribute('data-profile-auto')) return;
                el.setAttribute('data-profile-auto', d.autoSource || '');
                auto(el);
            });
        }

        q('.profile-card[data-profile-theme-user="ID"]').forEach(function (card) {
            if ('effect' in d) {
                // Layered overlay (ui/profile-fx.js); an unrelated user-change must not replay it.
                var spec = d.effect ? String(d.effectFx || '') : '';
                var fx = card.querySelector(':scope > .profile-card__effect');
                if (window.FluteFx && (fx ? fx.getAttribute('data-pfx') : '') !== spec) {
                    window.FluteFx.set(card, 'profile-card__effect', spec);
                }
                card.classList.toggle('profile-card--effect', !!d.effect);
            }
            if ('bannerUrl' in d) {
                var banner = card.querySelector('[data-profile-banner]');
                if (banner) {
                    var img = banner.querySelector('img');
                    if (!d.bannerUrl) {
                        if (img) img.remove();
                    } else {
                        if (!img) { img = document.createElement('img'); img.alt = ''; banner.appendChild(img); }
                        img.setAttribute('src', d.bannerUrl);
                    }
                }
            }
        });

        const nameColor = d.nameColor;
        if (nameColor) {
            q('[data-user-name="ID"]').forEach(function (el) {
                el.style.setProperty('--dc-name-dark', nameColor.dark);
                el.style.setProperty('--dc-name-light', nameColor.light);
            });
        }
    }

    /**
     * Forward a fetch() response's HX-Trigger events the way htmx/flute-ui do.
     * @param {Response} response
     */
    function forward(response) {
        var header = response && response.headers && response.headers.get('HX-Trigger');
        if (!header) return;
        try {
            var parsed = JSON.parse(header);
            Object.keys(parsed).forEach(function (name) {
                document.body.dispatchEvent(new CustomEvent(name, { detail: parsed[name], bubbles: true }));
            });
        } catch (e) { /* not JSON: a bare event name htmx would fire; nothing to patch */ }
    }

    document.addEventListener('user-change', function (e) {
        var detail = /** @type {CustomEvent} */ (e).detail;
        if (!detail || typeof detail !== 'object') return;
        patch(detail);
        document.dispatchEvent(new CustomEvent('flute:profile-updated', { detail: detail }));
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { autoAll(document); });
    } else {
        autoAll(document);
    }
    document.addEventListener('htmx:afterSettle', function (e) {
        if (e.target instanceof Element) autoAll(e.target.parentElement || e.target);
    });

    window.FluteProfileLive = { theme: theme, applyTheme: applyTheme, auto: auto, autoAll: autoAll, patch: patch, forward: forward, mix: mix };
})();
