// @ts-check

(function () {
    'use strict';

    /**
     * File rows of an upload field: preview, actions and drag reordering. Copied onto UploadInstance by file-upload.js.
     *
     * @global
     */
    class UploadRenderMixin {
        /**
         * @this {FluteUploadHost}
         * @param {FluteUploadEntry} entry
         */
        _renderFile(entry) {
            const li = document.createElement('li');
            li.className = 'fu-item';
            li.dataset.id = entry.id;
            if (this.multiple) {
                li.draggable = true;
                this._bindReorder(li);
            }

            const isImg = entry.file
                ? entry.file.type.startsWith('image/')
                : /\.(jpg|jpeg|png|gif|webp|svg|bmp|avif)(\?.*)?$/i.test(entry.url || '');

            const thumb = document.createElement('div');
            thumb.className = 'fu-item__thumb';

            if (isImg) {
                const img = document.createElement('img');
                img.alt = '';
                img.loading = 'lazy';
                if (entry.file) {
                    const reader = new FileReader();
                    reader.onload = () => { img.src = /** @type {string} */ (reader.result); };
                    reader.readAsDataURL(entry.file);
                } else {
                    img.src = entry.url || '';
                }
                thumb.appendChild(img);
            } else {
                thumb.classList.add('fu-item__thumb--file');
                const ext = ((entry.name || '').split('.').pop() || '').slice(0, 4).toUpperCase();
                thumb.innerHTML =
                    '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true">' +
                        '<path d="M213.66,82.34l-56-56A8,8,0,0,0,152,24H56A16,16,0,0,0,40,40V216a16,16,0,0,0,16,16H200a16,16,0,0,0,16-16V88A8,8,0,0,0,213.66,82.34ZM160,51.31,188.69,80H160ZM200,216H56V40h88V88a8,8,0,0,0,8,8h48V216Z"/>' +
                    '</svg>';
                if (ext) {
                    const badge = document.createElement('span');
                    badge.className = 'fu-item__ext';
                    badge.textContent = ext;
                    thumb.appendChild(badge);
                }
            }

            const info = document.createElement('div');
            info.className = 'fu-item__info';

            const nameEl = document.createElement('span');
            nameEl.className = 'fu-item__name';
            nameEl.textContent = entry.name
                || (entry.url ? (entry.url.split('/').pop() || '').split('?')[0] : 'file');
            nameEl.title = nameEl.textContent;
            info.appendChild(nameEl);

            const meta = document.createElement('span');
            meta.className = 'fu-item__meta';
            /** @type {string[]} */
            const parts = [];
            if (entry.file && entry.file.size) parts.push(this._formatSize(entry.file.size));
            const typeLabel = entry.file ? ((entry.file.type || '').split('/').pop() || '') : '';
            if (typeLabel) parts.push(typeLabel.toUpperCase());
            meta.textContent = parts.join(' • ');
            if (parts.length) info.appendChild(meta);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'fu-item__remove';
            removeBtn.setAttribute('aria-label', this._t('def.remove', 'Remove'));
            removeBtn.dataset.translate = 'def.remove';
            removeBtn.dataset.translateAttribute = 'aria-label';
            removeBtn.innerHTML =
                '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true">' +
                    '<path d="M205.66,194.34a8,8,0,0,1-11.32,11.32L128,139.31,61.66,205.66a8,8,0,0,1-11.32-11.32L116.69,128,50.34,61.66A8,8,0,0,1,61.66,50.34L128,116.69l66.34-66.35a8,8,0,0,1,11.32,11.32L139.31,128Z"/>' +
                '</svg>';
            removeBtn.addEventListener('click', e => { e.stopPropagation(); this._removeFile(entry.id); });

            li.appendChild(thumb);
            li.appendChild(info);
            li.appendChild(removeBtn);
            this.fileList.appendChild(li);

            const idx = this._batchIndex || 0;
            this._batchIndex = idx + 1;
            if (idx > 0) li.style.transitionDelay = (idx * 50) + 'ms';

            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    li.classList.add('fu-item--in');
                    setTimeout(() => { li.style.transitionDelay = ''; }, 400 + idx * 50);
                });
            });
        }

        /**
         * @this {FluteUploadHost}
         * @param {HTMLElement} li
         */
        _bindReorder(li) {
            li.addEventListener('dragstart', e => {
                li.classList.add('fu-item--dragging');
                if (!e.dataTransfer) return;
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', li.dataset.id || ''); } catch (_) {}
            });
            li.addEventListener('dragend', () => {
                li.classList.remove('fu-item--dragging');
                this.fileList.querySelectorAll('.fu-item').forEach(el => el.classList.remove('fu-item--drop-target'));
            });
            li.addEventListener('dragover', e => {
                e.preventDefault();
                const dragging = this.fileList.querySelector('.fu-item--dragging');
                if (!dragging || dragging === li) return;
                const rect = li.getBoundingClientRect();
                const after = (e.clientY - rect.top) > rect.height / 2;
                if (li.parentNode) li.parentNode.insertBefore(dragging, after ? li.nextSibling : li);
            });
            li.addEventListener('drop', e => {
                e.preventDefault();
                this._commitReorder();
            });
        }

        /** @this {FluteUploadHost} */
        _commitReorder() {
            const order = Array.from(this.fileList.querySelectorAll('.fu-item')).map(el => /** @type {HTMLElement} */ (el).dataset.id || '');
            this.files.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
            this._syncInput();
        }
    }

    window.UploadRenderMixin = UploadRenderMixin;
})();
