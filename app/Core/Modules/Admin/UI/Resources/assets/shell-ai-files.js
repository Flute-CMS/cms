// @ts-check
/**
 * Images attached to the message being written. They ride along as data URLs, so there is no upload endpoint or orphan cleanup; 4 MB each is the cap.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIFiles) {
        return;
    }

    var MAX_IMAGE = 4 * 1024 * 1024;

    /** @param {FluteAIFilesDeps} deps */
    function create(deps) {
        var app = deps.app;
        var input = deps.input;
        var on = deps.on;
        var T = deps.T;
        var parts = deps.parts;
        var store = deps.store;
        var changed = deps.onChange;
        /** @type {Array<{name: string, type: string, data: string}>} */
        var pending = [];
        const filesEl = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-files]'));
        var fileInput = /** @type {HTMLInputElement|null} */ (app.querySelector('[data-ai-file]'));

        function render() {
            if (!filesEl) { return; }
            parts.clear(filesEl);
            filesEl.hidden = pending.length === 0;
            pending.forEach(function (img, index) {
                var chip = doc.createElement('span');
                chip.className = 'flute-aip__file';
                var thumb = doc.createElement('img');
                thumb.src = img.data;
                thumb.alt = img.name || '';
                thumb.setAttribute('data-lightbox', 'ai-pending');
                chip.appendChild(thumb);
                var name = doc.createElement('small');
                name.textContent = store.trim40(img.name || '');
                chip.appendChild(name);
                var off = parts.toolButton('flute-aip__file-off', T.attachRemove || '', parts.ICONS.x);
                off.addEventListener('click', function () {
                    pending.splice(index, 1);
                    render();
                    changed();
                });
                chip.appendChild(off);
                filesEl.appendChild(chip);
            });
        }

        /** @param {string} text */
        function note(text) {
            if (!filesEl) { return; }
            var el = doc.createElement('span');
            el.className = 'flute-aip__file-note';
            el.textContent = text;
            filesEl.appendChild(el);
            filesEl.hidden = false;
            global.setTimeout(function () { el.remove(); render(); }, 4000);
        }

        function add(/** @type {File|null} */ file) {
            if (!file) { return; }
            if (file.type.indexOf('image/') !== 0) {
                note(T.attachOnlyImages || '');
                return;
            }
            if (file.size > MAX_IMAGE) {
                note(T.attachTooBig || '');
                return;
            }
            var reader = new FileReader();
            reader.onload = function () {
                pending.push({ name: file.name || 'image', type: file.type, data: String(reader.result) });
                render();
                changed();
            };
            reader.readAsDataURL(file);
        }

        app.querySelectorAll('[data-ai-attach]').forEach(function (/** @type {Element} */ btn) {
            on(btn, 'click', function () { if (fileInput) { fileInput.click(); } });
        });
        app.querySelectorAll('[data-ai-attach-library]').forEach(function (/** @type {Element} */ btn) {
            on(btn, 'click', function () {
                if (!global.FluteMediaLibrary) { return; }
                global.FluteMediaLibrary.pick({ multiple: true, accept: ['png', 'jpg', 'webp', 'gif'] }).then(function (items) {
                    (items || []).forEach(function (/** @type {{ url: string, name: string }} */ item) {
                        global.fetch(item.url, { credentials: 'same-origin' })
                            .then(function (r) { return r.ok ? r.blob() : null; })
                            .then(function (blob) { if (blob) { add(new File([blob], item.name, { type: blob.type })); } })
                            .catch(function () { /* unreachable file: it is simply not attached */ });
                    });
                });
            });
        });
        if (fileInput) {
            var picker = fileInput;
            on(picker, 'change', function () {
                Array.prototype.slice.call(picker.files || []).forEach(add);
                picker.value = '';
            });
        }
        // Paste and drop are how images actually arrive — a screenshot goes to
        // the clipboard, not through a file picker.
        on(input, 'paste', function (/** @type {ClipboardEvent} */ e) {
            var items = (e.clipboardData && e.clipboardData.items) || [];
            for (var i = 0; i < items.length; i++) {
                if (items[i].kind === 'file') { add(items[i].getAsFile()); }
            }
        });
        on(app, 'dragover', function (/** @type {DragEvent} */ e) {
            if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0) {
                e.preventDefault();
                app.classList.add('is-dropping');
            }
        });
        on(app, 'dragleave', function (/** @type {DragEvent} */ e) {
            if (e.target === app) { app.classList.remove('is-dropping'); }
        });
        on(app, 'drop', function (/** @type {DragEvent} */ e) {
            if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) { return; }
            e.preventDefault();
            app.classList.remove('is-dropping');
            Array.prototype.slice.call(e.dataTransfer.files).forEach(add);
        });

        return {
            count: function () { return pending.length; },
            payload: function () { return pending.map(function (img) { return { type: img.type, data: img.data }; }); },
            pop: function () { pending.pop(); render(); },
            clear: function () { pending = []; render(); },
        };
    }

    global.FluteAIFiles = { create: create };
})(window);
