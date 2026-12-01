// @ts-check
/**
 * Media library detail panel of the active file (a bottom sheet on phones); __fluteMedia.detail(ctx) returns its controller.
 */
(function (global) {
    'use strict';

    var found = /** @type {FluteMediaRuntime|undefined} */ (global.__fluteMedia);

    if (!found || found.detail) return;
    var M = found;

    var t = M.t;
    var el = M.el;

    /** @param {FluteMediaDetailContext} ctx @returns {FluteMediaDetail} */
    M.detail = function (ctx) {
        var host = ctx.host;
        /** @type {FluteMediaItem|null} */
        var current = null;
        var token = 0;

        /** @param {HTMLElement} dl @param {string} label @param {string} value */
        function fact(dl, label, value) {
            if (!value) return;
            dl.appendChild(el('dt', '', label));
            dl.appendChild(el('dd', '', value));
        }

        /** @param {string} text */
        function copy(text) {
            var done = function () { ctx.status(t('copied')); };
            if (global.navigator.clipboard && global.isSecureContext) {
                global.navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text, done); });
            } else {
                fallbackCopy(text, done);
            }
        }

        /** @param {string} text @param {() => void} done */
        function fallbackCopy(text, done) {
            var area = /** @type {HTMLTextAreaElement} */ (el('textarea'));
            area.value = text;
            host.appendChild(area);
            area.select();
            try {
                document.execCommand('copy');
                done();
            } finally {
                area.remove();
            }
        }

        /** @param {string} label @param {string|undefined} value @param {boolean} multiline @param {string} hint @param {string} [placeholder] */
        function field(label, value, multiline, hint, placeholder) {
            var wrap = el('label', 'flute-mlib__label');
            wrap.appendChild(el('span', '', label));
            var input = /** @type {HTMLInputElement|HTMLTextAreaElement} */ (
                el(multiline ? 'textarea' : 'input', multiline ? 'flute-mlib__textarea' : 'flute-mlib__input')
            );
            if (!multiline) /** @type {HTMLInputElement} */ (input).type = 'text';
            input.value = value || '';
            input.maxLength = multiline ? 250 : 120;
            if (placeholder) input.placeholder = placeholder;
            wrap.appendChild(input);
            if (hint) wrap.appendChild(el('small', '', hint));
            return { wrap: wrap, input: input };
        }

        /** @param {FluteMediaItem} item */
        function usageBlock(item) {
            var box = el('div', 'flute-mlib__usage');
            box.appendChild(el('span', 'flute-mlib__usage-title', t('used_in')));
            var body = el('div', 'flute-mlib__chips');
            box.appendChild(body);
            if (!Array.isArray(item.usage)) return { box: box, body: body };
            fillUsage(body, item.usage);
            return { box: box, body: body };
        }

        /** @param {HTMLElement} body @param {string[]} usage */
        function fillUsage(body, usage) {
            body.replaceChildren();
            if (!usage.length) {
                body.appendChild(el('span', 'flute-mlib__muted', t('not_used')));
                return;
            }
            usage.forEach(function (place) { body.appendChild(el('span', 'flute-mlib__chip', place)); });
        }

        /** Focal point: click the preview; saved right away, "Center" clears it. @param {FluteMediaItem} item @param {HTMLElement} spot */
        function focusRow(item, spot) {
            var row = el('div', 'flute-mlib__focus-row');
            row.appendChild(el('span', 'flute-mlib__usage-title', t('focus_label')));
            var reset = M.button(t('focus_reset'), { cls: 'flute-mlib__btn--ghost flute-mlib__btn--sm' });
            reset.hidden = !item.focus;
            row.appendChild(reset);
            host.appendChild(row);
            host.appendChild(el('small', 'flute-mlib__muted flute-mlib__note', t('focus_hint')));
            var focus = /** @type {NonNullable<FluteMediaRuntime["focus"]>} */ (M.focus)({
                target: spot,
                focus: item.focus || null,
                onChange: function (value) {
                    M.api.focus(item.name, value).then(function (fresh) {
                        item.focus = fresh.focus;
                        reset.hidden = !fresh.focus;
                        ctx.onUpdated(fresh);
                        ctx.status(t('focus_saved'));
                    }, function (err) { ctx.status(err.message, true); });
                },
            });
            reset.addEventListener('click', function () { focus.reset(); });
        }

        /** @param {FluteMediaItem} item @param {FluteMediaFolder[]} folders */
        function folderField(item, folders) {
            var label = el('label', 'flute-mlib__label');
            label.appendChild(el('span', '', t('folder_label')));
            var wrap = el('span', 'flute-mlib__select');
            var input = /** @type {HTMLSelectElement} */ (el('select'));
            [{ path: '', count: 0 }].concat(folders).forEach(function (folder) {
                var opt = /** @type {HTMLOptionElement} */ (el('option', '', folder.path.split('/').join(' / ') || t('folder_root')));
                opt.value = folder.path;
                input.appendChild(opt);
            });
            input.value = item.folder || '';
            input.addEventListener('change', function () { ctx.onMove(item.name, input.value); });
            wrap.append(input, M.icon('chevron'));
            label.appendChild(wrap);
            return label;
        }

        /** @param {FluteMediaItem} item */
        function render(item) {
            var my = ++token;
            current = item;
            host.replaceChildren();
            host.hidden = false;
            host.setAttribute('aria-label', t('details'));

            var back = M.button(t('back'), { cls: 'flute-mlib__btn--ghost flute-mlib__back' });
            back.addEventListener('click', ctx.onClose);
            host.appendChild(back);

            var preview = el('div', 'flute-mlib__preview');
            var spot = el('span', 'flute-mlib__spot');
            var img = /** @type {HTMLImageElement} */ (el('img'));
            img.src = item.thumb || item.url;
            img.alt = item.alt || '';
            img.draggable = false;
            spot.appendChild(img);
            preview.appendChild(spot);
            host.appendChild(preview);
            if (M.focus) focusRow(item, spot);

            var dl = el('dl', 'flute-mlib__facts');
            fact(dl, t('dimensions'), M.fmt.dims(item));
            fact(dl, t('file_size'), M.fmt.size(item.size));
            fact(dl, t('type'), String(item.ext || '').toUpperCase());
            fact(dl, t('uploaded'), M.fmt.date(item.mtime));
            host.appendChild(dl);

            var title = field(t('name_label'), item.title, false, '', t('name_placeholder'));
            var alt = field(t('alt_label'), item.alt, true, t('alt_hint'));
            host.appendChild(title.wrap);
            host.appendChild(alt.wrap);

            function save() {
                var name = item.name;
                if (title.input.value.trim() === (item.title || '') && alt.input.value.trim() === (item.alt || '')) return;
                M.api.meta(name, alt.input.value, title.input.value).then(function (fresh) {
                    item.title = fresh.title;
                    item.alt = fresh.alt;
                    ctx.onUpdated(fresh);
                    ctx.status(t('saved'));
                }, function (err) { ctx.status(err.message, true); });
            }
            title.input.addEventListener('change', save);
            alt.input.addEventListener('change', save);
            // Enter in the title saves instead of bubbling to the grid/dialog.
            title.input.addEventListener('keydown', function (e) {
                if (/** @type {KeyboardEvent} */ (e).key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    save();
                }
            });

            var folders = ctx.folders();
            if (folders.length) host.appendChild(folderField(item, folders));

            var usage = usageBlock(item);
            host.appendChild(usage.box);

            var actions = el('div', 'flute-mlib__actions');
            var cropNote = null;
            if (M.crop && M.croppable && M.croppable(item)) {
                var cropBtn = M.button(t('crop'), { icon: 'crop' });
                if (M.config().canCrop) {
                    cropBtn.addEventListener('click', function () { ctx.onCrop(item); });
                } else {
                    // No image library on the server: say so instead of failing on click.
                    cropBtn.disabled = true;
                    cropNote = el('small', 'flute-mlib__muted flute-mlib__note', t('crop_unavailable'));
                }
                actions.appendChild(cropBtn);
            }
            var copyBtn = M.button(t('copy_url'), { icon: 'copy' });
            copyBtn.addEventListener('click', function () { copy(item.url); });
            var download = /** @type {HTMLAnchorElement} */ (el('a', 'flute-mlib__btn'));
            download.href = item.url;
            download.setAttribute('download', item.name);
            download.appendChild(M.icon('download'));
            download.appendChild(el('span', '', t('download')));
            var replaceBtn = M.button(t('replace'), { icon: 'replace' });
            var replaceInput = /** @type {HTMLInputElement} */ (el('input'));
            replaceInput.type = 'file';
            replaceInput.hidden = true;
            replaceInput.accept = '.' + (item.ext === 'jpeg' ? 'jpg,.jpeg' : item.ext === 'jpg' ? 'jpg,.jpeg' : item.ext);
            replaceBtn.addEventListener('click', function () { replaceInput.click(); });
            replaceInput.addEventListener('change', function () {
                var file = replaceInput.files && replaceInput.files[0];
                replaceInput.value = '';
                if (!file) return;
                var problem = M.validate(file, [/** @type {string} */ (item.ext)]);
                if (problem) {
                    ctx.status(problem, true);
                    return;
                }
                replaceBtn.disabled = true;
                ctx.status(t('uploading') + '…');
                M.api.replace(item.name, file, function (p) {
                    ctx.status(t('uploading') + ' ' + Math.round(p * 100) + '%');
                }).then(function (fresh) {
                    ctx.onUpdated(fresh);
                    ctx.status(t('replaced'));
                    render(fresh);
                }, function (err) {
                    replaceBtn.disabled = false;
                    ctx.status(err.message, true);
                });
            });
            var deleteBtn = M.button(t('delete'), { icon: 'delete', cls: 'flute-mlib__btn--danger' });
            actions.append(copyBtn, download, replaceBtn, deleteBtn, replaceInput);
            host.appendChild(actions);
            if (cropNote) host.appendChild(cropNote);

            var confirm = el('div', 'flute-mlib__confirm');
            confirm.hidden = true;
            confirm.setAttribute('role', 'alertdialog');
            confirm.appendChild(el('p', '', t('delete_title') + ' ' + t('delete_text')));
            var row = el('div');
            var no = M.button(t('cancel'));
            var yes = M.button(t('delete'), { cls: 'flute-mlib__btn--danger is-solid' });
            row.append(no, yes);
            confirm.appendChild(row);
            host.appendChild(confirm);

            deleteBtn.addEventListener('click', function () {
                confirm.hidden = false;
                no.focus();
            });
            no.addEventListener('click', function () {
                confirm.hidden = true;
                deleteBtn.focus();
            });
            yes.addEventListener('click', function () {
                yes.disabled = true;
                M.api.remove(item.name).then(function () {
                    ctx.status(t('deleted'));
                    ctx.onDeleted(item.name);
                }, function (err) {
                    yes.disabled = false;
                    confirm.hidden = true;
                    if (err.usage && err.usage.length) {
                        fillUsage(usage.body, err.usage);
                        blockDelete(deleteBtn);
                    }
                    ctx.status(err.message, true);
                });
            });

            if (Array.isArray(item.usage)) {
                if (item.usage.length) blockDelete(deleteBtn);
                return;
            }

            // The list payload has no usage: ask for it (and fresh facts) now.
            usage.body.appendChild(el('span', 'flute-mlib__muted', '…'));
            M.api.item(item.name).then(function (full) {
                if (my !== token) return;
                item.usage = full.usage || [];
                fillUsage(usage.body, item.usage);
                if (item.usage.length) blockDelete(deleteBtn);
            }, function () {
                if (my === token) usage.body.replaceChildren();
            });
        }

        /** @param {HTMLButtonElement} button */
        function blockDelete(button) {
            button.disabled = true;
            button.title = t('delete_blocked');
        }

        return {
            show: render,
            current: function () { return current; },
            hide: function () {
                current = null;
                token++;
                host.hidden = true;
                host.classList.remove('is-sheet');
                host.replaceChildren();
            },
        };
    };
})(window);
