// @ts-check
window.FluteRichText = window.FluteRichText || {};

/** @type {FluteRtNs} */ (window.FluteRichText).ToolbarBuilder = /** @type {new () => FluteRtAdminToolbar} */ (/** @type {unknown} */ (class {
    constructor() {
        this.Icons = /** @type {FluteRtNs} */ (window.FluteRichText).Icons;
    }

    /** @param {string} key @param {string} [fallback] */
    _t(key, fallback) {
        var i18n = /** @type {FluteRtNs | undefined} */ (window.FluteRichText)?.i18n;
        return (i18n && i18n[key]) || fallback || key;
    }

    /**
     * @this {FluteRtAdminToolbar}
     * @param {Element} textarea
     * @returns {FluteRtToolbarItem[]}
     */
    getConfig(textarea) {
        const custom = textarea.getAttribute('data-toolbar');
        if (custom === 'compact') return this.getCompact(textarea);
        if (custom)
            try {
                return JSON.parse(custom);
            } catch {}
        if (textarea.getAttribute('data-format') === 'markdown') return this.getMarkdown();
        return this.getDefault();
    }

    /**
     * @this {FluteRtAdminToolbar}
     * @param {FluteRtToolbarItem[]} config
     * @param {boolean} uploadEnabled
     * @param {string} editorId
     */
    build(config, uploadEnabled, editorId) {
        const toolbar = /** @type {FluteRtElement} */ (document.createElement('div'));
        toolbar.className = 'tiptap-toolbar';

        config.forEach((item) => {
            if (item === '|') {
                const sep = document.createElement('span');
                sep.className = 'toolbar-separator';
                toolbar.appendChild(sep);
                return;
            }
            if (typeof item === 'string') {
                toolbar.appendChild(this._btn(item));
                return;
            }
            if (item.type === 'dropdown') {
                toolbar.appendChild(this._dropdown(item, editorId));
                return;
            }
            if (item.type === 'color') {
                toolbar.appendChild(this._colorPicker(item, editorId));
                return;
            }
            if (item.type === 'overflow') {
                toolbar.appendChild(this._overflow(item, editorId));
                return;
            }
            if (item.type === 'slot' || item.type === 'spacer') {
                const el = document.createElement('span');
                el.className = 'toolbar-' + item.type;
                if (item.name) el.dataset.rtSlot = item.name;
                toolbar.appendChild(el);
                return;
            }
            if (item.items) {
                const group = document.createElement('div');
                group.className = 'toolbar-group';
                item.items.forEach((name) =>
                    group.appendChild(this._btn(/** @type {string} */ (name))),
                );
                toolbar.appendChild(group);
            }
        });

        this._keyboard(toolbar);
        return toolbar;
    }

    /** @param {HTMLElement} toolbar */
    _keyboard(toolbar) {
        toolbar.setAttribute('role', 'toolbar');
        toolbar.setAttribute('aria-label', this._t('kit.toolbar', 'Text formatting'));
        const items = () => /** @type {HTMLButtonElement[]} */ (Array.from(toolbar.querySelectorAll('button'))).filter(
            (b) => !b.closest('[role="menu"], .toolbar-overflow__panel, .toolbar-color-menu') && !b.closest('[hidden]') && b.style.display !== 'none',
        );
        items().forEach((b, i) => {
            const tip = b.getAttribute('data-tooltip');
            if (tip && !b.hasAttribute('aria-label')) b.setAttribute('aria-label', tip);
            b.tabIndex = i === 0 ? 0 : -1;
        });
        toolbar.addEventListener('focusin', (e) => {
            const list = items();
            const current = /** @type {Element} */ (e.target).closest('button');
            if (current && list.includes(/** @type {HTMLButtonElement} */ (current))) list.forEach((b) => { b.tabIndex = b === current ? 0 : -1; });
        });
        toolbar.addEventListener('keydown', (e) => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
            const list = items().filter((b) => b.offsetParent !== null);
            const at = list.indexOf(/** @type {HTMLButtonElement} */ (document.activeElement));
            if (at < 0) return;
            e.preventDefault();
            const step = e.key === 'ArrowRight' ? 1 : -1;
            const next = e.key === 'Home' ? 0 : e.key === 'End' ? list.length - 1 : (at + step + list.length) % list.length;
            list[next].focus();
        });
    }

    /**
     * @this {FluteRtAdminToolbar}
     * @param {string} name
     */
    _btn(name) {
        const icon = this.Icons[name];
        if (!icon)
            return Object.assign(document.createElement('span'), {
                style: 'display:none',
            });
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.action = name;
        btn.innerHTML = icon;
        btn.setAttribute('data-tooltip', this._title(name));
        btn.setAttribute('data-tooltip-placement', 'top');
        btn.setAttribute('tabindex', '-1');
        return btn;
    }

    /**
     * @param {FluteRtEditor} editor
     * @param {string | undefined} action
     * @param {FluteRtActionContext} ctx
     */
    execAction(editor, action, ctx) {
        if (typeof action === 'string' && action.indexOf('set-color:') === 0) {
            editor.chain().focus().setColor(action.slice(10)).run();
            return;
        }
        if (typeof action === 'string' && action.indexOf('set-bg:') === 0) {
            editor.chain().focus().setHighlight({ color: action.slice(7) }).run();
            return;
        }
        const chain = editor.chain().focus();
        switch (action) {
            case 'unset-color': chain.unsetColor().run(); return;
            case 'unset-bg': chain.unsetHighlight().run(); return;
        }
        switch (action) {
            case 'bold': chain.toggleBold().run(); break;
            case 'italic': chain.toggleItalic().run(); break;
            case 'underline': chain.toggleUnderline().run(); break;
            case 'strikethrough': chain.toggleStrike().run(); break;
            case 'heading-1': chain.toggleHeading({ level: 1 }).run(); break;
            case 'heading-2': chain.toggleHeading({ level: 2 }).run(); break;
            case 'heading-3': chain.toggleHeading({ level: 3 }).run(); break;
            case 'paragraph': chain.setParagraph().run(); break;
            case 'code': chain.toggleCodeBlock().run(); break;
            case 'inline-code': chain.toggleCode().run(); break;
            case 'quote': chain.toggleBlockquote().run(); break;
            case 'unordered-list': chain.toggleBulletList().run(); break;
            case 'ordered-list': chain.toggleOrderedList().run(); break;
            case 'task-list': chain.toggleTaskList().run(); break;
            case 'horizontal-rule': chain.setHorizontalRule().run(); break;
            case 'align-left': chain.setTextAlign('left').run(); break;
            case 'align-center': chain.setTextAlign('center').run(); break;
            case 'align-right': chain.setTextAlign('right').run(); break;
            case 'highlight': chain.toggleHighlight().run(); break;
            case 'superscript': chain.toggleSuperscript().run(); break;
            case 'subscript': chain.toggleSubscript().run(); break;
            case 'undo': chain.undo().run(); break;
            case 'redo': chain.redo().run(); break;
            case 'clear':
                editor.chain().focus().clearNodes().unsetAllMarks().run();
                break;
            case 'link': ctx.modals.showLink(editor); break;
            case 'image': ctx.uploader.trigger(editor); break;
            case 'table': ctx.modals.showTable(editor); break;
            case 'youtube': ctx.modals.showYoutube(editor); break;
            case 'fullscreen': ctx.toggleFullscreen(); break;
            case 'button': if (ctx.insertButton) ctx.insertButton(); break;
            case 'add-col-after': editor.chain().focus().addColumnAfter().run(); break;
            case 'add-row-after': editor.chain().focus().addRowAfter().run(); break;
            case 'delete-col': editor.chain().focus().deleteColumn().run(); break;
            case 'delete-row': editor.chain().focus().deleteRow().run(); break;
            case 'merge-cells': editor.chain().focus().mergeCells().run(); break;
            case 'delete-table': editor.chain().focus().deleteTable().run(); break;
        }
    }

    /**
     * @param {FluteRtEditor} editor
     * @param {HTMLElement} toolbar
     */
    updateState(editor, toolbar) {
        /** @type {NodeListOf<HTMLElement>} */ (toolbar.querySelectorAll('button[data-action]')).forEach((btn) => {
            const a = btn.dataset.action;
            let active = false;
            switch (a) {
                case 'bold': active = editor.isActive('bold'); break;
                case 'italic': active = editor.isActive('italic'); break;
                case 'underline': active = editor.isActive('underline'); break;
                case 'strikethrough': active = editor.isActive('strike'); break;
                case 'heading-1': active = editor.isActive('heading', { level: 1 }); break;
                case 'heading-2': active = editor.isActive('heading', { level: 2 }); break;
                case 'heading-3': active = editor.isActive('heading', { level: 3 }); break;
                case 'code': active = editor.isActive('codeBlock'); break;
                case 'inline-code': active = editor.isActive('code'); break;
                case 'quote': active = editor.isActive('blockquote'); break;
                case 'unordered-list': active = editor.isActive('bulletList'); break;
                case 'ordered-list': active = editor.isActive('orderedList'); break;
                case 'task-list': active = editor.isActive('taskList'); break;
                case 'link': active = editor.isActive('link'); break;
                case 'table': active = editor.isActive('table'); break;
                case 'align-left': active = editor.isActive({ textAlign: 'left' }); break;
                case 'align-center': active = editor.isActive({ textAlign: 'center' }); break;
                case 'align-right': active = editor.isActive({ textAlign: 'right' }); break;
                case 'highlight': active = editor.isActive('highlight'); break;
                case 'superscript': active = editor.isActive('superscript'); break;
                case 'subscript': active = editor.isActive('subscript'); break;
            }
            btn.classList.toggle('is-active', active);
        });
    }
}));

[/** @type {FluteRtNs} */ (window.FluteRichText).ToolbarPresetsMixin, /** @type {FluteRtNs} */ (window.FluteRichText).ToolbarMenusMixin].forEach((mixin) => {
    var from = /** @type {Record<string, unknown>} */ (/** @type {{ prototype: object }} */ (mixin).prototype);
    var to = /** @type {Record<string, unknown>} */ (/** @type {FluteRtNs} */ (window.FluteRichText).ToolbarBuilder.prototype);
    Object.getOwnPropertyNames(from).forEach((key) => {
        if (key !== 'constructor') to[key] = from[key];
    });
});
