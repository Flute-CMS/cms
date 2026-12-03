// @ts-check
window.FluteRichText = window.FluteRichText || {};

(function () {
    /** @type {Record<string, string>} */
    var Icons = {};
    var tpl = /** @type {HTMLTemplateElement | null} */ (document.getElementById('richtext-editor-icons'));

    if (tpl) {
        tpl.content.querySelectorAll('[data-icon]').forEach(function (el) {
            Icons[/** @type {string} */ (el.getAttribute('data-icon'))] = el.innerHTML;
        });
    }

    /** @type {FluteRtNs} */ (window.FluteRichText).Icons = Icons;

    /** @type {FluteRtNs} */ (window.FluteRichText).icon = function (name) {
        return Icons[name] || '';
    };
})();

(function () {
    var FRT = /** @type {FluteRtNs} */ (window.FluteRichText);
    /** @type {(() => void)[]} */
    var pending = [];
    var loading = false;

    // Gives up after 10 s: the next ensurePickr() call tries again, the waiting callbacks stay queued.
    /** @param {() => void} cb */
    function poll(cb) {
        var tries = 0;
        var iv = setInterval(function () {
            if (window.Pickr) { clearInterval(iv); cb(); }
            else if (++tries >= 200) { clearInterval(iv); loading = false; }
        }, 50);
    }

    FRT.ensurePickr = function (cb) {
        if (window.Pickr) return cb();
        pending.push(cb);
        if (loading) return;
        loading = true;
        var loader = window.AdminAssetLoader || /** @type {{ ThemeAssetLoader?: FluteRtAssetLoader }} */ (window).ThemeAssetLoader;
        var done = function () {
            loading = false;
            var cbs = pending;
            pending = [];
            cbs.forEach(function (c) { c(); });
        };
        if (loader && typeof loader.ensure === 'function') {
            loader.ensure('pickr', function () {
                if (window.Pickr) done();
                else poll(done);
            });
        } else {
            poll(done);
        }
    };

    /**
     * @param {FluteRtElement} picker
     * @param {FluteRtEditor} editor
     */
    FRT.bindColorPicker = function (picker, editor) {
        if (!picker || picker._rtBound) return;
        picker._rtBound = true;

        var mode = picker.dataset.colorMode === 'highlight' ? 'highlight' : 'color';
        var toggle = /** @type {HTMLElement} */ (picker.querySelector('.toolbar-color-toggle, .bubble-color-toggle'));
        var menu = /** @type {FluteRtElement} */ (picker.querySelector('.toolbar-color-menu, .bubble-color-menu'));
        var host = /** @type {HTMLElement} */ (menu && menu.querySelector('[data-pickr-host]'));
        var reset = menu && menu.querySelector('[data-color-reset]');
        if (!toggle || !menu || !host) return;

        /** @type {FluteRtPickr | null} */
        var pickrInstance = null;

        var applyColor = function (/** @type {string} */ hex) {
            if (mode === 'highlight') {
                editor.chain().focus().setHighlight({ color: hex }).run();
            } else {
                editor.chain().focus().setColor(hex).run();
            }
        };
        var resetColor = function () {
            if (mode === 'highlight') {
                editor.chain().focus().unsetHighlight().run();
            } else {
                editor.chain().focus().unsetColor().run();
            }
        };

        var initIfNeeded = function () {
            if (pickrInstance) return;
            FRT.ensurePickr(function () {
                var attrs = mode === 'highlight'
                    ? editor.getAttributes('highlight')
                    : editor.getAttributes('textStyle');
                var current = (attrs && attrs.color) || (mode === 'highlight' ? '#fef08a' : '#000000');
                pickrInstance = FRT.createPickr(host, current, applyColor);
            });
        };

        function placeColorMenu() {
            var r = toggle.getBoundingClientRect();
            var mw = menu.offsetWidth || 280;
            var mh = menu.offsetHeight || 320;
            var left = Math.min(Math.max(8, r.left), window.innerWidth - mw - 8);
            var top = r.bottom + 6;
            if (top + mh > window.innerHeight - 8 && r.top - mh - 6 > 8) {
                top = r.top - mh - 6;
            }
            menu.style.position = 'fixed';
            menu.style.zIndex = '1900';
            menu.style.left = Math.round(left) + 'px';
            menu.style.top = Math.round(top) + 'px';
            menu.style.right = 'auto';
            menu.style.bottom = 'auto';
            menu.style.margin = '0';
            menu.style.display = 'block';
        }

        function openColorMenu() {
            if (!menu._rtColorHome) {
                menu._rtColorHome = document.createComment('rt-color');
                if (menu.parentNode) {
                    menu.parentNode.insertBefore(menu._rtColorHome, menu);
                }
            }
            document.body.appendChild(menu);
            menu.classList.add('is-open');
            menu.hidden = false;
            placeColorMenu();
            requestAnimationFrame(placeColorMenu);
            picker._rtColorMenu = menu;
        }

        function closeColorMenu() {
            menu.classList.remove('is-open');
            menu.style.display = '';
            menu.hidden = true;
            if (menu._rtColorHome && menu._rtColorHome.parentNode) {
                menu._rtColorHome.parentNode.insertBefore(menu, menu._rtColorHome);
                menu._rtColorHome.parentNode.removeChild(menu._rtColorHome);
            }
            menu._rtColorHome = null;
            picker._rtColorMenu = null;
        }

        /** @param {FluteRtElement | null} p */
        FRT.closeColorMenu = function (p) {
            if (!p) return;
            p.classList.remove('is-open');
            var mm = p._rtColorMenu || /** @type {FluteRtElement | null} */ (p.querySelector('.toolbar-color-menu, .bubble-color-menu'));
            if (!mm) return;
            mm.classList.remove('is-open');
            mm.style.display = '';
            mm.hidden = true;
            if (mm._rtColorHome && mm._rtColorHome.parentNode) {
                mm._rtColorHome.parentNode.insertBefore(mm, mm._rtColorHome);
                mm._rtColorHome.parentNode.removeChild(mm._rtColorHome);
            }
            mm._rtColorHome = null;
            p._rtColorMenu = null;
        };

        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var scope = picker.closest('.tiptap-toolbar, .tiptap-bubble-menu') || document;
            scope.querySelectorAll('.toolbar-color-picker.is-open, .bubble-color-dropdown.is-open').forEach(function (p) {
                if (p !== picker) {
                    p.classList.remove('is-open');
                    if (FRT.closeColorMenu) FRT.closeColorMenu(p);
                }
            });
            scope.querySelectorAll('.bubble-heading-menu.is-open').forEach(function (m) { m.classList.remove('is-open'); });
            var willOpen = !picker.classList.contains('is-open');
            if (willOpen) {
                picker.classList.add('is-open');
                openColorMenu();
                initIfNeeded();
                if (pickrInstance) {
                    var attrs = mode === 'highlight'
                        ? editor.getAttributes('highlight')
                        : editor.getAttributes('textStyle');
                    var cur = attrs && attrs.color;
                    if (cur) {
                        try { pickrInstance.setColor(cur, true); } catch (_) {}
                    }
                }
            } else {
                picker.classList.remove('is-open');
                closeColorMenu();
            }
        });

        if (reset) {
            reset.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                resetColor();
                picker.classList.remove('is-open');
                closeColorMenu();
            });
        }

        // Prevent menu clicks from bubbling to outside-click handlers
        menu.addEventListener('mousedown', function (e) { e.stopPropagation(); });
    };

    FRT.createPickr = function (container, initialColor, onChange) {
        if (!window.Pickr || !container) return null;

        container.querySelectorAll('.pcr-app, .pickr-inline-trigger').forEach(function (el) { el.remove(); });
        container.classList.add('rt-pickr-container');

        var trigger = document.createElement('div');
        trigger.className = 'pickr-inline-trigger';
        container.appendChild(trigger);

        try {
            var pickr = /** @type {FluteRtPickrLib} */ (window.Pickr).create({
                el: trigger,
                theme: 'nano',
                container: container,
                default: initialColor || '#000000',
                inline: true,
                showAlways: true,
                useAsButton: false,
                comparison: false,
                lockOpacity: true,
                swatches: [
                    '#000000', '#434343', '#666666', '#999999', '#cccccc', '#ffffff',
                    '#980000', '#ff0000', '#ff9900', '#ffff00', '#00ff00', '#00ffff',
                    '#4a86e8', '#0000ff', '#9900ff', '#ff00ff',
                    '#e6b8af', '#f4cccc', '#fce5cd', '#fff2cc', '#d9ead3', '#cfe2f3',
                ],
                components: {
                    preview: false,
                    opacity: false,
                    hue: true,
                    interaction: {
                        input: false,
                        cancel: false,
                        clear: false,
                        save: false,
                    },
                },
            });

            /** @type {number | undefined} */
            var debounceTimer;
            pickr.on('change', function (color) {
                if (!color || typeof onChange !== 'function') return;
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(function () {
                    onChange(color.toHEXA().toString());
                }, 30);
            });

            return pickr;
        } catch (e) {
            console.error('Pickr init failed:', e);
            return null;
        }
    };
})();
