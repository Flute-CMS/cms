// @ts-check
/**
 * Admin field kit: pickers for the new-runtime form fields, so values are chosen, not typed.
 * Document-level delegation survives htmx swaps; no innerHTML (icon SVGs go through DOMParser).
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminFieldkit) {
        return;
    }

    // Shared with the public runtime — see Core/Template/Resources/js/flute-bridge.js.
    function csrf() {
        return /** @type {FluteBridge} */ (global.Flute).csrf();
    }

    /** @param {Element} input */
    function dispatchInputChange(input) {
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // Defined here: the product shell does not load the legacy input.js that holds togglePassword.
    if (typeof global.togglePassword !== 'function') {
        global.togglePassword = /** @param {Event} event */ function (event) {
            var button = event.currentTarget;
            if (!(button instanceof Element)) {
                return;
            }
            var input = button.previousElementSibling;
            if (!(input instanceof HTMLInputElement)) {
                return;
            }
            var iconEye = button.querySelector('.icon-eye');
            var iconEyeSlash = button.querySelector('.icon-eye-slash');
            var reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            if (iconEye instanceof HTMLElement) {
                iconEye.style.display = reveal ? 'none' : 'block';
            }
            if (iconEyeSlash instanceof HTMLElement) {
                iconEyeSlash.style.display = reveal ? 'block' : 'none';
            }
        };
    }

    /** @param {unknown} markup */
    function svgNode(markup) {
        try {
            var parsed = new global.DOMParser().parseFromString(String(markup), 'image/svg+xml');
            var root = parsed.documentElement;
            if (root && root.nodeName.toLowerCase() === 'svg') {
                return doc.importNode(root, true);
            }
        } catch (e) {
            /* fall through */
        }
        return null;
    }

    /**
     * @param {Element} host
     * @param {unknown} markup
     */
    function setSvg(host, markup) {
        host.replaceChildren();
        var node = svgNode(markup);
        if (node) {
            host.appendChild(node);
        }
    }

    var HEX_RE = /^#[0-9a-fA-F]{6}([0-9a-fA-F]{2})?$/;

    /**
     * @param {Element} box
     * @param {string} value
     */
    function applyColorValue(box, value) {
        var swatch = /** @type {HTMLElement|null} */ (box.querySelector('.color-inline-swatch'));
        var text = /** @type {HTMLInputElement|null} */ (box.querySelector('[data-flute-color-text]'));
        if (swatch) {
            swatch.style.setProperty('--swatch-color', value || 'transparent');
        }
        if (text && text.value !== value) {
            text.value = value;
            dispatchInputChange(text);
        }
    }

    doc.addEventListener('click', function (e) {
        var hit = /** @type {Element|null} */ (e.target);
        var preset = hit && hit.closest && hit.closest('[data-flute-color-preset]');
        if (preset) {
            var box = preset.closest('[data-flute-color]');
            if (box) {
                applyColorValue(box, preset.getAttribute('data-flute-color-preset') || '');
            }
        }
    });

    doc.addEventListener('input', function (e) {
        var t = /** @type {HTMLInputElement|null} */ (e.target);
        if (!t || !t.hasAttribute || !t.hasAttribute('data-flute-color-text')) {
            return;
        }
        var box = t.closest('[data-flute-color]');
        var swatch = /** @type {HTMLElement|null} */ (box && box.querySelector('.color-inline-swatch'));
        if (swatch && HEX_RE.test(t.value.trim())) {
            swatch.style.setProperty('--swatch-color', t.value.trim());
        }
    });

    // Nothing else boots the inline Pickr enhancer in the product shell: boot it on load and on every htmx settle.
    /** @param {ParentNode} [root] */
    function enhanceColorPickers(root) {
        if (typeof global.initColorPickers === 'function') {
            try {
                global.initColorPickers(root || doc);
            } catch (e) {
                /* enhancer failure must not break the page */
            }
        }
    }

    function bootColorPickers() {
        // color-picker.js loads after this script — poll briefly until its
        // global initializer appears, then enhance the initial document.
        var tries = 0;
        (function tryInit() {
            if (typeof global.initColorPickers === 'function') {
                enhanceColorPickers(doc);
                return;
            }
            if (tries++ < 25) {
                setTimeout(tryInit, 150);
            }
        })();
        doc.body.addEventListener('htmx:afterSettle', function (evt) {
            var detail = /** @type {CustomEvent} */ (evt).detail;
            var target = detail && detail.target ? detail.target : null;
            if (target) {
                enhanceColorPickers(target);
            }
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', bootColorPickers, { once: true });
    } else {
        bootColorPickers();
    }

    /**
     * Opens the shared icon picker; resolves `{ path, svg, label }` (path '' when removed), or null when dismissed.
     */
    /** @param {Record<string, unknown>} [options] */
    function pickIcon(options) {
        if (!global.FluteIconPicker) {
            return Promise.resolve(null);
        }
        return global.FluteIconPicker.pick(options || {});
    }

    /**
     * @param {Element} box
     * @param {{ path: string, svg: string, label?: string }|null} icon
     */
    function setIconField(box, icon) {
        var input = /** @type {HTMLInputElement|null} */ (box.querySelector('[data-flute-icon-value]'));
        var preview = box.querySelector('[data-flute-icon-preview]');
        var nameEl = box.querySelector('[data-flute-icon-name]');
        var clearBtn = /** @type {HTMLElement|null} */ (box.querySelector('[data-flute-icon-clear]'));
        const filled = !!(icon && icon.path);

        if (input) {
            input.value = filled ? icon.path : '';
            dispatchInputChange(input);
        }
        if (preview && filled) {
            setSvg(preview, icon.svg);
        } else if (preview) {
            var tpl = box.querySelector('template[data-flute-icon-empty]');
            preview.replaceChildren();
            if (tpl instanceof HTMLTemplateElement) {
                preview.appendChild(tpl.content.cloneNode(true));
            }
        }
        if (nameEl) {
            // The pack's own icon names are English: the field says what a click does instead.
            nameEl.textContent = (filled ? box.getAttribute('data-icon-replace') : box.getAttribute('data-icon-title')) || '';
            if (filled) {
                nameEl.setAttribute('title', icon.path);
            } else {
                nameEl.removeAttribute('title');
            }
        }
        if (clearBtn) {
            clearBtn.hidden = !filled;
        }
        box.classList.toggle('is-filled', filled);
    }

    /** @param {Element|null} box */
    function openIconField(box) {
        if (!box) {
            return;
        }
        var input = /** @type {HTMLInputElement|null} */ (box.querySelector('[data-flute-icon-value]'));

        pickIcon({
            package: box.getAttribute('data-icon-package') || 'sl',
            style: box.getAttribute('data-icon-style') || '',
            current: input ? input.value : '',
            title: box.getAttribute('data-icon-title') || '',
        }).then(function (icon) {
            if (icon) {
                setIconField(box, icon);
            }
        });
    }

    doc.addEventListener('click', function (e) {
        var hit = /** @type {Element|null} */ (e.target);
        var t = hit && hit.closest && hit.closest('[data-flute-icon-open]');
        if (t) {
            e.preventDefault();
            openIconField(t.closest('[data-flute-icon]'));
            return;
        }
        var clear = hit && hit.closest && hit.closest('[data-flute-icon-clear]');
        var box = clear && clear.closest('[data-flute-icon]');
        if (box) {
            setIconField(box, null);
        }
    });

    /**
     * Opens the shared media library; resolves the chosen item, or null when dismissed.
     */
    /** @param {{ accept?: string, current?: string, title?: string, aspect?: string }} [options] */
    function pickMedia(options) {
        var opts = options || {};
        if (!global.FluteMediaLibrary) {
            return Promise.resolve(null);
        }
        return global.FluteMediaLibrary.pick({ accept: opts.accept, current: opts.current, title: opts.title, aspect: opts.aspect });
    }

    /**
     * @param {Element} box
     * @param {{ path?: string, url: string, thumb?: string, name?: string }|null} item
     */
    function syncMediaField(box, item) {
        var input = /** @type {HTMLInputElement|null} */ (box.querySelector('[data-flute-media-value]'));
        var preview = box.querySelector('[data-flute-media-preview]');
        var clearBtn = /** @type {HTMLElement|null} */ (box.querySelector('[data-flute-media-clear]'));
        var name = box.querySelector('[data-flute-media-name]');
        var pickLabel = box.querySelector('[data-flute-media-pick-label]');
        const filled = !!item;

        if (input) {
            input.value = filled ? item.path || item.url : '';
            dispatchInputChange(input);
        }
        if (preview) {
            preview.replaceChildren();
            if (filled) {
                var img = doc.createElement('img');
                img.src = item.thumb || item.url;
                img.alt = '';
                preview.appendChild(img);
            } else {
                var tpl = doc.querySelector('template[data-flute-media-icon="image"]');
                if (tpl instanceof HTMLTemplateElement) {
                    preview.appendChild(tpl.content.cloneNode(true));
                }
            }
        }
        if (name) {
            name.textContent = filled
                ? item.name || /** @type {string} */ (String(item.path || item.url).split('/').pop())
                : box.getAttribute('data-i18n-none') || '—';
        }
        if (pickLabel) {
            pickLabel.textContent = filled
                ? box.getAttribute('data-i18n-replace') || box.getAttribute('data-i18n-choose') || ''
                : box.getAttribute('data-i18n-choose') || '';
        }
        if (clearBtn) {
            clearBtn.hidden = !filled;
        }
        box.classList.toggle('flute-media--filled', filled);
    }

    /** @param {Element|null} box */
    function openMediaField(box) {
        if (!box) {
            return;
        }
        var input = /** @type {HTMLInputElement|null} */ (box.querySelector('[data-flute-media-value]'));

        pickMedia({
            accept: box.getAttribute('data-media-accept') || undefined,
            current: input ? input.value : '',
            title: box.getAttribute('data-media-title') || '',
            aspect: box.getAttribute('data-media-aspect') || undefined,
        }).then(function (item) {
            if (!item) {
                return;
            }
            syncMediaField(box, item);
        });
    }

    doc.addEventListener('click', function (e) {
        var hit = /** @type {Element|null} */ (e.target);
        var t = hit && hit.closest && hit.closest('[data-flute-media-open]');
        if (t) {
            e.preventDefault();
            openMediaField(t.closest('[data-flute-media]'));
            return;
        }
        var clear = hit && hit.closest && hit.closest('[data-flute-media-clear]');
        if (clear) {
            var box = clear.closest('[data-flute-media]');
            if (box) {
                syncMediaField(box, null);
            }
        }
    });

    global.FluteAdminFieldkit = {
        __version: 3,
        pickIcon: pickIcon,
        pickMedia: pickMedia,
    };
})(window);
