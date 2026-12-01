// @ts-check

class UploadInstance extends UploadFileRows {
    /**
     * @param {HTMLInputElement} input
     * @param {FluteUpload|null} manager
     */
    constructor(input, manager) {
        super();
        this.input   = input;
        this.manager = manager;
        /** @type {AdminUploadEntry[]} */
        this.files   = [];
        this._ready     = false;
        this._hadFile   = false;
        this._cropBusy  = false;
        this._destroyed = false;
        /** @type {number|undefined} */
        this._errorTimer = undefined;
        /** @type {number} */
        this._batchIndex = 0;

        this._readConfig();
        this._build();
        this._bindEvents();
        this._loadDefault();
    }

    _readConfig() {
        const el = this.input;
        this.fieldName   = el.name || '';
        this.multiple    = el.hasAttribute('multiple');
        this.defaultFile = el.dataset.defaultFile || null;

        /** @type {string[]} */
        this.defaultFiles = [];
        if (el.dataset.defaultFiles) {
            try {
                const parsed = JSON.parse(el.dataset.defaultFiles);
                if (Array.isArray(parsed)) this.defaultFiles = parsed.filter(Boolean);
            } catch (_) {}
        }

        const acceptRaw = (el.getAttribute('accept') || el.dataset.accept || '');
        /** @type {string[]} */
        this.accept = acceptRaw.split(',').map(s => s.trim()).filter(Boolean);

        this.maxSize  = this._parseSize(el.dataset.maxSize);
        this.minSize  = this._parseSize(el.dataset.minSize);
        /** @type {number} */
        this.maxFiles = el.dataset.maxFiles ? parseInt(el.dataset.maxFiles, 10) : (this.multiple ? Infinity : 1);

        /** @type {AdminCropOptions|null} */
        this.cropCfg = null;
        if (el.dataset.cropAspect !== undefined) {
            this.cropCfg = {
                aspectRatio: el.dataset.cropAspect ? parseFloat(el.dataset.cropAspect) : NaN,
                round:  el.dataset.cropRound  === 'true',
                width:  el.dataset.cropWidth  ? parseInt(el.dataset.cropWidth,  10) : undefined,
                height: el.dataset.cropHeight ? parseInt(el.dataset.cropHeight, 10) : undefined,
            };
        }
    }

    /**
     * @param {string|undefined} raw
     * @returns {number|null}
     */
    _parseSize(raw) {
        if (!raw) return null;
        const m = String(raw).trim().match(/^(\d+(?:\.\d+)?)\s*(b|kb|mb|gb)?$/i);
        if (!m) return null;
        const n = parseFloat(m[1]);
        const unit = (m[2] || 'b').toLowerCase();
        const mult = /** @type {Record<string, number>} */ ({ b: 1, kb: 1024, mb: 1048576, gb: 1073741824 })[unit];
        return n * mult;
    }

    /**
     * @param {string} key
     * @param {string} fallback
     */
    _t(key, fallback) {
        const text = typeof translate === 'function' ? translate(key) : key;
        return text === key ? fallback : text;
    }

    /**
     * The client catalogue re-translates it once it arrives.
     * @param {string} key
     * @param {string} fallback
     */
    _label(key, fallback) {
        const span = document.createElement('span');
        span.dataset.translate = key;
        span.textContent = this._t(key, fallback);
        return span;
    }

    _humanAccept() {
        if (!this.accept.length) return '';
        return this.accept.map(a => {
            if (a.startsWith('.')) return a.slice(1).toUpperCase();
            if (a.endsWith('/*')) return a.slice(0, -2).toUpperCase();
            return /** @type {string} */ (a.split('/').pop()).toUpperCase();
        }).join(', ');
    }

