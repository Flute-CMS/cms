// @ts-check
/**
 * Text edited in place. For the selected block the shell sends `texts {doc, id, list}`: its plain-text settings
 * (path + value). The deepest element of the block whose text equals a value becomes editable on double-click,
 * or on Enter for the first one; typing changes only the canvas. Enter (one line) or leaving commits through
 * `edit {doc, id, on: false, path, value}`, Esc puts the text back. The shell writes it as a `settings` op; the
 * server sanitizes, and the repaint held while typing then brings its render.
 * A double-click on text no setting holds asks the shell for the panel instead (`edit-miss`).
 * `edit(el, hand)` puts any one-line text into the same editing for another owner (site wording): `hand` gets the
 * new value, or null when nothing changed.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || C.inline) return;

    var MARK = 'data-studio-editable';
    // A double-click on a block not selected yet waits this long for its texts.
    var WAIT = 1500;

    /** @type {{ doc: StudioDocKey, id: string, list: { text: string, path: string, multi: boolean }[] } | null} */
    var texts = null;
    /** @type {WeakMap<Element, { path: string, multi: boolean }>} */
    var spots = new WeakMap();
    /** @type {{ el: HTMLElement, doc: StudioDocKey, id: string, path: string, multi: boolean, before: string, nodes: Node[], done: boolean, hand?: (value: string | null) => void } | null} */
    var editing = null;
    /** @type {{ id: string, target: Element, x: number, y: number, at: number } | null} */
    var waiting = null;
    var box = document.createElement('div');

    box.className = 'studio-ov__text';
    box.hidden = true;
    box.setAttribute('data-studio-ui', '');
    C.overlay.layer.appendChild(box);

    /** @param {string} text */
    function norm(text) {
        return text.replace(/\s+/g, ' ').trim();
    }

    /** What the element reads as; a <br> or a block inside it is a line break. @param {Node} node @returns {string} */
    function textOf(node) {
        if (node.nodeType === 3) return /** @type {Text} */ (node).data;
        if (!(node instanceof Element) || node.matches('script, style, template, [data-studio-ui]')) return '';
        if (node.tagName === 'BR') return '\n';
        var inner = Array.prototype.map.call(node.childNodes, textOf).join('');

        return /^(DIV|P)$/.test(node.tagName) && node.previousSibling ? '\n' + inner : inner;
    }

    /** @param {HTMLElement} el @param {boolean} multi */
    function valueOf(el, multi) {
        var text = Array.prototype.map.call(el.childNodes, textOf).join('').replace(/ /g, ' ');

        if (!multi) return norm(text);

        return text.split('\n').map(function (line) { return line.replace(/[ \t]+/g, ' ').trim(); }).join('\n').trim();
    }

    /** @param {Element} el */
    function blockOf(el) {
        return el.closest('[data-fs-id]');
    }

    /** @type {Element | null} the element under the pointer: texts may be marked after it arrived */
    var pointed = null;

    /** The box follows the text being edited, else the editable text under the pointer. */
    function place() {
        var el = editing ? editing.el : pointed && pointed.isConnected ? spotAt(pointed) : null;

        if (el && el.isConnected) frame(el);
        else box.hidden = true;
    }

    function unmark() {
        document.querySelectorAll('[' + MARK + ']').forEach(function (el) { el.removeAttribute(MARK); });
        spots = new WeakMap();
        box.hidden = !editing;
    }

    /**
     * Pairs each value with its element. Two settings holding the same text pair up by order; when the canvas
     * shows that text a different number of times, none of them is offered (a wrong pair would save elsewhere).
     */
    function mark() {
        // Half-typed text matches no setting: marks wait for the edit to end.
        if (editing) return;
        unmark();
        var block = texts ? C.overlay.find(texts.doc, texts.id) : null;
        if (!block || !texts) return;

        /** @type {Record<string, { path: string, multi: boolean }[]>} */
        var wanted = {};
        texts.list.forEach(function (item) {
            var key = norm(item.text);
            if (key) (wanted[key] = wanted[key] || []).push(item);
        });
        /** @type {Record<string, Element[]>} */
        var found = {};
        block.querySelectorAll('*').forEach(function (el) {
            if (blockOf(el) !== block || el.closest('[data-studio-ui], svg, script, style, template')) return;
            var key = norm(textOf(el));
            if (!wanted[key]) return;
            // The deepest element with that text: a wrapper that only holds it is not the place to type.
            var deeper = Array.prototype.some.call(el.children, function (/** @type {Element} */ child) { return norm(textOf(child)) === key; });
            if (!deeper) (found[key] = found[key] || []).push(el);
        });
        Object.keys(found).forEach(function (key) {
            if (found[key].length !== wanted[key].length) return;
            found[key].forEach(function (el, i) {
                el.setAttribute(MARK, '');
                spots.set(el, wanted[key][i]);
            });
        });
        place();
    }

    /** @param {HTMLElement} el */
    function frame(el) {
        var rect = el.getBoundingClientRect();

        box.hidden = false;
        box.style.width = rect.width + 8 + 'px';
        box.style.height = rect.height + 8 + 'px';
        box.style.transform = 'translate(' + (rect.left - 4) + 'px,' + (rect.top - 4) + 'px)';
    }

    /**
     * @param {HTMLElement} el @param {{ x: number, y: number } | null} at caret point; none = select all
     * @param {(value: string | null) => void} [hand]
     */
    function begin(el, at, hand) {
        var spot = hand ? { path: '', multi: false } : spots.get(el);
        var sel = hand ? { doc: '', id: '' } : C.overlay.selection();

        if (!spot || !sel || editing) return;
        editing = { el: el, doc: sel.doc, id: sel.id, path: spot.path, multi: spot.multi, before: valueOf(el, spot.multi), nodes: Array.from(el.childNodes, function (n) { return n.cloneNode(true); }), done: false, hand: hand };
        var now = editing;
        if (!hand) C.paint.hold(sel.doc, true);
        el.setAttribute('contenteditable', 'plaintext-only');
        el.setAttribute('data-studio-editing', '');
        el.setAttribute('data-studio-placeholder', C.config.text['inline.placeholder'] || '');
        blank(el);
        box.classList.add('is-editing');
        frame(el);
        el.focus({ preventScroll: true });

        var range = null;
        var doc = /** @type {any} */ (document);
        if (at && doc.caretPositionFromPoint) {
            var pos = doc.caretPositionFromPoint(at.x, at.y);
            if (pos && el.contains(pos.offsetNode)) {
                range = document.createRange();
                range.setStart(pos.offsetNode, pos.offset);
            }
        }
        if (!range) {
            range = document.createRange();
            range.selectNodeContents(el);
        }
        var picked = /** @type {any} */ (global.getSelection());
        if (picked) {
            picked.removeAllRanges();
            picked.addRange(range);
            // A double-click picks the word under the pointer, as in any text editor.
            if (range.collapsed && picked.modify) {
                picked.modify('move', 'forward', 'word');
                picked.modify('extend', 'backward', 'word');
            }
        }
        if (!hand) C.bridge.send('edit', { doc: now.doc, id: now.id, on: true });
    }

    /** @param {boolean} keep commit what was typed; false = put the text back */
    function end(keep) {
        var was = editing;
        if (!was || was.done) return;
        was.done = true;
        editing = null;

        var value = valueOf(was.el, was.multi);
        var changed = keep && value !== was.before;

        was.el.removeAttribute('contenteditable');
        was.el.removeAttribute('data-studio-editing');
        was.el.removeAttribute('data-studio-placeholder');
        was.el.removeAttribute('data-studio-blank');
        if (!keep) was.el.replaceChildren.apply(was.el, was.nodes);
        if (document.activeElement === was.el) was.el.blur();
        box.classList.remove('is-editing');
        box.hidden = true;
        if (was.hand) return void was.hand(changed ? value : null);
        C.bridge.send('edit', { doc: was.doc, id: was.id, on: false, path: was.path, value: changed ? value : null });
        C.paint.hold(was.doc, false, changed);
        mark();
    }

    /** The editable text under a point of the selected block; null = none there. @param {Element} target */
    function spotAt(target) {
        var el = target.closest('[' + MARK + ']');

        return el instanceof HTMLElement ? el : null;
    }

    /** @param {Element} target @param {number} x @param {number} y */
    function tryBegin(target, x, y) {
        var sel = C.overlay.selection();
        var block = blockOf(target);
        var id = block ? block.getAttribute('data-fs-id') || '' : '';

        if (!block || !sel || sel.id !== id || !texts || texts.id !== id) {
            waiting = { id: id, target: target, x: x, y: y, at: Date.now() };
            return;
        }
        waiting = null;
        var el = spotAt(target);
        if (el) begin(el, { x: x, y: y });
        else C.bridge.send('edit-miss', { doc: sel.doc, id: sel.id });
    }

    document.addEventListener('dblclick', function (event) {
        var target = event.target;
        if (!(target instanceof Element) || target.closest('[data-studio-ui]') || editing || !blockOf(target)) return;
        event.preventDefault();
        tryBegin(target, event.clientX, event.clientY);
    }, true);

    global.addEventListener('keydown', function (event) {
        if (editing) {
            if (event.key === 'Escape') {
                event.preventDefault();
                end(false);
            } else if (event.key === 'Enter' && (!editing.multi || event.metaKey || event.ctrlKey)) {
                event.preventDefault();
                end(true);
            }
            // The site's own shortcuts never see what is typed here.
            event.stopImmediatePropagation();
            return;
        }
        var sel = C.overlay.selection();
        if (event.key !== 'Enter' || event.metaKey || event.ctrlKey || event.altKey || !sel || !texts || texts.id !== sel.id) return;
        var target = event.target instanceof Element ? event.target : null;
        var block = C.overlay.find(sel.doc, sel.id);
        // A control of the selected block keeps its Enter; a link elsewhere (Tab into the frame lands on the skip link) does not.
        if (target && (target.closest('[data-studio-ui], input, textarea, select, [contenteditable]') || (block && block.contains(target) && target.closest('button, a')))) return;
        var first = /** @type {HTMLElement | null} */ (document.querySelector('[' + MARK + ']'));
        if (!first) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        begin(first, null);
    }, true);

    document.addEventListener('focusout', function (event) {
        if (editing && event.target === editing.el) end(true);
    }, true);

    document.addEventListener('input', function () {
        if (!editing) return;
        blank(editing.el);
        frame(editing.el);
    }, true);

    /** An emptied text keeps a quiet placeholder, so there is still something to type into. @param {HTMLElement} el */
    function blank(el) {
        el.toggleAttribute('data-studio-blank', (el.textContent || '').trim() === '');
    }

    document.addEventListener('pointerover', function (event) {
        pointed = event.target instanceof Element ? event.target : null;
        place();
    }, { passive: true });

    document.addEventListener('studio:overlay-layout', place);
    document.addEventListener('studio:zone-painted', mark);

    C.bridge.on('texts', function (data) {
        if (typeof data.doc !== 'string' || typeof data.id !== 'string' || !Array.isArray(data.list)) return;
        texts = { doc: data.doc, id: data.id, list: data.list.filter(function (/** @type {any} */ item) { return item && typeof item.text === 'string' && typeof item.path === 'string'; }) };
        mark();
        if (waiting && waiting.id === data.id && Date.now() - waiting.at < WAIT && waiting.target.isConnected) tryBegin(waiting.target, waiting.x, waiting.y);
    });
    C.bridge.on('select', function (data) {
        // Text edited for another owner belongs to no block: the click that selected its block does not end it.
        if (editing && !editing.hand && (data.doc !== editing.doc || data.id !== editing.id)) end(true);
        if (texts && (data.doc !== texts.doc || data.id !== texts.id)) {
            texts = null;
            unmark();
        }
    });

    C.inline = {
        editing: function () { return !!editing; },
        edit: function (/** @type {HTMLElement} */ el, /** @type {(value: string | null) => void} */ hand) { begin(el, null, hand); },
    };
})(window);
