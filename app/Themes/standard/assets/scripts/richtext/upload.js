// @ts-check

(function () {
    'use strict';

    window.FluteRichText = window.FluteRichText || {};

    /** @type {FluteRtNs} */ (window.FluteRichText).ImageUploader = class {
        /**
         * @param {FluteRtEditor} editor
         * @param {HTMLElement} wrapper
         * @param {string} uploadUrl
         */
        setup(editor, wrapper, uploadUrl) {
            if (!editor?.view?.dom) return;
            editor.view.dom.addEventListener('paste', (e) => {
                if (e.clipboardData?.items) {
                    for (const item of e.clipboardData.items) {
                        if (item.type.startsWith('image/')) {
                            const file = item.getAsFile();
                            if (file) {
                                e.preventDefault();
                                this.upload(file, editor, uploadUrl);
                            }
                            return;
                        }
                    }
                }
            });

            editor.view.dom.addEventListener('drop', (e) => {
                const file = e.dataTransfer?.files[0];
                if (file?.type.startsWith('image/')) {
                    e.preventDefault();
                    this.upload(file, editor, uploadUrl);
                }
            });
        }

        /**
         * @param {FluteRtEditor} editor
         * @param {Element} toolbar
         * @param {string} uploadUrl
         */
        trigger(editor, toolbar, uploadUrl) {
            if (!editor?.chain || !(toolbar instanceof Element)) return;
            const input = /** @type {HTMLInputElement | null} */ (toolbar.querySelector('.tiptap-file-input'));
            if (!input) {
                const url = prompt('Image URL:');
                if (url?.trim())
                    editor
                        .chain()
                        .focus()
                        .setImage({ src: url.trim() })
                        .run();
                return;
            }
            input.onchange = (e) => {
                const target = e.target;
                if (!(target instanceof HTMLInputElement) || !target.files) return;
                const file = target.files[0];
                if (file) this.upload(file, editor, uploadUrl);
                input.value = '';
            };
            input.click();
        }

        /**
         * @param {File} file
         * @param {FluteRtEditor} editor
         * @param {string} uploadUrl
         */
        upload(file, editor, uploadUrl) {
            if (!uploadUrl || !editor?.view?.dom) return;
            const wrapper = editor.view.dom.closest('.tiptap-editor');
            const overlay = document.createElement('div');
            overlay.className = 'tiptap-upload-overlay';
            overlay.innerHTML =
                '<div class="upload-spinner"></div><span>Uploading...</span>';
            wrapper?.appendChild(overlay);

            const form = new FormData();
            form.append('image', file);
            const csrf = /** @type {{ csrfToken(): string | null }} */ (window.FluteTheme).csrfToken();
            if (csrf) form.append('_csrf_token', csrf);

            fetch(uploadUrl, {
                method: 'POST',
                body: form,
                credentials: 'same-origin',
            })
                .then((r) => r.json())
                .then((data) => {
                    overlay?.remove();
                    if (data && data.url) {
                        editor
                            .chain()
                            .focus()
                            .setImage({ src: data.url, alt: file.name })
                            .run();
                    }
                })
                .catch(() => overlay?.remove());
        }
    };
})();
