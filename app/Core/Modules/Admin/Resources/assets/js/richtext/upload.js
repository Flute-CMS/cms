// @ts-check
window.FluteRichText = window.FluteRichText || {};

/**
 * Images go through the media library; without it (outside the admin shell) the button asks for a URL.
 */
/** @type {FluteRtNs} */ (window.FluteRichText).ImageUploader = class {
    /** @param {FluteRtEditor} editor */
    setup(editor) {
        editor.view.dom.addEventListener('paste', (e) => {
            for (const item of e.clipboardData?.items || []) {
                if (item.type.startsWith('image/')) {
                    const file = item.getAsFile();
                    if (file && this.upload(file, editor)) e.preventDefault();
                    return;
                }
            }
        });

        editor.view.dom.addEventListener('drop', (e) => {
            const file = e.dataTransfer?.files[0];
            if (file?.type.startsWith('image/') && this.upload(file, editor)) e.preventDefault();
        });
    }

    /** @param {FluteRtEditor} editor */
    trigger(editor) {
        if (window.FluteMediaLibrary) {
            window.FluteMediaLibrary.pick({}).then((item) => {
                if (item) editor.chain().focus().setImage({ src: item.url, alt: item.alt || '' }).run();
            });
            return;
        }
        const url = prompt('Image URL:');
        if (url?.trim()) editor.chain().focus().setImage({ src: url.trim() }).run();
    }

    /**
     * @param {File} file
     * @param {FluteRtEditor} editor
     * @returns {boolean} whether the library took the file
     */
    upload(file, editor) {
        const M = window.__fluteMedia;
        if (!M) return false;
        const problem = M.validate(file, M.acceptList());
        if (problem) {
            window.ToastKit?.show({ message: problem, type: 'error' });
            return true;
        }

        const wrapper = editor.view.dom.closest('.tiptap-editor');
        const overlay = document.createElement('div');
        overlay.className = 'tiptap-upload-overlay';
        const spinner = document.createElement('div');
        spinner.className = 'upload-spinner';
        const label = document.createElement('span');
        label.textContent = M.t('uploading') + '…';
        overlay.append(spinner, label);
        wrapper?.appendChild(overlay);

        M.api
            .upload(file, M.acceptList())
            .then((/** @type {{ url: string, alt?: string }} */ item) => {
                editor.chain().focus().setImage({ src: item.url, alt: item.alt || '' }).run();
            })
            .catch((/** @type {Error} */ err) => window.ToastKit?.show({ message: err.message, type: 'error' }))
            .finally(() => overlay.remove());
        return true;
    }
};
