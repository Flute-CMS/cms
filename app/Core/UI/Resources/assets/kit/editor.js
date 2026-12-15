// @ts-check
(function () {
    'use strict';

    var w = /** @type {any} */ (window);
    if (w.__fluteEditor) return;
    w.__fluteEditor = true;

    /**
     * @param {Element} root
     * @param {string} mode
     */
    function setMode(root, mode) {
        var field = root.querySelector(':scope > .textfield');
        var preview = root.querySelector('.editor__preview');
        // The preview keeps the text's height while it loads: the form below does not jump.
        if (mode === 'preview' && root instanceof HTMLElement && root.getAttribute('data-mode') !== 'preview' && field instanceof HTMLElement && preview instanceof HTMLElement) {
            root.style.setProperty('--editor-height', field.offsetHeight + 'px');
            preview.innerHTML = '<span class="spinner spinner--sm" aria-hidden="true"></span>';
        }
        root.setAttribute('data-mode', mode === 'preview' ? 'preview' : 'write');
        root.querySelectorAll('[data-editor-mode]').forEach(function (button) {
            button.setAttribute('aria-pressed', button.getAttribute('data-editor-mode') === mode ? 'true' : 'false');
        });
        if (mode !== 'preview') {
            var input = root.querySelector('textarea');
            if (input) input.focus();
        }
    }

    /**
     * @param {HTMLTextAreaElement} input
     * @param {Element} tool
     */
    function insert(input, tool) {
        var before = tool.getAttribute('data-before') || '';
        var after = tool.getAttribute('data-after') || '';
        var start = input.selectionStart;
        var end = input.selectionEnd;
        var picked = input.value.slice(start, end) || tool.getAttribute('data-sample') || '';
        var lead = '';
        if (tool.hasAttribute('data-block')) {
            var head = input.value.slice(0, start);
            lead = head === '' || /\n\n$/.test(head) ? '' : /\n$/.test(head) ? '\n' : '\n\n';
            if (after === '') {
                // a line prefix: every picked line gets it
                picked = picked.split('\n').join('\n' + before);
            }
        }
        input.setRangeText(lead + before + picked + after, start, end, 'end');
        var from = start + lead.length + before.length;
        input.setSelectionRange(from, from + picked.length);
        input.focus();
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target.closest('[data-editor-insert], [data-editor-mode]') : null;
        var root = target ? target.closest('[data-editor]') : null;
        if (!target || !root) return;
        if (target.hasAttribute('data-editor-mode')) {
            setMode(root, target.getAttribute('data-editor-mode') || 'write');

            return;
        }
        var input = root.querySelector('textarea');
        if (input instanceof HTMLTextAreaElement && !input.disabled) insert(input, target);
    });

    // A refused submit puts its error at the field: it must not stay behind the preview.
    document.addEventListener(
        'submit',
        function (event) {
            var form = event.target instanceof Element ? event.target : null;
            if (!form) return;
            form.querySelectorAll('[data-editor][data-mode="preview"]').forEach(function (root) {
                setMode(root, 'write');
            });
        },
        true
    );

    /** @param {Element} root @returns {HTMLTextAreaElement|null} */
    function areaOf(root) {
        var input = root.querySelector('textarea');
        return input instanceof HTMLTextAreaElement ? input : null;
    }

    /** @param {Element} root */
    function token(root) {
        var form = root.closest('form');
        var field = form ? form.querySelector('input[name="_csrf_token"]') : null;
        if (field instanceof HTMLInputElement && field.value) return field.value;
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    /** @param {Element} root @param {string} message */
    function fail(root, message) {
        var area = areaOf(root);
        var slot = area && area.name ? root.querySelector('[data-field-error="' + area.name + '"]') : null;
        if (slot) {
            slot.textContent = message;
            slot.setAttribute('data-visible', '');
        }
    }

    /** @param {Element} root @param {File} file */
    function upload(root, file) {
        var url = root.getAttribute('data-editor-upload-url');
        var area = areaOf(root);
        if (!url || !area || !/^image\//.test(file.type)) return;
        var max = Number(root.getAttribute('data-editor-upload-max') || '4');
        var name = (file.name || 'image').replace(/\.[a-z0-9]+$/i, '').replace(/[\[\]\n]/g, ' ').slice(0, 60) || 'image';
        var mark = '![' + (root.getAttribute('data-editor-uploading') || '…') + ' ' + name + ']()';
        var at = area.selectionStart;
        area.setRangeText(mark, at, area.selectionEnd, 'end');
        area.dispatchEvent(new Event('input', { bubbles: true }));
        const field = area;
        /** @param {string} text */
        var put = function (text) {
            field.value = field.value.replace(mark, text);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        };
        if (file.size > max * 1024 * 1024) {
            put('');
            fail(root, root.getAttribute('data-editor-too-big') || 'max ' + max + ' MB');
            return;
        }
        var body = new FormData();
        body.append('image', file);
        body.append('_csrf_token', token(root));
        fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-Token': token(root), 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok || !data || typeof data.url !== 'string') throw new Error((data && data.error) || String(response.status));
                    put('![' + name + '](' + data.url + ')');
                });
            })
            .catch(function (error) {
                put('');
                fail(root, error instanceof Error ? error.message : String(error));
            });
    }

    document.addEventListener('click', function (event) {
        var pick = event.target instanceof Element ? event.target.closest('[data-editor-pick]') : null;
        var root = pick ? pick.closest('[data-editor]') : null;
        var input = root ? root.querySelector('[data-editor-file]') : null;
        if (input instanceof HTMLInputElement) input.click();
    });

    document.addEventListener('change', function (event) {
        var input = event.target instanceof HTMLInputElement && event.target.hasAttribute('data-editor-file') ? event.target : null;
        var root = input ? input.closest('[data-editor]') : null;
        if (!input || !root || !input.files) return;
        const host = root;
        Array.prototype.slice.call(input.files, 0, 5).forEach(function (/** @type {File} */ file) {
            upload(host, file);
        });
        input.value = '';
    });

    document.addEventListener('paste', function (event) {
        var area = event.target instanceof HTMLTextAreaElement ? event.target : null;
        var root = area ? area.closest('[data-editor][data-editor-upload-url]') : null;
        var files = event.clipboardData ? Array.prototype.slice.call(event.clipboardData.files) : [];
        var images = files.filter(function (/** @type {File} */ f) { return /^image\//.test(f.type); });
        if (!root || images.length === 0) return;
        event.preventDefault();
        const host = root;
        images.slice(0, 5).forEach(function (/** @type {File} */ file) { upload(host, file); });
    });

    document.addEventListener('dragover', function (event) {
        var root = event.target instanceof Element ? event.target.closest('[data-editor][data-editor-upload-url]') : null;
        if (root && event.dataTransfer && Array.prototype.indexOf.call(event.dataTransfer.types, 'Files') !== -1) event.preventDefault();
    });

    document.addEventListener('drop', function (event) {
        var root = event.target instanceof Element ? event.target.closest('[data-editor][data-editor-upload-url]') : null;
        var files = event.dataTransfer ? Array.prototype.slice.call(event.dataTransfer.files) : [];
        if (!root || files.length === 0) return;
        event.preventDefault();
        const host = root;
        var area = areaOf(host);
        if (area) area.focus();
        files.slice(0, 5).forEach(function (/** @type {File} */ file) { upload(host, file); });
    });
})();
