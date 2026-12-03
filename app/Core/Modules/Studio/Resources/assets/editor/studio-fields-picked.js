// @ts-check
/** Image and icon fields: preview, name, Replace and clear; media library or icon picker. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.picked) return;

    var doc = global.document;
    // What the server keeps for an image field (Sections SettingsValidator).
    var IMAGE_ACCEPT = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
    var seq = 0;
    /** Titles of images picked in this session; a stored path alone has only the server's random name. @type {Record<string, string>} */
    var titles = {};

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    function id() {
        return 'studio-picked-' + ++seq;
    }

    /**
     * Preview + name + Replace + clear when set; one Choose… button when empty.
     * Image = media library, icon = icon picker.
     * @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange @param {'image' | 'icon'} kind
     */
    function control(field, value, onChange, kind) {
        var current = value === null || value === undefined ? '' : String(value);
        var row = node('div', 'studio-field__row studio-picked');
        var preview = node('span', 'studio-picked__preview');
        var caption = node('span', 'studio-picked__name');
        var open = /** @type {HTMLButtonElement} */ (node('button', 'button button--sm button--secondary'));
        var clear = S.controls.iconButton({ icon: 'close', tip: S.t('tip.clear'), onClick: function () { set(''); } });
        var icons = /** @type {any} */ (global).FluteIconPicker;

        function paint() {
            var shown = current;

            preview.replaceChildren();
            open.replaceChildren();
            caption.textContent = !current ? '' : kind === 'icon' && icons ? icons.label(current) : titles[current] || S.t('fields.image');
            if (current) open.appendChild(node('span', '', S.t('tip.replace')));
            else open.append(S.icon(kind === 'image' ? 'image' : 'shape'), node('span', '', S.t('fields.choose_' + kind)));
            row.toggleAttribute('data-empty', !current);
            // A required picker is never emptied: the server would refuse ''.
            clear.hidden = !current || !!field.readonly || !!field.required;
            if (current && kind === 'image') {
                var img = /** @type {HTMLImageElement} */ (node('img'));

                img.src = String((S.boot.urls && S.boot.urls.base) || '/').replace(/\/?$/, '/') + current.replace(/^\/+/, '');
                img.alt = '';
                img.addEventListener('load', function () {
                    if (current === shown && !titles[current]) caption.textContent = S.t('fields.image_size', { w: img.naturalWidth, h: img.naturalHeight });
                });
                // The file was deleted from the library: say so instead of a broken picture.
                img.addEventListener('error', function () {
                    if (current !== shown) return;
                    preview.replaceChildren(S.icon('image'));
                    caption.textContent = S.t('fields.image_missing');
                });
                preview.appendChild(img);
            }
            if (current && kind === 'icon' && icons) {
                // The engine's icon system hands over its own SVG; parsed, never authored here.
                icons.svg(current).then(function (/** @type {string} */ svg) {
                    var parsed = svg ? new DOMParser().parseFromString(svg, 'image/svg+xml').documentElement : null;

                    if (current === shown && parsed && parsed.nodeName.toLowerCase() === 'svg') preview.replaceChildren(doc.importNode(parsed, true));
                });
            }
        }
        function set(/** @type {string} */ next) {
            if (next === current || S.fields.check(field, next)) return;
            current = next;
            paint();
            onChange(current);
        }
        open.type = 'button';
        open.classList.add('studio-field__pick');
        caption.id = id();
        open.addEventListener('click', function () {
            if (kind === 'image' && global.FluteMediaLibrary) {
                global.FluteMediaLibrary.pick({ accept: IMAGE_ACCEPT, current: current }).then(function (item) {
                    var path = item && item.path ? String(item.path).replace(/^\/+/, '') : '';

                    if (!item || !path) return;
                    if (item.title) titles[path] = String(item.title);
                    if (path === current) paint();
                    set(path);
                });
            } else if (kind === 'icon' && icons) {
                icons.pick({ current: current, package: 'sl.linear' }).then(function (/** @type {any} */ item) {
                    if (item) set(String(item.path || ''));
                });
            }
        });
        row.append(preview, caption, open, clear);
        paint();
        var root = S.fields.shell(field, row, open);
        var name = /** @type {HTMLElement} */ (root.querySelector('label'));

        name.id = id();
        open.setAttribute('aria-labelledby', name.id + ' ' + caption.id);

        return root;
    }

    /**
     * A private file (a «Download» block): «Upload a file» opens the system picker, the file goes to the core's
     * upload (it answers the stored id), «Replace» keeps the previous id for the audit.
     * @param {any} field @param {unknown} value @param {(v: unknown) => void} onChange
     */
    function file(field, value, onChange) {
        var current = value === null || value === undefined ? '' : String(value);
        var row = node('div', 'studio-field__row studio-picked');
        var caption = node('span', 'studio-picked__name', current ? S.t('fields.file_set') : '');
        var open = /** @type {HTMLButtonElement} */ (node('button', 'button button--sm button--secondary studio-field__pick'));
        var input = /** @type {HTMLInputElement} */ (node('input'));

        open.type = 'button';
        input.type = 'file';
        input.hidden = true;
        function label() {
            open.replaceChildren(node('span', '', current ? S.t('tip.replace') : S.t('fields.choose_file')));
        }
        open.addEventListener('click', function () { input.click(); });
        input.addEventListener('change', function () {
            var picked = input.files && input.files[0];
            if (!picked) return;
            var form = new FormData();
            // The meta tag carries the token the server last handed out (wire refreshes it); boot keeps the first one.
            var token = doc.querySelector('meta[name="csrf-token"]');

            form.append('file', picked);
            form.append('replaces', current);
            caption.textContent = S.t('fields.file_uploading');
            open.disabled = true;
            fetch(String((S.boot.urls && S.boot.urls.download_upload) || ''), {
                method: 'POST',
                body: form,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': (token && token.getAttribute('content')) || S.boot.csrf },
            })
                // A proxy's HTML error page is no answer: the generic failure line, not the parser's message.
                .then(function (r) {
                    var fresh = r.headers.get('X-CSRF-Token');

                    if (fresh && token) token.setAttribute('content', fresh);

                    return r.json().catch(function () { return null; }).then(function (/** @type {any} */ body) { return { ok: r.ok, body: body }; });
                })
                .then(function (/** @type {{ok: boolean, body: any}} */ res) {
                    if (!res.ok || !res.body || !res.body.id) throw new Error((res.body && res.body.error) || '');
                    current = String(res.body.id);
                    caption.textContent = String(res.body.name || S.t('fields.file_set'));
                    label();
                    onChange(current);
                })
                .catch(function (/** @type {Error} */ e) { caption.textContent = e.message || S.t('fields.file_failed'); })
                .finally(function () { open.disabled = false; input.value = ''; });
        });
        label();
        row.append(caption, open, input);

        return S.fields.shell(field, row, open);
    }

    S.picked = { control: control, file: file };
})(window);
