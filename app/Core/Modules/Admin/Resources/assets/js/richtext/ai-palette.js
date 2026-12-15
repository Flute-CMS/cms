// @ts-check
/**
 * Rich-text AI command bar: one panel per page, portalled to body under the selection.
 */
(/** @param {Window} global */ function (global) {
    'use strict';

    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});
    var AI = (RT.ai = RT.ai || /** @type {FluteRtAi} */ ({}));
    var doc = global.document;

    /** @type {HTMLElement|null} */ var panel = null;
    /** @type {HTMLInputElement} */ var input;
    /** @type {HTMLElement} */ var listEl;
    /** @type {HTMLElement} */ var scopeEl;
    /** @type {HTMLElement} */ var prefEl;
    /** @type {any} */ var opts = null;
    /** @type {any[]} */ var actions = [];
    /** @type {{el: HTMLElement, a: any, row: number}[]} */ var entries = [];
    var active = 0;
    var langsOpen = false;
    var uid = 0;

    /** @param {string} tag @param {string} cls @param {string} [html] */
    function el(tag, cls, html) {
        var n = doc.createElement(tag);
        n.className = cls;
        if (html) n.innerHTML = html;
        return n;
    }

    function build() {
        var p = el('div', 'rt-ai-palette');
        panel = p;
        p.setAttribute('role', 'dialog');
        p.setAttribute('aria-label', AI.t('ai_tip', 'AI assistant'));

        var head = el('div', 'rt-ai-palette__head', '<span class="rt-ai-palette__glyph">' + AI.icon('ai') + '</span>');
        input = /** @type {HTMLInputElement} */ (el('input', 'rt-ai-palette__input'));
        input.type = 'text';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'true');
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('spellcheck', 'false');
        scopeEl = el('span', 'rt-ai-palette__scope');
        head.appendChild(input);
        head.appendChild(scopeEl);

        listEl = el('div', 'rt-ai-palette__list');
        listEl.id = 'rt-ai-list';
        listEl.setAttribute('role', 'listbox');
        input.setAttribute('aria-controls', listEl.id);

        var foot = el('div', 'rt-ai-palette__foot');
        prefEl = el('button', 'rt-ai-palette__pref',
            '<span class="rt-ai-palette__switch" aria-hidden="true"></span><span>' + AI.esc(AI.t('ai_humanize', 'Human style')) + '</span>');
        prefEl.setAttribute('type', 'button');
        prefEl.setAttribute('role', 'switch');
        prefEl.setAttribute('data-tooltip', AI.t('ai_humanize_hint', 'Strips AI tells'));
        var keys = el('span', 'rt-ai-palette__keys',
            '<kbd>↑</kbd><kbd>↓</kbd> ' + AI.esc(AI.t('ai_key_pick', 'select')) +
            ' <kbd>↵</kbd> ' + AI.esc(AI.t('ai_key_run', 'run')) +
            ' <kbd>esc</kbd> ' + AI.esc(AI.t('ai_key_close', 'close')));
        foot.appendChild(prefEl);
        foot.appendChild(keys);

        p.appendChild(head);
        p.appendChild(listEl);
        p.appendChild(foot);

        input.addEventListener('input', function () { active = 0; render(); });
        input.addEventListener('keydown', onKey);
        p.addEventListener('mousedown', function (e) {
            var tgt = /** @type {HTMLElement} */ (e.target);
            if (tgt !== input) e.preventDefault();
        });
        listEl.addEventListener('mousemove', function (e) {
            var row = /** @type {HTMLElement} */ (e.target).closest('[data-i]');
            if (row) setActive(Number(row.getAttribute('data-i')), false);
        });
        listEl.addEventListener('click', function (e) {
            var row = /** @type {HTMLElement} */ (e.target).closest('[data-i]');
            if (row) run(Number(row.getAttribute('data-i')));
        });
        prefEl.addEventListener('click', function () { AI.setHumanize(!AI.humanize()); paintPref(); input.focus(); });
    }

    function paintPref() {
        prefEl.setAttribute('aria-checked', AI.humanize() ? 'true' : 'false');
    }

    /** @param {string} cls @param {number} i @param {string} inner */
    function option(cls, i, inner) {
        var b = el('div', cls, inner);
        b.id = 'rt-ai-opt-' + uid + '-' + i;
        b.setAttribute('role', 'option');
        b.setAttribute('data-i', String(i));
        return b;
    }

    /** @param {any} a @param {string} text */
    function rowHtml(a, text) {
        var glyph = a.icon || (a.group === 'tone' ? 'ai-tone' : a.group === 'translate' ? 'ai-translate' : '');
        return (glyph ? AI.icon(glyph) : '<span class="rt-ai-palette__pad"></span>') +
            '<span class="rt-ai-palette__text">' + AI.esc(text) + '</span>';
    }

    function render() {
        var q = input.value.trim().toLowerCase();
        listEl.innerHTML = '';
        entries = [];
        var row = -1;
        /** @param {HTMLElement} node @param {any} a @param {boolean} [same] */
        function add(node, a, same) {
            if (!same) row++;
            entries.push({ el: node, a: a, row: row });
            return node;
        }
        /** @param {string} text */
        function label(text) {
            listEl.appendChild(el('div', 'rt-ai-palette__label', AI.esc(text)));
        }

        if (q) {
            actions.filter(function (a) { return AI.matches(a, q); }).forEach(function (a) {
                var text = a.flat || (a.group === 'tone' ? AI.t('ai_tone', 'Tone') + ': ' + a.label : a.label);
                listEl.appendChild(add(option('rt-ai-palette__item', entries.length, rowHtml(a, text)), a));
            });
            var ask = option('rt-ai-palette__item', entries.length, AI.icon('ai-ask') +
                '<span class="rt-ai-palette__text">' + AI.esc(AI.t('ai_custom', 'Ask AI')) +
                ' <span class="rt-ai-palette__quote">«' + AI.esc(input.value.trim()) + '»</span></span>');
            listEl.appendChild(add(ask, { id: 'custom' }));
        } else if (!actions.length) {
            listEl.appendChild(el('div', 'rt-ai-palette__hint', AI.esc(AI.t('ai_write_hint', 'Describe what to write and press Enter'))));
        } else {
            var group = '';
            actions.forEach(function (a) {
                var inGroup = group === a.group;
                if (!inGroup && a.group === 'edit') label(AI.t('ai_group_edit', 'Edit'));
                if (!inGroup && a.group === 'tone') {
                    label(AI.t('ai_tone', 'Tone'));
                    listEl.appendChild(el('div', 'rt-ai-palette__seg'));
                }
                if (!inGroup && a.group === 'translate') {
                    var parent = option('rt-ai-palette__item', entries.length, AI.icon('ai-translate') +
                        '<span class="rt-ai-palette__text">' + AI.esc(AI.t('ai_translate', 'Translate')) + '</span>' +
                        '<span class="rt-ai-palette__chev">' + AI.icon('ai-chevron') + '</span>');
                    parent.setAttribute('aria-expanded', langsOpen ? 'true' : 'false');
                    listEl.appendChild(add(parent, { id: 'langs' }));
                }
                if (!inGroup && a.group === 'write') label(AI.t('ai_group_write', 'Next'));
                group = a.group;
                if (a.seg) {
                    var segs = /** @type {HTMLElement} */ (listEl.lastElementChild);
                    segs.appendChild(add(option('rt-ai-palette__segbtn', entries.length, AI.esc(a.label)), a, inGroup));
                } else if (a.sub) {
                    if (langsOpen) listEl.appendChild(add(option('rt-ai-palette__item rt-ai-palette__item--sub', entries.length, rowHtml({}, a.label)), a));
                } else {
                    listEl.appendChild(add(option('rt-ai-palette__item', entries.length, rowHtml(a, a.label)), a));
                }
            });
        }
        setActive(Math.min(active, Math.max(0, entries.length - 1)), true);
        if (opts) place();
    }

    /** @param {number} i @param {boolean} scroll */
    function setActive(i, scroll) {
        active = i;
        entries.forEach(function (e, n) {
            e.el.classList.toggle('is-active', n === i);
            e.el.setAttribute('aria-selected', n === i ? 'true' : 'false');
        });
        var cur = entries[i];
        if (cur) {
            input.setAttribute('aria-activedescendant', cur.el.id);
            if (scroll) cur.el.scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    /** @param {number} dir */
    function moveRow(dir) {
        if (!entries.length) return;
        var cur = entries[active];
        var i = active;
        do { i += dir; } while (i >= 0 && i < entries.length && entries[i].row === cur.row);
        if (i < 0) i = entries.length - 1;
        if (i >= entries.length) i = 0;
        var target = entries[i].row;
        while (i > 0 && entries[i - 1].row === target) i--;
        setActive(i, true);
    }

    /** @param {number} i */
    function run(i) {
        var e = entries[i];
        var q = input.value.trim();
        if (!e) {
            if (q) finish({ action: 'custom', instruction: q });
            return;
        }
        if (e.a.id === 'langs') {
            langsOpen = !langsOpen;
            render();
            if (langsOpen) setActive(i + 1, true);
            return;
        }
        if (e.a.id === 'custom') { finish({ action: 'custom', instruction: q }); return; }
        finish({ action: e.a.id, lang: e.a.lang || '' });
    }

    /** @param {any} cmd */
    function finish(cmd) {
        var o = opts;
        close(true);
        if (o) o.onRun(cmd);
    }

    /** @param {KeyboardEvent} e */
    function onKey(e) {
        var cur = entries[active];
        var resting = input.value === '';
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            moveRow(e.key === 'ArrowDown' ? 1 : -1);
        } else if (e.key === 'ArrowRight' && resting && cur) {
            if (cur.a.seg && entries[active + 1] && entries[active + 1].row === cur.row) { e.preventDefault(); setActive(active + 1, true); }
            else if (cur.a.id === 'langs' && !langsOpen) { e.preventDefault(); run(active); }
        } else if (e.key === 'ArrowLeft' && resting && cur) {
            if (cur.a.seg && entries[active - 1] && entries[active - 1].row === cur.row) { e.preventDefault(); setActive(active - 1, true); }
            else if (cur.a.sub || (cur.a.id === 'langs' && langsOpen)) {
                e.preventDefault();
                langsOpen = false;
                render();
                var p = entries.findIndex(function (x) { return x.a.id === 'langs'; });
                setActive(p, true);
            }
        } else if (e.key === 'Enter' && !e.isComposing) {
            e.preventDefault();
            run(active);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            close(false);
        }
    }

    function place() {
        if (!panel || !opts) return;
        var a = opts.anchor();
        if (!a) { close(false); return; }
        var vw = global.innerWidth, vh = global.innerHeight;
        var w = Math.min(400, vw - 16);
        panel.style.width = w + 'px';
        var maxRight = Math.min(a.boundRight, vw - 8);
        var left = Math.max(Math.max(8, a.boundLeft), Math.min(a.left, maxRight - w));
        var h = panel.offsetHeight;
        var top = a.bottom + 8;
        var above = top + h > vh - 8 && a.top - 8 - h > 8;
        if (above) top = a.top - 8 - h;
        top = Math.max(8, Math.min(top, vh - h - 8));
        panel.style.left = Math.round(left) + 'px';
        panel.style.top = Math.round(top) + 'px';
        panel.style.transformOrigin = (above ? 'bottom ' : 'top ') + (a.left - left < w / 2 ? 'left' : 'right');
    }

    /** @param {Event} e */
    function onDocDown(e) {
        if (panel && !panel.contains(/** @type {Node} */ (e.target))) close(false);
    }

    /**
     * @param {boolean} ran
     */
    function close(ran) {
        if (!panel || !opts) return;
        var o = opts;
        opts = null;
        panel.classList.remove('is-open');
        panel.hidden = true;
        doc.removeEventListener('mousedown', onDocDown, true);
        global.removeEventListener('resize', place);
        global.removeEventListener('scroll', place, true);
        if (!ran && o.onClose) o.onClose();
    }

    AI.palette = {
        /**
         * @param {{anchor: () => any, hasText: boolean, targets: {code: string, name: string}[], scope: string,
         *   keyboard?: boolean, onRun: (cmd: any) => void, onClose?: () => void}} o
         */
        open: function (o) {
            if (!panel) build();
            var p = /** @type {HTMLElement} */ (panel);
            if (opts) close(false);
            opts = o;
            uid++;
            actions = AI.actions(o.hasText, o.targets);
            langsOpen = false;
            active = 0;
            input.value = '';
            input.placeholder = o.hasText ? AI.t('ai_custom_ph', 'What should AI do with the text?') : AI.t('ai_write_ph', 'What should AI write?');
            scopeEl.textContent = o.scope;
            scopeEl.hidden = !o.scope;
            paintPref();
            if (!p.isConnected) doc.body.appendChild(p);
            p.hidden = false;
            p.classList.toggle('is-instant', !!o.keyboard);
            render();
            p.classList.remove('is-open');
            void p.offsetWidth;
            p.classList.add('is-open');
            input.focus({ preventScroll: true });
            // The editor's own focus command lands a frame later; take the caret back.
            global.requestAnimationFrame(function () { if (opts === o) input.focus({ preventScroll: true }); });
            doc.addEventListener('mousedown', onDocDown, true);
            global.addEventListener('resize', place);
            global.addEventListener('scroll', place, true);
        },
        close: function () { close(false); },
        isOpen: function () { return !!opts; },
    };
})(window);
