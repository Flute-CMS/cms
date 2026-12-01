// @ts-check
/**
 * Placeholder tokens while typing: typed placeholders turn into chips, and the picker menu opened by `{` or the toolbar button.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});

    /** @param {string} key @param {string} fallback */
    function t(key, fallback) {
        var i18n = RT.i18n;
        return (i18n && i18n[key]) || fallback;
    }

    /**
     * @param {any} editor
     * @param {FluteRtVarConfig} cfg
     */
    function normalize(editor, cfg) {
        var type = editor.schema.nodes.variable;
        if (!type) return;
        /** @type {{from: number, to: number, name: string, marks: any}[]} */
        var hits = [];
        editor.state.doc.descendants(function (/** @type {any} */ node, /** @type {number} */ pos, /** @type {any} */ parent) {
            if (parent && parent.type.spec.code) return false;
            if (!node.isText) return;
            if (node.marks.some(function (/** @type {any} */ m) { return m.type.spec.code; })) return;
            var re = new RegExp(cfg.find.source, 'g');
            var m;
            while ((m = re.exec(node.text))) {
                // Still typing a `{{…}}` block (an e-mail button): its {url} stays text until the block closes.
                var before = node.text.slice(0, m.index);
                if (before.lastIndexOf('{{') > before.lastIndexOf('}}')) continue;
                if (m[1]) hits.push({ from: pos + m.index, to: pos + m.index + m[0].length, name: m[1], marks: node.marks });
            }
        });
        if (!hits.length) return;
        var tr = editor.state.tr;
        for (var i = hits.length - 1; i >= 0; i--) {
            tr.replaceWith(hits[i].from, hits[i].to, type.create({ name: hits[i].name }, null, hits[i].marks));
        }
        editor.view.dispatch(tr);
    }

    /** @type {{el: HTMLElement|null, list: HTMLElement|null, search: HTMLInputElement|null, empty: HTMLElement|null, items: FluteRtVarDef[], active: number, cfg: FluteRtVarConfig|null, pick: null|((name: string) => void), owner: any, mode: string}} */
    var menu = { el: null, list: null, search: null, empty: null, items: [], active: 0, cfg: null, pick: null, owner: null, mode: '' };

    function build() {
        if (menu.el && menu.el.isConnected) return;
        var el = doc.createElement('div');
        el.className = 'rt-vars';
        el.hidden = true;
        var search = doc.createElement('input');
        search.type = 'search';
        search.className = 'rt-vars__search';
        search.placeholder = t('var_search', 'Find a variable');
        search.setAttribute('aria-label', search.placeholder);
        var list = doc.createElement('div');
        list.className = 'rt-vars__list';
        list.setAttribute('role', 'listbox');
        list.id = 'rt-vars-list';
        var empty = doc.createElement('p');
        empty.className = 'rt-vars__empty';
        empty.textContent = t('var_none', 'No matching variables');
        empty.hidden = true;
        el.appendChild(search);
        el.appendChild(list);
        el.appendChild(empty);
        doc.body.appendChild(el);

        // Keep the editor's focus and selection while the pointer picks.
        el.addEventListener('mousedown', function (e) {
            if (e.target !== search) e.preventDefault();
        });
        el.addEventListener('click', function (e) {
            var item = /** @type {HTMLElement|null} */ (/** @type {HTMLElement} */ (e.target).closest('[data-name]'));
            if (item) choose(item.getAttribute('data-name') || '');
        });
        search.addEventListener('input', function () {
            render(search.value);
        });
        search.addEventListener('keydown', function (e) {
            if (handleKey(e)) e.preventDefault();
        });
        doc.addEventListener('mousedown', function (e) {
            if (!menu.el || menu.el.hidden) return;
            var target = /** @type {Node} */ (e.target);
            if (menu.el.contains(target)) return;
            if (menu.mode === 'toolbar' && menu.owner && menu.owner.toggle && menu.owner.toggle.contains(target)) return;
            close();
        });
        global.addEventListener('resize', close);

        menu.el = el;
        menu.list = list;
        menu.search = search;
        menu.empty = empty;
    }

    /** @param {string} query */
    function render(query) {
        if (!menu.cfg || !menu.list || !menu.empty) return;
        var q = query.trim().toLowerCase();
        menu.items = menu.cfg.list.filter(function (v) {
            if (!q) return true;
            return (
                v.name.toLowerCase().indexOf(q) !== -1 ||
                (v.label || '').toLowerCase().indexOf(q) !== -1 ||
                (v.description || '').toLowerCase().indexOf(q) !== -1
            );
        });
        menu.active = 0;
        menu.list.replaceChildren();
        menu.items.forEach(function (v, i) {
            var item = doc.createElement('div');
            item.className = 'rt-vars__item';
            item.id = 'rt-vars-opt-' + i;
            item.setAttribute('role', 'option');
            item.setAttribute('data-name', v.name);
            var head = doc.createElement('span');
            head.className = 'rt-vars__head';
            var name = doc.createElement('span');
            name.className = 'rt-vars__name';
            name.textContent = v.name;
            head.appendChild(name);
            if (v.label) {
                var label = doc.createElement('span');
                label.className = 'rt-vars__label';
                label.textContent = v.label;
                head.appendChild(label);
            }
            item.appendChild(head);
            if (v.description || v.sample) {
                var sub = doc.createElement('span');
                sub.className = 'rt-vars__sub';
                if (v.description) {
                    var desc = doc.createElement('span');
                    desc.textContent = v.description;
                    sub.appendChild(desc);
                }
                if (v.sample) {
                    var sample = doc.createElement('span');
                    sample.className = 'rt-vars__sample';
                    sample.textContent = t('var_example', 'e.g.') + ' ' + v.sample;
                    // Ellipsized in a narrow menu; the full sample stays on hover.
                    sample.title = sample.textContent;
                    sub.appendChild(sample);
                }
                item.appendChild(sub);
            }
            item.addEventListener('mousemove', function () {
                if (menu.active !== i) highlight(i);
            });
            /** @type {HTMLElement} */ (menu.list).appendChild(item);
        });
        menu.empty.hidden = menu.items.length > 0;
        highlight(0);
    }

    /** @param {number} i */
    function highlight(i) {
        if (!menu.list) return;
        menu.active = i;
        var items = menu.list.children;
        for (var k = 0; k < items.length; k++) {
            items[k].classList.toggle('is-active', k === i);
            items[k].setAttribute('aria-selected', k === i ? 'true' : 'false');
        }
        var current = /** @type {HTMLElement|undefined} */ (items[i]);
        if (current) current.scrollIntoView({ block: 'nearest' });
        var owner = menu.mode === 'toolbar' ? menu.search : menu.owner && menu.owner.view && menu.owner.view.dom;
        if (owner) owner.setAttribute('aria-activedescendant', current ? current.id : '');
    }

    /** @param {string} name */
    function choose(name) {
        var pick = menu.pick;
        close();
        if (pick && name) pick(name);
    }

    /**
     * @param {KeyboardEvent} e
     */
    function handleKey(e) {
        if (!menu.el || menu.el.hidden) return false;
        var count = menu.items.length;
        if (e.key === 'ArrowDown' && count) {
            highlight((menu.active + 1) % count);
            return true;
        }
        if (e.key === 'ArrowUp' && count) {
            highlight((menu.active - 1 + count) % count);
            return true;
        }
        if ((e.key === 'Enter' || e.key === 'Tab') && count) {
            choose(menu.items[menu.active].name);
            return true;
        }
        if (e.key === 'Escape') {
            if (menu.owner && menu.owner._rtVarState) menu.owner._rtVarState.dismissed = menu.owner._rtVarState.from;
            // Opened from the toolbar button: focus goes back to that button.
            var focusBack = menu.mode === 'toolbar' && menu.owner && menu.owner.toggle;
            close();
            if (focusBack) focusBack.focus({ preventScroll: true });
            return true;
        }
        return false;
    }

    /** @param {{left: number, top: number, bottom: number}} rect */
    function place(rect) {
        var el = /** @type {HTMLElement} */ (menu.el);
        var w = el.offsetWidth || 320;
        var h = el.offsetHeight || 240;
        var left = Math.min(Math.max(8, rect.left), global.innerWidth - w - 8);
        var top = rect.bottom + 6;
        // Keep clear of the bottom save bar: open upwards when below is tight.
        if (top + h > global.innerHeight - 72 && rect.top - h - 6 > 8) top = rect.top - h - 6;
        el.style.left = Math.round(left) + 'px';
        el.style.top = Math.round(top) + 'px';
    }

    /**
     * @param {{cfg: FluteRtVarConfig, rect: {left: number, top: number, bottom: number}, query: string, mode: string, owner: any, pick: (name: string) => void}} o
     */
    function open(o) {
        build();
        var el = /** @type {HTMLElement} */ (menu.el);
        var sameQuery = !el.hidden && menu.owner === o.owner && menu.mode === o.mode && menu.cfg === o.cfg;
        menu.cfg = o.cfg;
        menu.pick = o.pick;
        menu.owner = o.owner;
        menu.mode = o.mode;
        var search = /** @type {HTMLInputElement} */ (menu.search);
        search.hidden = o.mode !== 'toolbar';
        if (!sameQuery || o.mode === 'trigger') render(o.query);
        el.hidden = false;
        el.classList.toggle('is-instant', o.mode === 'trigger');
        place(o.rect);
        if (o.mode === 'toolbar') {
            search.value = '';
            render('');
            search.focus();
        } else if (o.owner && o.owner.view) {
            o.owner.view.dom.setAttribute('aria-controls', 'rt-vars-list');
            o.owner.view.dom.setAttribute('aria-expanded', 'true');
        }
    }

    function close() {
        if (!menu.el || menu.el.hidden) return;
        menu.el.hidden = true;
        if (menu.owner && menu.owner.view) {
            menu.owner.view.dom.setAttribute('aria-expanded', 'false');
            menu.owner.view.dom.removeAttribute('aria-activedescendant');
        }
        if (menu.owner && menu.owner.toggle) menu.owner.toggle.setAttribute('aria-expanded', 'false');
        menu.pick = null;
        menu.owner = null;
        menu.mode = '';
    }

    RT.closeVariableMenu = close;

    /**
     * @param {any} editor
     * @param {FluteRtVarConfig} cfg
     * @param {HTMLElement} host element that contains the editable DOM
     */
    RT.attachVariables = function (editor, cfg, host) {
        var state = { from: -1, dismissed: -1 };
        editor._rtVarState = state;

        function check() {
            var sel = editor.state.selection;
            var $from = sel.$from;
            if (!sel.empty || !editor.isFocused || $from.parent.type.spec.code) {
                if (menu.owner === editor && menu.mode === 'trigger') close();
                return;
            }
            var before = $from.parent.textBetween(Math.max(0, $from.parentOffset - 48), $from.parentOffset, undefined, '￼');
            var m = cfg.open.exec(before);
            if (!m) {
                state.dismissed = -1;
                if (menu.owner === editor && menu.mode === 'trigger') close();
                return;
            }
            var from = $from.pos - m[0].length;
            state.from = from;
            if (state.dismissed === from) return;
            var coords = editor.view.coordsAtPos(from);
            open({
                cfg: cfg,
                rect: coords,
                query: m[1],
                mode: 'trigger',
                owner: editor,
                pick: function (name) {
                    editor
                        .chain()
                        .focus()
                        .insertContentAt({ from: from, to: editor.state.selection.from }, { type: 'variable', attrs: { name: name } })
                        .run();
                },
            });
        }

        editor.on('update', function () {
            normalize(editor, cfg);
            check();
        });
        editor.on('selectionUpdate', check);
        editor.on('blur', function () {
            if (menu.owner === editor && menu.mode === 'trigger') close();
        });

        // Capture on an ancestor runs before ProseMirror's own keydown handler.
        host.addEventListener(
            'keydown',
            function (e) {
                if (menu.owner !== editor || menu.mode !== 'trigger') return;
                if (handleKey(e)) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            },
            true,
        );

        normalize(editor, cfg);
    };

    /**
     * @param {any} editor
     * @param {FluteRtVarConfig} cfg
     * @param {HTMLElement} toolbar
     * @param {HTMLElement} wrapper
     */
    RT.variableToolbar = function (editor, cfg, toolbar, wrapper) {
        var Icons = RT.Icons || {};
        var group = doc.createElement('div');
        group.className = 'toolbar-group rt-vars-tools';

        var toggle = doc.createElement('button');
        toggle.type = 'button';
        toggle.className = 'rt-vars-toggle';
        toggle.setAttribute('aria-haspopup', 'listbox');
        toggle.setAttribute('aria-expanded', 'false');
        // Icons are server-rendered SVG from the page's own icon template.
        toggle.innerHTML = (Icons.variable || '') + '<span class="rt-vars-toggle__label"></span>' + '<span class="toolbar-dropdown-chevron">' + (Icons['chevron-down'] || '') + '</span>';
        /** @type {HTMLElement} */ (toggle.querySelector('.rt-vars-toggle__label')).textContent = t('variable', 'Variable');
        var owner = { editor: editor, toggle: toggle };

        toggle.addEventListener('mousedown', function (e) {
            e.preventDefault();
        });
        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            if (menu.owner === owner && menu.el && !menu.el.hidden) {
                close();
                return;
            }
            toggle.setAttribute('aria-expanded', 'true');
            var r = toggle.getBoundingClientRect();
            open({
                cfg: cfg,
                rect: { left: r.left, top: r.top, bottom: r.bottom },
                query: '',
                mode: 'toolbar',
                owner: owner,
                pick: function (name) {
                    editor.chain().focus().insertContent({ type: 'variable', attrs: { name: name } }).run();
                },
            });
        });
        group.appendChild(toggle);

        if (cfg.list.some(function (v) { return !!v.sample; })) {
            var preview = doc.createElement('button');
            preview.type = 'button';
            preview.className = 'rt-vars-preview';
            preview.setAttribute('aria-pressed', 'false');
            preview.setAttribute('data-tooltip', t('var_preview', 'Show sample values'));
            preview.setAttribute('data-tooltip-placement', 'top');
            preview.setAttribute('aria-label', t('var_preview', 'Show sample values'));
            preview.innerHTML = Icons.eye || '';
            preview.addEventListener('mousedown', function (e) {
                e.preventDefault();
            });
            preview.addEventListener('click', function (e) {
                e.preventDefault();
                var on = wrapper.classList.toggle('is-var-preview');
                preview.setAttribute('aria-pressed', on ? 'true' : 'false');
                preview.classList.toggle('is-active', on);
            });
            group.appendChild(preview);
        }

        var slot = toolbar.querySelector('[data-rt-slot="variables"]');
        if (slot) {
            slot.replaceWith(group);
            return;
        }
        var sep = doc.createElement('span');
        sep.className = 'toolbar-separator';
        toolbar.insertBefore(sep, toolbar.firstChild);
        toolbar.insertBefore(group, toolbar.firstChild);
        var fullscreen = toolbar.querySelector('[data-action="fullscreen"]');
        var tail = fullscreen && fullscreen.closest('.toolbar-group');
        if (tail && tail.parentNode === toolbar) {
            toolbar.insertBefore(group, tail);
            toolbar.insertBefore(sep, tail);
        }
    };
})(window);