    _build() {
        const input = this.input;

        /** @type {HTMLDivElement} */
        this.wrapper = document.createElement('div');
        this.wrapper.className = 'fu-wrapper';
        if (this.multiple) this.wrapper.classList.add('fu-wrapper--multiple');

        /** @type {HTMLDivElement} */
        this.dropzone = document.createElement('div');
        this.dropzone.className = 'fu-dropzone';
        this.dropzone.setAttribute('role', 'button');
        this.dropzone.setAttribute('tabindex', '0');
        this.dropzone.setAttribute('aria-label', this._t('def.upload_file', 'Upload file'));
        this.dropzone.dataset.translate = 'def.upload_file';
        this.dropzone.dataset.translateAttribute = 'aria-label';

        /** @type {Array<Array<string | Node>>} */
        const hint = [];
        if (this.accept.length) hint.push([this._humanAccept()]);
        if (this.maxSize) hint.push([this._label('def.up_to', 'up to'), ' ' + this._formatSize(this.maxSize)]);
        if (this.multiple && Number.isFinite(this.maxFiles)) {
            hint.push([this.maxFiles + ' ', this._label('def.files_max', 'files max')]);
        }

        this.dropzone.innerHTML =
            '<div class="fu-dropzone__icon" aria-hidden="true">' +
                '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 256 256" fill="currentColor">' +
                    '<path d="M240,136v64a16,16,0,0,1-16,16H32a16,16,0,0,1-16-16V136a8,8,0,0,1,16,0v64H224V136a8,8,0,0,1,16,0ZM85.66,77.66,120,43.31V152a8,8,0,0,0,16,0V43.31l34.34,34.35a8,8,0,0,0,11.32-11.32l-48-48a8,8,0,0,0-11.32,0l-48,48A8,8,0,0,0,85.66,77.66Z"/>' +
                '</svg>' +
            '</div>' +
            '<div class="fu-dropzone__body"><span class="fu-dropzone__label"></span></div>';
        const body = /** @type {HTMLElement} */ (this.dropzone.querySelector('.fu-dropzone__body'));
        const label = /** @type {HTMLElement} */ (body.firstElementChild);
        const action = document.createElement('span');
        action.className = 'fu-dropzone__action';
        action.dataset.translate = 'def.browse';
        action.textContent = this._t('def.browse', 'Browse');
        label.append(this._label('def.drag_and_drop', 'Drag & Drop your files or'), ' ', action);
        if (hint.length) {
            const hintEl = document.createElement('span');
            hintEl.className = 'fu-dropzone__hint';
            hint.forEach((part, i) => hintEl.append(...(i ? [' • '] : []), ...part));
            body.appendChild(hintEl);
        }

        /** @type {HTMLDivElement} */
        this.errorEl = document.createElement('div');
        this.errorEl.className = 'fu-error';
        this.errorEl.setAttribute('role', 'alert');
        this.errorEl.hidden = true;

        /** @type {HTMLUListElement} */
        this.fileList = document.createElement('ul');
        this.fileList.className = 'fu-list';
        this.fileList.setAttribute('role', 'list');

        input.style.cssText = 'position:absolute;width:1px;height:1px;opacity:0;pointer-events:none;';

        const parent = /** @type {HTMLElement} */ (input.parentElement);
        parent.insertBefore(this.wrapper, input);
        this.wrapper.appendChild(this.dropzone);
        this.wrapper.appendChild(this.errorEl);
        this.wrapper.appendChild(this.fileList);
        this.wrapper.appendChild(input);
    }

