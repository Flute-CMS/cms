// @ts-check
/** Composer autocomplete: / slash commands and @ mentions. handleKey must run from the composer keydown BEFORE the Enter-to-send branch. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIMenu) {
        return;
    }

    /**
     * @param {FluteAIMenuOptions} opts
     * @returns {FluteAIMenuApi}
     */
    function create(opts) {
        var panel = opts.panel;
        var input = opts.input;
        var T = opts.T;
        var pageTitle = opts.pageTitle;
        var autosize = opts.autosize;
        var menuEl = /** @type {HTMLElement|null} */ (panel.querySelector('[data-ai-menu]'));
        /** @type {{ kind: string, items: FluteAIMenuItem[], index: number, start: number, end: number }|null} */
        var state = null;

        /** @param {Element} el */
        function clear(el) {
            while (el.firstChild) { el.removeChild(el.firstChild); }
        }

        /**
         * @param {string} query
         * @returns {FluteAIMenuItem[]}
         */
        function buildSlash(query) {
            var q = (query || '').toLowerCase();
            return ['plan', 'sql', 'perf', 'logs', 'module'].map(function (key) {
                var def = (T.cmds || {})[key] || {};
                return {
                    insert: '/' + key + ' ',
                    icon: def.i || '',
                    name: '/' + key,
                    desc: def.h || def.t || '',
                    title: def.t || key
                };
            }).filter(function (item) {
                return item.name.indexOf('/' + q) === 0
                    || item.title.toLowerCase().indexOf(q) >= 0;
            });
        }
        /**
         * @param {string} query
         * @returns {FluteAIMenuItem[]}
         */
        function buildMentions(query) {
            var q = (query || '').toLowerCase();
            /** @type {FluteAIMenuItem[]} */
            var out = [];
            /** @type {Record<string, boolean>} */
            var seen = {};
            /**
             * @param {string|null} label
             * @param {string} [type]
             */
            function push(label, type) {
                label = (label || '').replace(/\s+/g, ' ').trim();
                var key = label.toLowerCase();
                if (!label || seen[key]) { return; }
                seen[key] = true;
                out.push({
                    insert: '@' + label + ' ',
                    icon: T.mentionIcon || '',
                    name: label,
                    desc: type || '',
                    title: label
                });
            }
            push(pageTitle(), T.mentionPage);
            doc.querySelectorAll('.flute-shell__menu-item .flute-shell__menu-label').forEach(function (el) {
                push(el.textContent, T.mentionSection);
            });
            ['users', 'servers', 'payments'].forEach(function (t) { push(t, T.mentionTable); });
            return out.filter(function (item) {
                return item.title.toLowerCase().indexOf(q) >= 0;
            }).slice(0, 7);
        }

        function close() {
            if (menuEl) { menuEl.hidden = true; }
            state = null;
        }
        /** @param {number} i */
        function pick(i) {
            if (!state || !state.items[i]) { return; }
            var item = state.items[i];
            var v = input.value;
            input.value = v.slice(0, state.start) + item.insert + v.slice(state.end);
            var caret = state.start + item.insert.length;
            close();
            autosize();
            input.focus();
            input.selectionStart = input.selectionEnd = caret;
        }
        /** Only bound when the menu element exists, and only with an open state. */
        function render() {
            var host = /** @type {HTMLElement} */ (menuEl);
            var st = /** @type {NonNullable<typeof state>} */ (state);
            clear(host);
            st.items.forEach(function (item, i) {
                var btn = doc.createElement('button');
                btn.type = 'button';
                btn.className = 'flute-shell__ai-menu-item' + (i === st.index ? ' is-active' : '');

                if (item.icon) {
                    var icon = doc.createElement('span');
                    icon.className = 'flute-shell__ai-menu-icon';
                    /* Server-rendered icon markup, same source as <x-icon>. */
                    icon.innerHTML = item.icon;
                    btn.appendChild(icon);
                }

                var name = doc.createElement('span');
                name.className = 'flute-shell__ai-menu-name';
                name.textContent = item.name;
                btn.appendChild(name);

                if (item.desc) {
                    var desc = doc.createElement('small');
                    desc.className = 'flute-shell__ai-menu-hint';
                    desc.textContent = item.desc;
                    btn.appendChild(desc);
                }

                btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
                btn.addEventListener('click', function () { pick(i); });
                host.appendChild(btn);
            });
            host.hidden = false;
        }
        function update() {
            var caret = input.selectionStart || 0;
            var before = input.value.slice(0, caret);
            var kind = null;
            var start = 0;
            var query = '';
            var slash = before.match(/^\/([^\s/]*)$/);
            if (slash) {
                kind = 'slash';
                query = slash[1];
            } else {
                var at = before.match(/(^|\s)@([^\s@]*)$/);
                if (at) {
                    kind = 'mention';
                    start = caret - at[2].length - 1;
                    query = at[2];
                }
            }
            if (!kind) { close(); return; }
            var items = kind === 'slash' ? buildSlash(query) : buildMentions(query);
            if (!items.length) { close(); return; }
            state = { kind: kind, items: items, index: 0, start: start, end: caret };
            render();
        }
        /** @param {KeyboardEvent} e */
        function handleKey(e) {
            if (!state) { return false; }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                var n = state.items.length;
                state.index = (state.index + (e.key === 'ArrowDown' ? 1 : n - 1)) % n;
                render();
                return true;
            }
            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                pick(state.index);
                return true;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                close();
                return true;
            }
            return false;
        }

        if (menuEl) {
            input.addEventListener('input', update);
            input.addEventListener('click', update);
            input.addEventListener('blur', function () { setTimeout(close, 120); });
        }

        return { handleKey: handleKey, close: close };
    }

    global.FluteAIMenu = { create: create };
})(window);
