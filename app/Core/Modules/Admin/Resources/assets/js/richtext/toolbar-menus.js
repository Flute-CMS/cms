// @ts-check
window.FluteRichText = window.FluteRichText || {};

/** Overflow, dropdown and colour menus of the toolbar. Copied onto ToolbarBuilder by toolbar.js. */
/** @type {FluteRtNs} */ (window.FluteRichText).ToolbarMenusMixin = class {
    /**
     * @this {FluteRtAdminToolbar}
     * @param {FluteRtToolbarGroup} config
     * @param {string} editorId
     */
    _overflow(config, editorId) {
        const box = document.createElement('div');
        box.className = 'toolbar-overflow';

        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'toolbar-overflow-toggle';
        toggle.setAttribute('aria-haspopup', 'menu');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', config.label || '');
        toggle.setAttribute('data-tooltip', config.label || '');
        toggle.setAttribute('data-tooltip-placement', 'top');
        toggle.setAttribute('tabindex', '-1');
        toggle.innerHTML = this.Icons.more || '';
        box.appendChild(toggle);

        const panel = document.createElement('div');
        panel.className = 'toolbar-overflow__panel';
        panel.setAttribute('role', 'menu');
        panel.hidden = true;

        const label = (/** @type {string} */ name) => {
            const span = document.createElement('span');
            span.className = 'toolbar-overflow__label';
            span.textContent = this._title(name).replace(/ \(.*\)$/, '');
            return span;
        };

        (config.rows || []).forEach((row) => {
            if (typeof row === 'string') {
                const btn = this._btn(row);
                btn.classList.add('toolbar-overflow__item');
                btn.removeAttribute('data-tooltip');
                btn.setAttribute('role', 'menuitem');
                btn.appendChild(label(row));
                panel.appendChild(btn);
                return;
            }
            if (row.type === 'color') {
                const picker = this._colorPicker(row, editorId);
                picker.classList.add('toolbar-overflow__color');
                const colorToggle = /** @type {HTMLElement} */ (picker.querySelector('.toolbar-color-toggle'));
                colorToggle.removeAttribute('data-tooltip');
                const text = document.createElement('span');
                text.className = 'toolbar-overflow__label';
                text.textContent = row.label || '';
                colorToggle.insertBefore(text, colorToggle.querySelector('.toolbar-color-caret'));
                panel.appendChild(picker);
                return;
            }
            const icons = document.createElement('div');
            icons.className = 'toolbar-overflow__icons';
            (row.items || []).forEach((name) => icons.appendChild(this._btn(/** @type {string} */ (name))));
            panel.appendChild(icons);
        });

        box.appendChild(panel);
        return box;
    }

    /** @param {FluteRtElement} toolbarEl */
    bindOverflow(toolbarEl) {
        const box = /** @type {FluteRtElement | null} */ (toolbarEl.querySelector('.toolbar-overflow'));
        if (!box || box._rtBound) return;
        box._rtBound = true;
        const signal = toolbarEl._rtAc ? toolbarEl._rtAc.signal : undefined;
        const toggle = /** @type {HTMLElement} */ (box.querySelector('.toolbar-overflow-toggle'));
        const panel = /** @type {HTMLElement} */ (box.querySelector('.toolbar-overflow__panel'));
        const host = box;

        const setOpen = (/** @type {boolean} */ open) => {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.classList.toggle('is-active', open);
            if (!open) {
                panel.querySelectorAll('.toolbar-color-picker.is-open').forEach((p) => {
                    p.classList.remove('is-open');
                    const RT = /** @type {FluteRtNs} */ (window.FluteRichText);
                    if (RT.closeColorMenu) RT.closeColorMenu(p);
                });
            }
        };

        toggle.addEventListener('mousedown', (e) => e.preventDefault());
        toggle.addEventListener('click', (e) => {
            e.preventDefault();
            setOpen(!!panel.hidden);
        });
        panel.addEventListener('mousedown', (e) => {
            if (!/** @type {Element} */ (e.target).closest('input')) e.preventDefault();
        });
        panel.addEventListener('click', (e) => {
            const btn = /** @type {Element} */ (e.target).closest('button[data-action]');
            if (btn && panel.contains(btn)) setTimeout(() => setOpen(false), 0);
        });
        document.addEventListener('mousedown', (e) => {
            const target = /** @type {Element} */ (e.target);
            if (panel.hidden || host.contains(target)) return;
            // Colour menus are portalled to <body> while open.
            if (target.closest('.toolbar-color-menu, .pcr-app')) return;
            setOpen(false);
        }, { signal });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !panel.hidden) setOpen(false);
        }, { signal });
    }

    /**
     * @this {FluteRtAdminToolbar}
     * @param {FluteRtToolbarGroup} config
     * @param {string} editorId
     */
    _dropdown(config, editorId) {
        const id = editorId + '-' + config.group;
        const container = document.createElement('div');
        container.className = 'toolbar-dropdown';
        container.dataset.rtDd = id;

        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'toolbar-dropdown-toggle';
        // Native richtext dropdowns (not legacy data-dropdown — shell may lack script.js)
        toggle.setAttribute('data-rt-dd-toggle', id);
        toggle.setAttribute('data-tooltip', config.label || '');
        toggle.setAttribute('data-tooltip-placement', 'top');
        toggle.setAttribute('tabindex', '-1');
        toggle.setAttribute('aria-haspopup', 'menu');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.innerHTML =
            (this.Icons[config.icon || ''] || '') +
            '<span class="toolbar-dropdown-chevron">' +
            this.Icons['chevron-down'] +
            '</span>';
        container.appendChild(toggle);

        const menu = document.createElement('div');
        menu.setAttribute('data-rt-dd-menu', id);
        menu.className = 'toolbar-dropdown-menu';
        menu.setAttribute('role', 'menu');
        menu.hidden = true;

        /** @type {FluteRtToolbarOption[]} */ (config.items || []).forEach((opt) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.dataset.action = opt.name;
            item.className = 'toolbar-dropdown-item';
            item.setAttribute('role', 'menuitem');
            item.setAttribute('tabindex', '-1');
            const iconHtml = this.Icons[opt.name] || '';
            item.innerHTML = iconHtml ? '<span class="dropdown-item-icon">' + iconHtml + '</span>' : '';
            const label = document.createElement('span');
            label.className = 'dropdown-item-label';
            label.textContent = opt.label;
            item.appendChild(label);
            menu.appendChild(item);
        });

        container.appendChild(menu);
        return container;
    }

    /**
     * Native toolbar dropdowns: portal menu to body, fixed under toggle.
     * Independent of admin script.js / data-dropdown (missing in product shell).
     * @this {FluteRtAdminToolbar}
     * @param {FluteRtElement} toolbarEl
     * @param {FluteRtEditor} editor
     * @param {FluteRtActionContext} ctx
     */
    bindDropdowns(toolbarEl, editor, ctx) {
        var signal = toolbarEl._rtAc ? toolbarEl._rtAc.signal : undefined;
        var self = this;
        if (!toolbarEl || toolbarEl._rtDdBound) return;
        toolbarEl._rtDdBound = true;

        /** @type {FluteRtElement | null} */
        var openMenu = null;
        /** @type {HTMLElement | null} */
        var openToggle = null;

        /** @param {HTMLElement} toggle @param {HTMLElement} menu */
        function place(toggle, menu) {
            var r = toggle.getBoundingClientRect();
            var mw = Math.max(menu.offsetWidth || 160, 160);
            var mh = menu.offsetHeight || 200;
            var left = Math.min(Math.max(8, r.left), window.innerWidth - mw - 8);
            var top = r.bottom + 6;
            if (top + mh > window.innerHeight - 8 && r.top - mh - 6 > 8) {
                top = r.top - mh - 6;
            }
            menu.style.position = 'fixed';
            menu.style.zIndex = '1900';
            menu.style.left = Math.round(left) + 'px';
            menu.style.top = Math.round(top) + 'px';
            menu.style.minWidth = Math.max(160, Math.round(r.width)) + 'px';
            menu.style.right = 'auto';
            menu.style.bottom = 'auto';
            menu.style.margin = '0';
        }

        function close() {
            var menu = openMenu;
            if (!menu) return;
            menu.hidden = true;
            menu.classList.remove('is-open');
            var home = menu._rtDdHome;
            if (home && home.parentNode) {
                home.parentNode.insertBefore(
                    menu,
                    home,
                );
                home.parentNode.removeChild(home);
            }
            menu._rtDdHome = null;
            if (openToggle) openToggle.setAttribute('aria-expanded', 'false');
            openMenu = null;
            openToggle = null;
        }

        /** @param {HTMLElement} toggle @param {FluteRtElement} menu */
        function open(toggle, menu) {
            close();
            // Portal to body so overflow:hidden on .tiptap-editor cannot clip it
            if (!menu._rtDdHome) {
                var home = document.createComment('rt-dd');
                menu._rtDdHome = home;
                if (menu.parentNode) {
                    menu.parentNode.insertBefore(home, menu);
                }
            }
            document.body.appendChild(menu);
            menu.hidden = false;
            menu.classList.add('is-open');
            toggle.setAttribute('aria-expanded', 'true');
            place(toggle, menu);
            requestAnimationFrame(function () {
                place(toggle, menu);
            });
            openMenu = menu;
            openToggle = toggle;
        }

        /** @param {MouseEvent} e */
        function onClick(e) {
            var target = /** @type {Element} */ (e.target);
            var toggle = /** @type {HTMLElement | null} */ (target.closest('[data-rt-dd-toggle]'));
            if (toggle && toolbarEl.contains(toggle)) {
                e.preventDefault();
                e.stopPropagation();
                var id = toggle.getAttribute('data-rt-dd-toggle');
                var menu = /** @type {FluteRtElement | null} */ (
                    toolbarEl.querySelector('[data-rt-dd-menu="' + id + '"]') ||
                    document.querySelector('[data-rt-dd-menu="' + id + '"]'));
                if (!menu) return;
                if (openMenu === menu) {
                    close();
                    return;
                }
                toolbarEl
                    .querySelectorAll('.toolbar-color-picker.is-open')
                    .forEach(function (p) {
                        p.classList.remove('is-open');
                    });
                open(toggle, menu);
                return;
            }

            var item = /** @type {HTMLElement | null} */ (target.closest('.toolbar-dropdown-item[data-action]'));
            if (item && (openMenu === item.closest('.toolbar-dropdown-menu') || (openMenu && openMenu.contains(item)))) {
                e.preventDefault();
                e.stopPropagation();
                var action = item.dataset.action;
                close();
                self.execAction(editor, action, ctx);
                setTimeout(function () {
                    self.updateState(editor, toolbarEl);
                }, 10);
            }
        }
        toolbarEl.addEventListener('click', onClick);
        // Open menus live under <body>, outside the toolbar: their item clicks need their own listener.
        toolbarEl.querySelectorAll('.toolbar-dropdown-menu').forEach(function (menu) {
            menu.addEventListener('click', /** @type {EventListener} */ (onClick));
        });

        // Keys while a menu is open: Esc closes it (not the modal under it) and
        // returns focus to the toggle; ↑↓ Home End walk the items.
        document.addEventListener(
            'keydown',
            function (e) {
                var menu = openMenu;
                if (!menu) return;
                var toggle = openToggle;
                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    close();
                    if (toggle) toggle.focus({ preventScroll: true });
                    return;
                }
                if (e.key === 'Tab') {
                    close();
                    return;
                }
                /** @type {HTMLElement[]} */
                var items = Array.prototype.slice.call(
                    menu.querySelectorAll('.toolbar-dropdown-item:not([disabled])'),
                );
                if (!items.length) return;
                var at = items.indexOf(/** @type {HTMLElement} */ (document.activeElement));
                var next = -1;
                if (e.key === 'ArrowDown') next = at < 0 ? 0 : Math.min(items.length - 1, at + 1);
                else if (e.key === 'ArrowUp') next = at < 0 ? items.length - 1 : Math.max(0, at - 1);
                else if (e.key === 'Home') next = 0;
                else if (e.key === 'End') next = items.length - 1;
                if (next < 0) return;
                e.preventDefault();
                items[next].focus({ preventScroll: true });
            },
            { capture: true, signal: signal },
        );

        document.addEventListener('mousedown', function (e) {
            if (!openMenu) return;
            var target = /** @type {Node} */ (e.target);
            if (openToggle && openToggle.contains(target)) return;
            if (openMenu.contains(target)) return;
            close();
        }, { signal: signal });

        window.addEventListener(
            'resize',
            function () {
                if (openMenu && openToggle) place(openToggle, openMenu);
            },
            { capture: true, signal: signal },
        );
        window.addEventListener(
            'scroll',
            function () {
                if (openMenu && openToggle) place(openToggle, openMenu);
            },
            { capture: true, signal: signal },
        );

        toolbarEl._rtDdClose = close;
    }

    /** @param {string} editorId */
    cleanupDropdowns(editorId) {
        document
            .querySelectorAll(
                '[data-rt-dd-menu^="' + editorId + '-"], [data-dropdown^="' + editorId + '-"]',
            )
            .forEach(function (el) {
                if (!el.closest('.tiptap-toolbar')) el.remove();
            });
    }

    /**
     * @this {FluteRtAdminToolbar}
     * @param {FluteRtToolbarGroup} config
     * @param {string} editorId
     */
    _colorPicker(config, editorId) {
        var t = this._t.bind(this);
        var mode = config.mode === 'highlight' ? 'highlight' : 'color';

        var container = document.createElement('div');
        container.className = 'toolbar-color-picker';
        container.dataset.colorMode = mode;

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'toolbar-color-toggle';
        toggle.setAttribute('data-tooltip', config.label || '');
        toggle.setAttribute('data-tooltip-placement', 'top');
        toggle.setAttribute('tabindex', '-1');
        toggle.innerHTML =
            '<span class="toolbar-color-icon">' + (this.Icons[config.icon || ''] || '') + '</span>' +
            '<span class="toolbar-color-caret">' + (this.Icons['chevron-down'] || '') + '</span>';
        container.appendChild(toggle);

        var menu = document.createElement('div');
        menu.className = 'toolbar-color-menu';
        menu.innerHTML =
            '<div class="rt-pickr-host" data-pickr-host></div>' +
            '<div class="rt-pickr-actions">' +
                '<button type="button" class="rt-pickr-reset" data-color-reset tabindex="-1">' +
                    (this.Icons['clear'] || '') +
                    '<span></span>' +
                '</button>' +
            '</div>';
        /** @type {Element} */ (/** @type {Element} */ (menu.querySelector('[data-color-reset]')).lastElementChild).textContent = t('reset_color', 'Reset');
        container.appendChild(menu);

        return container;
    }
};
