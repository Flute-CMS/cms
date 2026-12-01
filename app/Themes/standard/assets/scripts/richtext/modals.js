// @ts-check

(function () {
    'use strict';

    window.FluteRichText = window.FluteRichText || {};

    /** @type {FluteRtNs} */ (window.FluteRichText).Modals = class {
        constructor() {
            this._counter = 0;
        }

        /** @param {string} key @param {string} [fallback] */
        _t(key, fallback) {
            var i18n = /** @type {FluteRtNs | undefined} */ (window.FluteRichText)?.i18n;
            return (i18n && i18n[key]) || fallback || key;
        }

        /**
         * @param {string} templateId
         * @returns {{ modal: HTMLDialogElement, close: () => void } | null}
         */
        _openTemplate(templateId) {
            var tpl = /** @type {HTMLTemplateElement | null} */ (document.getElementById(templateId));
            if (!tpl) {
                console.warn('RichText: template not found: ' + templateId);
                return null;
            }

            var clone = /** @type {DocumentFragment} */ (tpl.content.cloneNode(true));
            var modal = clone.querySelector('dialog');
            const kit = window.OverlayKit;
            if (!modal || !kit) return null;
            var dialog = modal;

            var id = modal.id + '-' + ++this._counter;
            modal.querySelectorAll('.checkbox__field').forEach(function (cb, idx) {
                var cbId = id + '-cb-' + idx;
                cb.id = cbId;
                var lbl = cb.nextElementSibling;
                if (lbl && lbl.classList.contains('checkbox__label')) {
                    lbl.setAttribute('for', cbId);
                }
            });

            // A kit dialog: centred on desktop, the bottom sheet on phones. One at a time, gone on close.
            document.body.appendChild(clone);
            dialog.addEventListener('close', function () { dialog.remove(); }, { once: true });
            kit.open(dialog.id);
            var close = function () { kit.close(dialog); };

            return { modal: dialog, close: close };
        }

        /** @param {FluteRtEditor} editor */
        showLink(editor) {
            var attrs = editor.getAttributes('link');
            var isEdit = editor.isActive('link');

            var ref = this._openTemplate('tiptap-modal-link-tpl');
            if (!ref) return;
            var modal = ref.modal;
            var close = ref.close;

            var urlInput = /** @type {HTMLInputElement | null} */ (modal.querySelector('[data-field="url"]'));
            var titleInput = /** @type {HTMLInputElement | null} */ (modal.querySelector('[data-field="title"]'));
            var blankInput = /** @type {HTMLInputElement | null} */ (modal.querySelector('[data-field="blank"]'));
            var applyBtn = /** @type {HTMLElement | null} */ (modal.querySelector('[data-modal-action="apply"]'));
            var unlinkBtn = /** @type {HTMLElement | null} */ (modal.querySelector('[data-modal-action="unlink"]'));
            var cancelBtn = modal.querySelector('[data-modal-action="cancel"]');

            if (urlInput) urlInput.value = attrs.href || '';
            if (titleInput) titleInput.value = attrs.title || '';
            if (blankInput) blankInput.checked = attrs.target === '_blank';
            if (unlinkBtn) unlinkBtn.style.display = isEdit ? '' : 'none';

            setTimeout(function () { urlInput && urlInput.focus(); }, 100);

            if (applyBtn) applyBtn.addEventListener('click', function () {
                var url = urlInput ? urlInput.value.trim() : '';
                if (url) {
                    /** @type {{ href: string, title?: string, target?: string | null }} */
                    var linkAttrs = { href: url };
                    var titleVal = titleInput ? titleInput.value.trim() : '';
                    if (titleVal) linkAttrs.title = titleVal;
                    linkAttrs.target = blankInput && blankInput.checked ? '_blank' : null;
                    editor.chain().focus().extendMarkRange('link').setLink(linkAttrs).run();
                }
                close();
            });

            if (unlinkBtn) unlinkBtn.addEventListener('click', function () {
                editor.chain().focus().unsetLink().run();
                close();
            });

            if (cancelBtn) cancelBtn.addEventListener('click', close);

            if (urlInput) urlInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); applyBtn && applyBtn.click(); }
                if (e.key === 'Escape') close();
            });
        }

        /** @param {FluteRtEditor} editor */
        showTable(editor) {
            // If cursor is already in a table, overlay controls handle everything
            if (editor.isActive('table')) return;

            var ref = this._openTemplate('tiptap-modal-table-tpl');
            if (!ref) return;
            var modal = ref.modal;
            var close = ref.close;

            var grid = /** @type {HTMLElement | null} */ (modal.querySelector('.table-grid-picker'));
            var label = /** @type {HTMLElement | null} */ (modal.querySelector('.table-grid-label'));
            if (!grid || !label) {
                close();
                return;
            }

            for (var r = 0; r < 8; r++) {
                for (var c = 0; c < 8; c++) {
                    var cell = document.createElement('div');
                    cell.className = 'table-grid-cell';
                    cell.dataset.row = String(r + 1);
                    cell.dataset.col = String(c + 1);
                    grid.appendChild(cell);
                }
            }

            var gridEl = grid, labelEl = label;
            gridEl.addEventListener('mouseover', function (e) {
                var cell = /** @type {HTMLElement | null} */ (/** @type {Element} */ (e.target).closest('.table-grid-cell'));
                if (!cell) return;
                var r = Number(cell.dataset.row), c = Number(cell.dataset.col);
                labelEl.textContent = r + ' \u00D7 ' + c;
                /** @type {NodeListOf<HTMLElement>} */ (gridEl.querySelectorAll('.table-grid-cell')).forEach(function (cl) {
                    cl.classList.toggle('is-selected', Number(cl.dataset.row) <= r && Number(cl.dataset.col) <= c);
                });
            });

            gridEl.addEventListener('click', function (e) {
                var cell = /** @type {HTMLElement | null} */ (/** @type {Element} */ (e.target).closest('.table-grid-cell'));
                if (!cell) return;
                editor.chain().focus().insertTable({
                    rows: Number(cell.dataset.row),
                    cols: Number(cell.dataset.col),
                    withHeaderRow: true,
                }).run();
                close();
            });
        }

        /** @param {FluteRtEditor} editor */
        showYoutube(editor) {
            var ref = this._openTemplate('tiptap-modal-youtube-tpl');
            if (!ref) return;
            var modal = ref.modal;
            var close = ref.close;
            var input = /** @type {HTMLInputElement | null} */ (modal.querySelector('[data-field="url"]'));

            setTimeout(function () { input && input.focus(); }, 100);

            var insertBtn = /** @type {HTMLElement | null} */ (modal.querySelector('[data-modal-action="insert"]'));
            if (insertBtn) insertBtn.addEventListener('click', function () {
                var url = input ? input.value.trim() : '';
                if (url) editor.chain().focus().setYoutubeVideo({ src: url }).run();
                close();
            });

            var cancelBtn = modal.querySelector('[data-modal-action="cancel"]');
            if (cancelBtn) cancelBtn.addEventListener('click', close);

            if (input) input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); insertBtn && insertBtn.click(); }
                if (e.key === 'Escape') close();
            });
        }

        /** @param {FluteRtEditor} editor */
        showImageAlt(editor) {
            var ref = this._openTemplate('tiptap-modal-image-alt-tpl');
            if (!ref) return;
            var modal = ref.modal;
            var close = ref.close;
            var input = /** @type {HTMLInputElement | null} */ (modal.querySelector('[data-field="alt"]'));

            var current = editor.getAttributes('image').alt || '';
            if (input) input.value = current;

            setTimeout(function () { input && input.focus(); }, 100);

            var saveBtn = modal.querySelector('[data-modal-action="save"]');
            if (saveBtn) saveBtn.addEventListener('click', function () {
                editor.chain().focus().updateAttributes('image', { alt: input ? input.value : '' }).run();
                close();
            });

            var cancelBtn = modal.querySelector('[data-modal-action="cancel"]');
            if (cancelBtn) cancelBtn.addEventListener('click', close);
        }
    };
})();
