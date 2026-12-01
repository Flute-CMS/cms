// @ts-check
window.FluteRichText = window.FluteRichText || {};

/** @type {FluteRtNs} */ (window.FluteRichText).createExtensions = function (textarea, T, vars) {
    var RT = /** @type {FluteRtNs} */ (window.FluteRichText);
    var format = textarea.getAttribute('data-format') || 'html';
    var extra = vars ? [RT.variableNode(T, vars)] : [];
    if (RT.buttonsOn && RT.buttonsOn(textarea)) {
        extra.push(RT.emailButtonNode(T));
    }

    if (format === 'text') {
        return [
            T.StarterKit.configure({
                blockquote: false,
                bold: false,
                bulletList: false,
                code: false,
                codeBlock: false,
                heading: false,
                horizontalRule: false,
                italic: false,
                link: false,
                listItem: false,
                listKeymap: false,
                orderedList: false,
                strike: false,
                underline: false,
                trailingNode: false,
            }),
            T.Placeholder.configure({ placeholder: textarea.getAttribute('placeholder') || '' }),
        ].concat(extra);
    }

    // Markdown: only what Markdown can hold, so nothing is lost on save.
    if (format === 'markdown') {
        return [
            T.StarterKit.configure({
                heading: { levels: [1, 2, 3, 4, 5, 6] },
                link: false,
                underline: false,
            }),
            T.Link.configure({
                openOnClick: false,
                HTMLAttributes: { rel: 'noopener noreferrer nofollow' },
            }),
            T.Image.configure({ allowBase64: false, HTMLAttributes: { loading: 'lazy' } }),
            T.Table.configure({ resizable: false }),
            T.TableRow,
            T.TableCell,
            T.TableHeader,
            T.Focus.configure({ className: 'has-focus', mode: 'deepest' }),
            T.Placeholder.configure({ placeholder: textarea.getAttribute('placeholder') || '' }),
            T.CharacterCount,
        ].concat(extra);
    }

    return [
        T.StarterKit.configure({
            heading: { levels: [1, 2, 3, 4, 5, 6] },
            link: false,
            underline: false,
        }),
        T.Underline,
        T.Superscript,
        T.Subscript,
        T.TextAlign.configure({ types: ['heading', 'paragraph'] }),
        T.Link.configure({
            openOnClick: false,
            HTMLAttributes: { rel: 'noopener noreferrer nofollow' },
        }),
        T.Image.configure({
            allowBase64: false,
            HTMLAttributes: { loading: 'lazy' },
            resize: {
                enabled: true,
                alwaysPreserveAspectRatio: true,
                minWidth: 50,
                minHeight: 50,
            },
        }),
        T.Table.configure({ resizable: true }),
        T.TableRow,
        T.TableCell,
        T.TableHeader,
        T.TaskList,
        T.TaskItem.configure({ nested: true }),
        T.Youtube.configure({
            width: 640,
            height: 360,
            HTMLAttributes: { class: 'youtube-embed' },
        }),
        T.TextStyle,
        T.Color,
        T.Highlight.configure({ multicolor: true }),
        T.Focus.configure({ className: 'has-focus', mode: 'deepest' }),
        T.Placeholder.configure({
            placeholder: textarea.getAttribute('placeholder') || '',
        }),
        T.CharacterCount,
    ].concat(extra);
};