    _bindEvents() {
        const dz = this.dropzone;

        const triggerBrowse = () => { if (!this._destroyed) this.input.click(); };
        dz.addEventListener('click', triggerBrowse);
        dz.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); triggerBrowse(); }
        });

        this.input.addEventListener('change', e => {
            const incoming = Array.from(/** @type {HTMLInputElement} */ (e.target).files || []);
            this.input.value = '';
            this._handleIncoming(incoming);
        });

        const hasFiles = (/** @type {DragEvent} */ e) => {
            const t = e.dataTransfer && e.dataTransfer.types;
            return t && (Array.from(t).includes('Files'));
        };

        dz.addEventListener('dragover', e => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            dz.classList.add('fu-dropzone--over');
        });
        dz.addEventListener('dragleave', e => {
            if (!dz.contains(/** @type {Node|null} */ (e.relatedTarget))) dz.classList.remove('fu-dropzone--over');
        });
        dz.addEventListener('drop', e => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            dz.classList.remove('fu-dropzone--over');
            this._handleIncoming(Array.from(/** @type {DataTransfer} */ (e.dataTransfer).files || []));
        });

        /** @type {((e: ClipboardEvent) => void)|undefined} */
        this._pasteHandler = e => {
            if (!this.wrapper.isConnected) return;
            if (document.activeElement && !this.wrapper.contains(document.activeElement)) return;
            const items = e.clipboardData && e.clipboardData.files;
            if (items && items.length) {
                this._handleIncoming(Array.from(items));
            }
        };
        document.addEventListener('paste', this._pasteHandler);
    }

    /** @param {File[]} incoming */
    _handleIncoming(incoming) {
        if (!incoming.length) return;
        this._clearError();
        if (!this.multiple) this._clearFiles();

        this._batchIndex = 0;
        for (const f of incoming) {
            if (this.files.length >= this.maxFiles) {
                this._showError('def.max_files_exceeded', 'Maximum number of files exceeded');
                break;
            }
            const err = this._validate(f);
            if (err) { this._showError(...err); continue; }
            this._addFile(f);
        }
    }

    /**
     * @param {File} file
     * @returns {[string, string, string] | null} key, fallback, detail
     */
    _validate(file) {
        if (this.accept.length && !this._validateType(file)) {
            return ['def.file_type_not_allowed', 'File type not allowed', ': ' + (file.name || '')];
        }
        if (this.maxSize && file.size > this.maxSize) {
            return ['def.file_too_large', 'File too large', ' (' + this._formatSize(file.size) + ' > ' + this._formatSize(this.maxSize) + ')'];
        }
        if (this.minSize && file.size < this.minSize) {
            return ['def.file_too_small', 'File too small', ' (' + this._formatSize(file.size) + ' < ' + this._formatSize(this.minSize) + ')'];
        }
        return null;
    }

    /** @param {File} file */
    _validateType(file) {
        const name = (file.name || '').toLowerCase();
        return this.accept.some(a => {
            const v = a.toLowerCase();
            if (v.startsWith('.')) return name.endsWith(v);
            if (v.endsWith('/*')) return file.type.startsWith(v.slice(0, -1));
            return file.type === v;
        });
    }

    /** @param {string} key @param {string} fallback @param {string} [detail] */
    _showError(key, fallback, detail = '') {
        this.errorEl.replaceChildren(this._label(key, fallback), detail);
        this.errorEl.hidden = false;
        this.wrapper.classList.add('fu-wrapper--error');
        clearTimeout(this._errorTimer);
        this._errorTimer = window.setTimeout(() => this._clearError(), 5000);
    }

    _clearError() {
        clearTimeout(this._errorTimer);
        this.errorEl.hidden = true;
        this.errorEl.textContent = '';
        this.wrapper.classList.remove('fu-wrapper--error');
    }

    /** @param {File} file */
    _addFile(file) {
        const id    = Math.random().toString(36).slice(2);
        /** @type {AdminUploadEntry} */
        const entry = { id, file, url: null, name: file.name };

        if (this.cropCfg && file.type.startsWith('image/') && typeof window.ImageCropper !== 'undefined') {
            this._cropBusy = true;
            /** @type {AdminImageCropper} */ (window.ImageCropper).open(file, this.cropCfg)
                .then(cropped => {
                    this._cropBusy = false;
                    entry.file = cropped;
                    this._commitFile(entry);
                })
                .catch(() => { this._cropBusy = false; });
            return;
        }

        this._commitFile(entry);
    }

    /** @param {AdminUploadEntry} entry */
    _commitFile(entry) {
        this.files.push(entry);
        this._renderFile(entry);
        this._syncInput();
        this._updateDropzoneVisibility();
    }

    _updateDropzoneVisibility() {
        const atLimit = this.files.length >= this.maxFiles;
        this.dropzone.classList.toggle('fu-dropzone--hidden', !this.multiple ? this.files.length > 0 : atLimit);
    }

    _syncInput() {
        try {
            // Only user-provided files are submitted. Default (server) files are
            // kept for preview but never re-uploaded unless the user replaces them.
            const dt = new DataTransfer();
            this.files.filter(f => f.file && !f.isDefault).forEach(f => dt.items.add(/** @type {File} */ (f.file)));
            this.input.files = dt.files;
        } catch (_) {}
        this._syncClearInput();
    }

    _syncClearInput() {
        if (!this.fieldName || this._destroyed) return;
        const inputWrapper = this.wrapper.closest('.input-wrapper');
        const searchRoot = (inputWrapper ? inputWrapper.parentElement : null)
            || this.wrapper.parentElement;
        if (!searchRoot) return;
        const clearInput = /** @type {HTMLInputElement|null} */ (searchRoot.querySelector(
            `input[data-filepond-clear="${this.fieldName}"]`
        ));
        if (!clearInput) return;

        const hasUserFile = this.files.some(f => f.file && !f.isDefault);
        const hasAnyFile = this.files.length > 0;

        if (hasUserFile) {
            this._hadFile = true;
            clearInput.value = '0';
        } else if (!hasAnyFile && this._ready && this._hadFile && !this._cropBusy) {
            // Everything (including the default) was removed → request a reset.
            clearInput.value = '1';
        } else {
            // Untouched default still present → no change.
            clearInput.value = '0';
        }
    }

    _loadDefault() {
        /** @type {string[]} */
        const urls = [];
        if (this.defaultFile) urls.push(this.defaultFile);
        if (this.defaultFiles.length) urls.push(...this.defaultFiles);
        if (!urls.length) {
            this._ready = true;
            return;
        }

        const loadOne = (/** @type {string} */ url) => fetch(url, { credentials: 'same-origin' })
            .then(r => r.ok ? r.blob() : Promise.reject(r.status))
            .then(blob => {
                const name  = /** @type {string} */ (url.split('/').pop()).split('?')[0] || 'file';
                const file  = new File([blob], name, { type: blob.type });
                const id    = Math.random().toString(36).slice(2);
                /** @type {AdminUploadEntry} */
                const entry = { id, file, url, name, isDefault: true };
                this.files.push(entry);
                this._renderFile(entry);
            })
            .catch(() => {});

        Promise.all(urls.map(loadOne)).finally(() => {
            this._syncInput();
            this._updateDropzoneVisibility();
            this._hadFile = this.files.length > 0;
            this._ready = true;
        });
    }

    /** @param {number} bytes */
    _formatSize(bytes) {
        if (bytes < 1024)    return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        if (bytes < 1073741824) return (bytes / 1048576).toFixed(1) + ' MB';
        return (bytes / 1073741824).toFixed(2) + ' GB';
    }

    destroy() {
        if (this._destroyed) return;
        this._destroyed = true;
        this._revokePreviews(this.files);
        if (this._pasteHandler) document.removeEventListener('paste', this._pasteHandler);
        clearTimeout(this._errorTimer);
        if (this.wrapper && this.wrapper.parentElement) {
            const parent = this.wrapper.parentElement;
            this.input.style.cssText = '';
            parent.insertBefore(this.input, this.wrapper);
            this.wrapper.remove();
        }
        if (this.manager) this.manager.instances.delete(this.input);
    }
}
