// @ts-check
/**
 * Media library uploads: file input, drop onto the dialog, paste, or by URL. Files are checked here first and again on the server.
 */
(function (global) {
    'use strict';

    var found = /** @type {FluteMediaRuntime|undefined} */ (global.__fluteMedia);

    if (!found || found.uploader) return;
    var M = found;

    var t = M.t;
    var el = M.el;

    /** @param {FluteMediaUploaderContext} ctx @returns {FluteMediaUploader} */
    M.uploader = function (ctx) {
        var queue = Promise.resolve();
        var depth = 0;
        var done = 0;

        /** @param {string} label @param {string} preview */
        function placeholder(label, preview) {
            ctx.grid.dropState();
            var node = el('div', 'flute-mlib__tile is-uploading');
            node.setAttribute('data-upload', '');
            node.setAttribute('aria-busy', 'true');
            var thumb = el('span', 'flute-mlib__thumb');
            if (preview) {
                var img = /** @type {HTMLImageElement} */ (el('img'));
                img.src = preview;
                img.alt = '';
                thumb.appendChild(img);
            }
            var bar = el('span', 'flute-mlib__progress');
            bar.appendChild(el('i'));
            thumb.appendChild(bar);
            node.appendChild(thumb);
            var cap = el('span', 'flute-mlib__cap');
            cap.appendChild(el('span', 'flute-mlib__name', label));
            cap.appendChild(el('span', 'flute-mlib__meta', t('uploading') + '…'));
            node.appendChild(cap);
            ctx.list.insertBefore(node, ctx.list.firstChild);
            return node;
        }

        /** @param {HTMLElement} node @param {number} fraction */
        function progress(node, fraction) {
            var bar = /** @type {HTMLElement|null} */ (node.querySelector('.flute-mlib__progress i'));
            if (bar) bar.style.setProperty('--p', String(Math.max(0.04, Math.min(1, fraction))));
            var meta = node.querySelector('.flute-mlib__meta');
            if (meta) meta.textContent = t('uploading') + ' ' + Math.round(fraction * 100) + '%';
        }

        /** @param {HTMLElement} node @param {string} message @param {string} [preview] */
        function fail(node, message, preview) {
            if (preview) {
                var img = /** @type {HTMLImageElement|null} */ (node.querySelector('.flute-mlib__thumb img'));
                var release = function () { global.URL.revokeObjectURL(preview); };
                // The decoded preview stays on screen after its URL is released.
                if (img && !img.complete) {
                    img.addEventListener('load', release, { once: true });
                    img.addEventListener('error', release, { once: true });
                } else release();
            }
            node.classList.remove('is-uploading');
            node.classList.add('is-failed');
            node.removeAttribute('aria-busy');
            var bar = node.querySelector('.flute-mlib__progress');
            if (bar) bar.remove();
            var thumb = node.querySelector('.flute-mlib__thumb');
            if (thumb && !thumb.querySelector('img')) thumb.appendChild(M.icon('error'));
            var meta = node.querySelector('.flute-mlib__meta');
            if (meta) meta.textContent = message;
            node.title = message;
            // A failed row goes away on click; it never blocks the grid.
            node.addEventListener('click', function () { node.remove(); }, { once: true });
            ctx.status(message, true);
        }

        /** @param {HTMLElement} node @param {FluteMediaItem} item @param {string} preview */
        function finish(node, item, preview) {
            if (preview) global.URL.revokeObjectURL(preview);
            ctx.grid.insert(item, node);
            if (item.duplicate) ctx.status(t('duplicate'));
            else ctx.status(t('uploaded_n', { count: ++done }));
            ctx.onUploaded(item);
        }

        /** @param {File} file */
        function one(file) {
            var problem = M.validate(file, ctx.accept);
            var preview = problem ? '' : global.URL.createObjectURL(file);
            var node = placeholder(file.name || 'image', preview);
            if (problem) {
                fail(node, problem);
                return Promise.resolve();
            }
            return M.api.upload(file, ctx.accept, function (p) { progress(node, p * 0.95); }, ctx.folder()).then(
                function (item) {
                    var base = String(file.name || '').replace(/\.[^.]+$/, '').trim();

                    // The server stores a random name: the original one becomes the title, so the file is recognisable later.
                    if (item.title || !base || item.duplicate) return finish(node, item, preview);

                    return M.api.meta(item.name, item.alt || '', base.slice(0, 120)).then(
                        function (named) { finish(node, named || item, preview); },
                        function () { finish(node, item, preview); },
                    );
                },
                function (err) { fail(node, err.message, preview); },
            );
        }

        /** @param {FileList|File[]} list */
        function files(list) {
            var arr = Array.prototype.slice.call(list || []);
            done = 0;
            arr.forEach(function (file) {
                queue = queue.then(function () { return one(file); });
            });
            return queue;
        }

        /** @param {string} url */
        function fromUrl(url) {
            var node = placeholder(url.replace(/^https?:\/\//, '').slice(0, 80), '');
            progress(node, 0.3);
            return M.api.uploadUrl(url, ctx.accept, ctx.folder()).then(
                function (item) { finish(node, item, ''); },
                function (err) { fail(node, err.message); },
            );
        }

        /** @param {DragEvent} e */
        function hasFiles(e) {
            var types = e.dataTransfer && e.dataTransfer.types;
            return !!types && Array.prototype.indexOf.call(types, 'Files') >= 0;
        }

        var root = ctx.root;

        root.addEventListener('dragenter', function (e) {
            if (!hasFiles(e)) return;
            e.preventDefault();
            depth++;
            root.classList.add('is-dragging');
        });
        root.addEventListener('dragover', function (e) {
            if (!hasFiles(e)) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy';
        });
        root.addEventListener('dragleave', function (e) {
            if (!hasFiles(e)) return;
            depth = Math.max(0, depth - 1);
            if (!depth) root.classList.remove('is-dragging');
        });
        root.addEventListener('drop', function (e) {
            if (!hasFiles(e)) return;
            e.preventDefault();
            depth = 0;
            root.classList.remove('is-dragging');
            if (e.dataTransfer) files(e.dataTransfer.files);
        });
        root.addEventListener('paste', function (e) {
            var data = e.clipboardData;
            var pasted = data ? Array.prototype.slice.call(data.files || []) : [];
            if (!pasted.length) return;
            e.preventDefault();
            files(pasted);
        });

        return { files: files, fromUrl: fromUrl };
    };
})(window);
