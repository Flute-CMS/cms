// @ts-check
/**
 * Media library folders: the path, the subfolders, creating, renaming and removing them, and tiles dragged into them.
 */
(function (global) {
    'use strict';

    var found = /** @type {FluteMediaRuntime|undefined} */ (global.__fluteMedia);

    if (!found || found.folders) return;
    var M = found;

    var t = M.t;
    var el = M.el;
    var DRAG_TYPE = 'application/x-flute-media';

    /** @param {string} path */
    function nameOf(path) {
        return path.slice(path.lastIndexOf('/') + 1);
    }

    /** @param {string} path */
    function parentOf(path) {
        return path.slice(0, Math.max(path.lastIndexOf('/'), 0));
    }

    /** @param {FluteMediaFoldersContext} ctx @returns {FluteMediaFolders} */
    M.folders = function (ctx) {
        var state = ctx.state;
        /** @type {FluteMediaFolder[]} */
        var all = [];

        var row = el('div', 'flute-mlib__path');
        var crumbs = el('nav', 'flute-mlib__crumbs');
        crumbs.setAttribute('aria-label', t('folder_label'));
        var rename = M.button('', { icon: 'rename', title: t('folder_rename'), cls: 'flute-mlib__btn--ghost flute-mlib__btn--icon' });
        var remove = M.button('', { icon: 'delete', title: t('folder_delete'), cls: 'flute-mlib__btn--ghost flute-mlib__btn--icon' });
        var add = M.button(t('folder_new'), { icon: 'folder_new', title: t('folder_new'), cls: 'flute-mlib__btn--ghost' });
        row.append(crumbs, rename, remove, add);

        var form = /** @type {HTMLFormElement} */ (el('form', 'flute-mlib__folder-form'));
        form.hidden = true;
        var chips = el('div', 'flute-mlib__folders');
        ctx.host.append(row, form, chips);

        /** @param {string} path @param {boolean} [quiet] keeps the files in place: only the path changed */
        function open(path, quiet) {
            state.folder = path;
            closeForm();
            render();
            if (!quiet) ctx.onOpen();
        }

        /** @param {HTMLElement} node @param {string} path */
        function target(node, path) {
            node.addEventListener('dragover', function (e) {
                if (!e.dataTransfer || e.dataTransfer.types.indexOf(DRAG_TYPE) < 0 || path === state.folder) return;
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                node.classList.add('is-over');
            });
            node.addEventListener('dragleave', function () { node.classList.remove('is-over'); });
            node.addEventListener('drop', function (e) {
                var names = e.dataTransfer ? e.dataTransfer.getData(DRAG_TYPE) : '';
                node.classList.remove('is-over');
                if (!names || path === state.folder) return;
                e.preventDefault();
                move(names.split(','), path);
            });
        }

        /** @param {string} path @param {string} label @param {boolean} last */
        function crumb(path, label, last) {
            var node = /** @type {HTMLButtonElement} */ (el('button', 'flute-mlib__crumb', label));
            node.type = 'button';
            if (last) node.setAttribute('aria-current', 'true');
            node.addEventListener('click', function () { if (!last) open(path); });
            target(node, path);
            return node;
        }

        function render() {
            var parts = state.folder ? state.folder.split('/') : [];
            crumbs.replaceChildren(crumb('', t('folder_root'), !parts.length));
            parts.forEach(function (part, i) {
                crumbs.append(M.icon('next'), crumb(parts.slice(0, i + 1).join('/'), part, i === parts.length - 1));
            });
            rename.hidden = remove.hidden = !parts.length;
            add.hidden = parts.length >= (M.config().folderDepth || 5);

            var inside = all.filter(function (f) { return f.path !== '' && parentOf(f.path) === state.folder; });
            chips.hidden = !inside.length;
            chips.replaceChildren();
            inside.forEach(function (folder) {
                var chip = /** @type {HTMLButtonElement} */ (el('button', 'flute-mlib__folder'));
                chip.type = 'button';
                chip.title = nameOf(folder.path);
                chip.append(
                    M.icon('folder'),
                    el('span', 'flute-mlib__folder-name', nameOf(folder.path)),
                    el('span', 'flute-mlib__folder-count', String(folder.count)),
                );
                chip.addEventListener('click', function () { open(folder.path); });
                target(chip, folder.path);
                chips.appendChild(chip);
            });
        }

        function closeForm() {
            form.hidden = true;
            form.replaceChildren();
            form.onsubmit = null;
        }

        /** @param {'create'|'rename'|'delete'} action @param {string} path @param {string} name */
        function send(action, path, name) {
            return M.api.folder(action, path, name).then(function (tree) {
                all = tree.folders;
                open(tree.path, action === 'rename');
            }, function (err) { ctx.status(err.message, true); });
        }

        /** @param {HTMLElement[]} lead @param {HTMLButtonElement} submit @param {() => void} onSubmit */
        function showForm(lead, submit, onSubmit) {
            var cancel = M.button(t('cancel'), { cls: 'flute-mlib__btn--ghost' });
            submit.type = 'submit';
            cancel.addEventListener('click', function () { closeForm(); add.focus(); });
            form.replaceChildren.apply(form, /** @type {Node[]} */ (lead.concat([submit, cancel])));
            form.onsubmit = function (e) {
                e.preventDefault();
                onSubmit();
            };
            form.hidden = false;
        }

        /** @param {'create'|'rename'} action @param {string} value @param {string} label */
        function askName(action, value, label) {
            var input = /** @type {HTMLInputElement} */ (el('input', 'flute-mlib__input'));
            input.maxLength = 60;
            input.required = true;
            input.value = value;
            input.placeholder = t('folder_name');
            input.setAttribute('aria-label', t('folder_name'));
            showForm([input], M.button(label, { cls: 'flute-mlib__btn--primary' }), function () {
                var name = input.value.trim();
                if (name) send(action, state.folder, name);
            });
            input.focus();
            input.select();
        }

        add.addEventListener('click', function () { askName('create', '', t('folder_create')); });
        rename.addEventListener('click', function () { askName('rename', nameOf(state.folder), t('folder_save')); });
        remove.addEventListener('click', function () {
            var text = el('span', 'flute-mlib__folder-ask', t('folder_delete_text', { name: nameOf(state.folder) }));
            var yes = M.button(t('delete'), { cls: 'flute-mlib__btn--danger is-solid' });
            showForm([text], yes, function () { send('delete', state.folder, ''); });
            yes.focus();
        });

        /** @param {string[]} names @param {string} path */
        function move(names, path) {
            return M.api.move(names, path).then(function (tree) {
                all = tree.folders;
                render();
                ctx.onMoved(names, path);
                ctx.status(t('folder_moved', { name: path ? nameOf(path) : t('folder_root') }));
            }, function (err) { ctx.status(err.message, true); });
        }

        render();

        return {
            move: move,
            list: function () { return all; },
            closeForm: function () {
                var was = !form.hidden;
                closeForm();
                return was;
            },
            /** Files came or went: the counts are asked again. */
            refresh: function () {
                M.api.folders('').then(function (tree) {
                    all = tree.folders;
                    render();
                }, function () {});
            },
            /** @param {string} of the file whose folder opens first */
            load: function (of) {
                return M.api.folders(of).then(function (tree) {
                    all = tree.folders;
                    open(tree.path);
                }, function () { open(''); });
            },
            /** @param {DragEvent} e @param {string} name */
            drag: function (e, name) {
                if (!e.dataTransfer) return;
                var names = state.multiple && state.selected.has(name) ? Array.from(state.selected.keys()) : [name];
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData(DRAG_TYPE, names.join(','));
            },
        };
    };
})(window);
