// @ts-check
window.FluteRichText = window.FluteRichText || {};

/** The built-in toolbar layouts and button titles. Copied onto ToolbarBuilder by toolbar.js. */
/** @type {FluteRtNs} */ (window.FluteRichText).ToolbarPresetsMixin = class {
    /**
     * Only what Markdown stores: no colours, alignment, underline or embeds.
     * @this {FluteRtAdminToolbar}
     * @returns {FluteRtToolbarItem[]}
     */
    getMarkdown() {
        var t = this._t.bind(this);
        return [
            { group: 'history', items: ['undo', 'redo'] },
            '|',
            { group: 'format', items: ['bold', 'italic', 'strikethrough'] },
            '|',
            {
                group: 'heading',
                type: 'dropdown',
                label: t('heading', 'Heading'),
                icon: 'heading',
                items: [
                    { name: 'paragraph', label: t('paragraph', 'Paragraph') },
                    { name: 'heading-2', label: t('heading_2', 'Heading 2') },
                    { name: 'heading-3', label: t('heading_3', 'Heading 3') },
                ],
            },
            '|',
            { group: 'lists', items: ['unordered-list', 'ordered-list'] },
            { group: 'blocks', items: ['quote', 'horizontal-rule'] },
            '|',
            { group: 'insert', items: ['link', 'table'] },
            '|',
            { group: 'misc', items: ['inline-code', 'clear'] },
            '|',
            { group: 'view', items: ['fullscreen'] },
        ];
    }

    /**
     * One writing row; the rest sits under the overflow button.
     * @this {FluteRtAdminToolbar}
     * @param {Element} textarea
     * @returns {FluteRtToolbarItem[]}
     */
    getCompact(textarea) {
        var t = this._t.bind(this);
        var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
        var insert = ['link'];
        if (RT.buttonsOn && RT.buttonsOn(textarea)) insert.push('button');
        insert.push('horizontal-rule');
        return [
            { group: 'format', items: ['bold', 'italic', 'underline', 'strikethrough'] },
            '|',
            {
                group: 'heading',
                type: 'dropdown',
                label: t('heading', 'Heading'),
                icon: 'heading',
                items: [
                    { name: 'paragraph', label: t('paragraph', 'Paragraph') },
                    { name: 'heading-1', label: t('heading_1', 'Heading 1') },
                    { name: 'heading-2', label: t('heading_2', 'Heading 2') },
                    { name: 'heading-3', label: t('heading_3', 'Heading 3') },
                ],
            },
            { group: 'lists', items: ['unordered-list', 'ordered-list'] },
            '|',
            { group: 'insert', items: insert },
            { type: 'slot', name: 'variables' },
            { type: 'spacer' },
            {
                type: 'overflow',
                label: t('more', 'More'),
                rows: [
                    { items: ['undo', 'redo', 'align-left', 'align-center', 'align-right'] },
                    { type: 'color', mode: 'color', label: t('text_color', 'Text color'), icon: 'text-color' },
                    { type: 'color', mode: 'highlight', label: t('bg_color', 'Background color'), icon: 'highlight' },
                    'quote',
                    'image',
                    'youtube',
                    'inline-code',
                    'clear',
                    'fullscreen',
                ],
            },
        ];
    }

    /**
     * @this {FluteRtAdminToolbar}
     * @returns {FluteRtToolbarItem[]}
     */
    getDefault() {
        var t = this._t.bind(this);
        return [
            { group: 'history', items: ['undo', 'redo'] },
            '|',
            {
                group: 'format',
                items: ['bold', 'italic', 'underline', 'strikethrough'],
            },
            '|',
            {
                group: 'heading',
                type: 'dropdown',
                label: t('heading', 'Heading'),
                icon: 'heading',
                items: [
                    { name: 'paragraph', label: t('paragraph', 'Paragraph') },
                    { name: 'heading-1', label: t('heading_1', 'Heading 1') },
                    { name: 'heading-2', label: t('heading_2', 'Heading 2') },
                    { name: 'heading-3', label: t('heading_3', 'Heading 3') },
                ],
            },
            '|',
            {
                group: 'lists',
                items: ['unordered-list', 'ordered-list', 'task-list'],
            },
            { group: 'blocks', items: ['quote', 'code', 'horizontal-rule'] },
            '|',
            {
                group: 'align',
                type: 'dropdown',
                label: t('align', 'Align'),
                icon: 'align-left',
                items: [
                    { name: 'align-left', label: t('left', 'Left') },
                    { name: 'align-center', label: t('center', 'Center') },
                    { name: 'align-right', label: t('right', 'Right') },
                ],
            },
            '|',
            { group: 'insert', items: ['link', 'image', 'table', 'youtube'] },
            '|',
            {
                group: 'color',
                type: 'color',
                mode: 'color',
                label: t('text_color', 'Text color'),
                icon: 'text-color',
            },
            {
                group: 'bgcolor',
                type: 'color',
                mode: 'highlight',
                label: t('bg_color', 'Background color'),
                icon: 'highlight',
            },
            '|',
            {
                group: 'misc',
                items: [
                    'superscript',
                    'subscript',
                    'inline-code',
                    'clear',
                ],
            },
            '|',
            { group: 'view', items: ['fullscreen'] },
        ];
    }

    /**
     * @this {FluteRtAdminToolbar}
     * @param {string} name
     */
    _title(name) {
        var t = this._t.bind(this);
        /** @type {Record<string, string | undefined>} */
        var keyMap = {
            'bold': 'bold',
            'italic': 'italic',
            'underline': 'underline',
            'strikethrough': 'strikethrough',
            'heading': 'heading',
            'heading-1': 'heading_1',
            'heading-2': 'heading_2',
            'heading-3': 'heading_3',
            'code': 'code',
            'inline-code': 'inline_code',
            'quote': 'quote',
            'unordered-list': 'unordered_list',
            'ordered-list': 'ordered_list',
            'task-list': 'task_list',
            'horizontal-rule': 'horizontal_rule',
            'link': 'link',
            'image': 'image',
            'table': 'table',
            'fullscreen': 'fullscreen',
            'clear': 'clear',
            'align-left': 'align_left',
            'align-center': 'align_center',
            'align-right': 'align_right',
            'highlight': 'highlight',
            'youtube': 'youtube',
            'undo': 'undo',
            'redo': 'redo',
            'paragraph': 'paragraph',
            'superscript': 'superscript',
            'subscript': 'subscript',
            'button': 'button',
        };
        /** @type {Record<string, string | undefined>} */
        var fallbacks = {
            'bold': 'Bold',
            'italic': 'Italic',
            'underline': 'Underline',
            'strikethrough': 'Strikethrough',
            'heading': 'Heading',
            'heading-1': 'Heading 1',
            'heading-2': 'Heading 2',
            'heading-3': 'Heading 3',
            'code': 'Code Block',
            'inline-code': 'Inline Code',
            'quote': 'Blockquote',
            'unordered-list': 'Bullet List',
            'ordered-list': 'Numbered List',
            'task-list': 'Task List',
            'horizontal-rule': 'Horizontal Line',
            'link': 'Link',
            'image': 'Image',
            'table': 'Table',
            'fullscreen': 'Fullscreen',
            'clear': 'Clear Formatting',
            'align-left': 'Align Left',
            'align-center': 'Align Center',
            'align-right': 'Align Right',
            'highlight': 'Highlight',
            'youtube': 'YouTube Video',
            'undo': 'Undo',
            'redo': 'Redo',
            'paragraph': 'Paragraph',
            'superscript': 'Superscript',
            'subscript': 'Subscript',
            'button': 'Button',
        };
        /** @type {Record<string, string | undefined>} */
        var shortcuts = {
            'bold': ' (Ctrl+B)',
            'italic': ' (Ctrl+I)',
            'underline': ' (Ctrl+U)',
            'link': ' (Ctrl+K)',
            'undo': ' (Ctrl+Z)',
            'redo': ' (Ctrl+Y)',
        };
        var i18nKey = keyMap[name];
        var label = i18nKey ? t(i18nKey, fallbacks[name] || name) : (fallbacks[name] || name);
        var shortcut = shortcuts[name] || '';
        return label + shortcut;
    }
};
