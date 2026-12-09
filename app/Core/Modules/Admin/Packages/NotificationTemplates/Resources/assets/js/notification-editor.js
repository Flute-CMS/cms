// @ts-check
/** Notification template editor: live bell preview, button rows, variable chips. Loaded on every htmx swap, so listeners are delegated and installed once. */
(function (global) {
    'use strict';

    var doc = global.document;
    /** @type {HTMLInputElement|HTMLTextAreaElement|null} */
    var lastText = null;

    /** @param {string} text @param {Record<string, string>} labels */
    function tokens(text, labels) {
        var div = doc.createElement('div');
        div.textContent = text;
        return div.innerHTML.replace(/\{([a-z0-9_.]+)\}/gi, function (whole, name) {
            var label = doc.createElement('span');
            label.className = 'notif-preview__var';
            label.textContent = labels[name] || whole;
            return label.outerHTML;
        });
    }

    /** @param {Element} root */
    function editorForm(root) {
        var id = root.getAttribute('data-form') || '';
        return doc.querySelector('form[data-flute-form="' + id + '"]');
    }

    function refresh() {
        var panel = doc.querySelector('[data-notif-editor]');
        var form = panel && editorForm(panel);
        if (!panel || !form) {
            return;
        }
        var title = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="title"]'));
        var content = /** @type {HTMLTextAreaElement|null} */ (form.querySelector('[name="content"]'));
        var outTitle = panel.querySelector('[data-notif-preview-title]');
        var outContent = panel.querySelector('[data-notif-preview-content]');
        var preview = panel.querySelector('[data-notif-preview]');
        /** @type {Record<string, string>} */
        var labels = {};
        try {
            labels = JSON.parse((preview && preview.getAttribute('data-notif-labels')) || '{}');
        } catch (err) { /* no labels: tokens stay as typed */ }
        if (title && outTitle) {
            outTitle.innerHTML = tokens(title.value, labels);
        }
        if (content && outContent) {
            outContent.innerHTML = tokens(content.value, labels);
        }

        const box = /** @type {HTMLElement|null} */ (panel.querySelector('[data-notif-preview-buttons]'));
        if (!box) {
            return;
        }
        box.textContent = '';
        form.querySelectorAll('[data-notif-buttons-list] [data-notif-button-row]').forEach(function (row) {
            var label = /** @type {HTMLInputElement|null} */ (row.querySelector('[data-notif-button-label]'));
            var style = /** @type {HTMLSelectElement|null} */ (row.querySelector('[data-notif-button-style]'));
            if (!label || label.value.trim() === '') {
                return;
            }
            var chip = doc.createElement('span');
            chip.className = 'notif-preview__button notif-preview__button--' + (style ? style.value : 'primary');
            chip.textContent = label.value;
            box.appendChild(chip);
        });
        box.hidden = box.childElementCount === 0;

        var empty = /** @type {HTMLElement|null} */ (form.querySelector('[data-notif-buttons-empty]'));
        if (empty) {
            empty.hidden = form.querySelectorAll('[data-notif-buttons-list] [data-notif-button-row]').length > 0;
        }
    }

    /** @param {Element} el */
    function touch(el) {
        var form = el.closest('form');
        if (form) {
            form.dispatchEvent(new Event('input', { bubbles: true }));
            form.dispatchEvent(new Event('change', { bubbles: true }));
        }
        refresh();
    }

    // The script can arrive after the admin already typed (slow swap): sync now.
    refresh();

    if (global.__fluteNotifEditor) {
        return;
    }
    global.__fluteNotifEditor = true;

    doc.addEventListener('input', function (e) {
        var t = /** @type {Element} */ (e.target);
        if (t && t.closest && t.closest('form[data-flute-form="notification-template-form"]')) {
            refresh();
        }
    });

    doc.addEventListener('change', function (e) {
        var t = /** @type {Element} */ (e.target);
        if (t instanceof HTMLSelectElement && t.matches('[data-notif-button-action]')) {
            var row = t.closest('[data-notif-button-row]');
            if (row) {
                row.setAttribute('data-action', t.value);
            }
        }
        if (t && t.closest && t.closest('form[data-flute-form="notification-template-form"]')) {
            refresh();
        }
    });

    doc.addEventListener('focusin', function (e) {
        var t = e.target;
        // Title/text are plain-text editors with variable chips: the hidden
        // field right after the editable host is the one that posts.
        var host = t instanceof Element ? t.closest('.rt-plain') : null;
        if (host && host.nextElementSibling) {
            t = host.nextElementSibling;
        }
        if ((t instanceof HTMLInputElement || t instanceof HTMLTextAreaElement)
            && (t.name === 'title' || t.name === 'content')
            && t.closest('form[data-flute-form="notification-template-form"]')) {
            lastText = t;
        }
    });

    doc.addEventListener('click', function (e) {
        var t = /** @type {Element} */ (e.target);
        if (!t || !t.closest) {
            return;
        }

        var add = t.closest('[data-notif-buttons-add]');
        if (add) {
            var wrap = add.closest('[data-notif-buttons]');
            var tpl = /** @type {HTMLTemplateElement|null} */ (wrap && wrap.querySelector('[data-notif-buttons-template]'));
            var list = wrap && wrap.querySelector('[data-notif-buttons-list]');
            if (tpl && list) {
                var index = String(Date.now());
                var holder = doc.createElement('div');
                holder.innerHTML = tpl.innerHTML.replace(/__INDEX__/g, index);
                var row = holder.firstElementChild;
                if (row) {
                    list.appendChild(row);
                    if (window.Select) window.Select.init(row);
                    if (window.FlutePicker) window.FlutePicker.init(row);
                    var input = /** @type {HTMLInputElement|null} */ (row.querySelector('[data-notif-button-label]'));
                    if (input) {
                        input.focus();
                    }
                    touch(list);
                }
            }
            return;
        }

        var remove = t.closest('[data-notif-buttons-remove]');
        if (remove) {
            var gone = remove.closest('[data-notif-button-row]');
            var parent = gone && gone.parentElement;
            if (gone && parent) {
                const selects = window.Select;
                // The select lists live on <body>; drop them with the row.
                if (selects) gone.querySelectorAll('select[data-select]').forEach(function (s) { selects.destroyInstance(s); });
                gone.remove();
                touch(parent);
            }
            return;
        }

        var chipEl = t.closest('[data-notif-var]');
        if (chipEl) {
            var form = doc.querySelector('form[data-flute-form="notification-template-form"]');
            var field = lastText && lastText.isConnected
                ? lastText
                : /** @type {HTMLTextAreaElement|null} */ (form && form.querySelector('[name="content"]'));
            if (!field) {
                return;
            }
            var token = '{' + chipEl.getAttribute('data-notif-var') + '}';
            var reg = /** @type {any} */ (global).fluteRichTextEditor;
            var inst = reg && reg.instances && reg.instances[field.id];
            if (inst && inst.editor) {
                inst.editor.chain().focus().insertContent({ type: 'variable', attrs: { name: chipEl.getAttribute('data-notif-var') } }).run();
                return;
            }
            var start = field.selectionStart == null ? field.value.length : field.selectionStart;
            var end = field.selectionEnd == null ? start : field.selectionEnd;
            field.value = field.value.slice(0, start) + token + field.value.slice(end);
            field.focus();
            field.setSelectionRange(start + token.length, start + token.length);
            touch(field);
        }
    });
})(window);
