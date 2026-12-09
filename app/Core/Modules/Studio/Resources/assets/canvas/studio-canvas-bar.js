// @ts-check
/**
 * The selected block's toolbar: the grip that carries it, the block actions with their hotkey tooltips (C.tip),
 * roving focus between the buttons. The overlay places it; `.studio-ov__btn` marks the action buttons only.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    // '|' starts a new group.
    var OPS = ['up', 'down', '|', 'duplicate', 'toggle', '|', 'remove'];

    var bar = document.createElement('div');
    bar.className = 'studio-ov__bar';
    bar.setAttribute('role', 'toolbar');
    bar.setAttribute('aria-label', C.config.text.toolbar || '');

    /** @param {string} tag @param {string} cls @returns {HTMLElement} */
    function make(tag, cls) {
        var el = document.createElement(tag);
        el.className = cls;
        return el;
    }

    /** @param {string} name @returns {Node | null} */
    function icon(name) {
        var tpl = document.querySelector('template[data-studio-icon="' + CSS.escape(name) + '"]');
        var node = tpl instanceof HTMLTemplateElement ? tpl.content.firstElementChild : null;

        return node ? node.cloneNode(true) : null;
    }

    /**
     * @param {string} cls @param {string} name glyph @param {string} text accessible name
     * @param {string} hint tooltip text @param {() => void} act @returns {HTMLButtonElement}
     */
    function button(cls, name, text, hint, act) {
        var el = document.createElement('button');
        var glyph = icon(name);
        el.type = 'button';
        el.className = cls;
        el.setAttribute('aria-label', text);
        el.setAttribute('data-tip', hint || text);
        if (glyph) el.appendChild(glyph);
        el.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            act();
        });
        C.tip.attach(el);
        return el;
    }

    /** @param {string} op */
    function send(op) {
        var sel = C.overlay.selection();
        if (sel) C.bridge.send('action', { doc: sel.doc, id: sel.id, op: op });
    }

    function build() {
        bar.replaceChildren();
        // The grip is where a drag is offered in words; a press on the block itself starts one too (studio-canvas-drag.js).
        var grip = bar.appendChild(make('span', 'studio-ov__grip'));
        var dots = icon('drag');
        grip.setAttribute('data-studio-grip', '');
        grip.setAttribute('data-tip', C.config.text['tip.drag'] || '');
        grip.setAttribute('role', 'img');
        grip.setAttribute('aria-label', C.config.text['tip.drag'] || '');
        if (dots) grip.appendChild(dots);
        C.tip.attach(grip);
        bar.appendChild(make('span', 'studio-ov__sep')).setAttribute('aria-hidden', 'true');
        var group = bar.appendChild(make('div', 'studio-ov__group'));
        var ai = C.ai && C.ai.state();
        OPS.concat(ai && ai.available && !ai.active ? ['|', 'ai'] : []).forEach(function (op) {
            if (op === 'ai') {
                var text = /** @type {HTMLButtonElement} */ (group.appendChild(make('button', 'studio-ov__btn studio-ov__btn--text')));
                text.type = 'button';
                text.textContent = C.ai ? C.ai.text('edit') : '';
                text.setAttribute('data-op', 'ai');
                text.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    send('ai');
                });
                return;
            }
            if (op === '|') {
                bar.appendChild(make('span', 'studio-ov__sep')).setAttribute('aria-hidden', 'true');
                group = bar.appendChild(make('div', 'studio-ov__group'));
                return;
            }
            // Hidden blocks are not rendered on the canvas: showing one again is the hidden notice's (studio-canvas-view.js).
            var name = op === 'toggle' ? 'hide' : op;
            var el = button('studio-ov__btn', name, C.config.text[name] || '', C.config.text['tip.' + name] || '', function () { send(op); });
            el.setAttribute('data-op', op);
            group.appendChild(el);
        });
        edges();
    }

    /** @param {HTMLElement | null} to */
    function rove(to) {
        bar.querySelectorAll('button').forEach(function (el) {
            el.tabIndex = el === to ? 0 : -1;
        });
    }

    // Up/down are off on the first/last rendered sibling; a hidden neighbour is not rendered, so it does not count.
    function edges() {
        var sel = C.overlay.selection();
        var el = sel ? C.overlay.find(sel.doc, sel.id) : null;
        var list = el ? C.guard.siblings(el) : [];
        var at = el ? list.indexOf(el) : -1;
        /** @type {Record<string, boolean>} */
        var off = { up: at <= 0, down: at < 0 || at === list.length - 1 };
        bar.querySelectorAll('button').forEach(function (button) {
            var op = button.getAttribute('data-op') || '';
            if (op in off) button.disabled = off[op];
        });
        var current = /** @type {HTMLButtonElement | null} */ (bar.querySelector('button[tabindex="0"]:not(:disabled)'));
        rove(current || bar.querySelector('button:not(:disabled)'));
    }

    bar.addEventListener('keydown', function (event) {
        var list = Array.prototype.filter.call(bar.querySelectorAll('button'), function (/** @type {HTMLButtonElement} */ el) {
            return !el.disabled;
        });
        var at = list.indexOf(document.activeElement);
        /** @type {Record<string, number>} */
        var moves = { ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: list.length - 1 };
        if (at < 0 || !(event.key in moves)) return;
        event.preventDefault();
        var next = list[(moves[event.key] + list.length) % list.length];
        rove(next);
        next.focus();
    });

    C.bar = { el: bar, build: build, edges: edges, icon: icon, button: button };
})(window);
