// @ts-check
/**
 * Flute AI — markdown for finished and streaming answers.
 * Streaming model, ported from Streamdown (vercel/streamdown, Apache-2.0,
 * modified — parse-blocks.tsx, lib/animate.ts, styles.css):
 *   - the text is split into markdown blocks with marked.lexer;
 *   - every block but the last is rendered ONCE and then left alone, so a
 *     selection, a highlighted code block and scroll height stay put;
 *   - only the last block is repaired with remend (unclosed `**`, `` ` ``,
 *     links) and re-rendered — repairing the whole message would put `**`
 *     inside an open code fence;
 *   - new words fade in on one shared timeline: 150 ms each, 40 ms apart,
 *     never more than 320 ms behind the wall clock. A word keeps its start
 *     time across re-renders (negative delay), so a fade is never cut short.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIMarkdown) {
        return;
    }

    // Shared with the public runtime — see Core/Template/Resources/js/flute-bridge.js.
    var esc = /** @type {any} */ (global).Flute.escapeHtml;

    var ready = false;
    function lib() {
        if (!global.marked || !global.DOMPurify) { return null; }
        if (!ready) {
            ready = true;
            global.marked.use({ gfm: true, breaks: true });
            // A block that is only "50." is a number ending a sentence, not an empty item of a list starting at 50.
            global.marked.use({ tokenizer: { list: /** @this {any} @param {string} src */ function (src) {
                var m = /^ {0,3}\d{1,9}[.)][ \t]*(?=\n[ \t]*\n|\n?$)/.exec(src);
                if (!m) { return false; }
                var text = m[0].trim();
                return { type: 'paragraph', raw: m[0], text: text, tokens: this.lexer.inline(text) };
            } } });
            // `[text](flute://type/id)`: a bare span, plain text until
            // shell-ai-refs.js (records) / shell-ai-sources.js (citations) upgrade it.
            global.marked.use({ renderer: { link: function (/** @type {string} */ href, /** @type {string|null} */ title, /** @type {string} */ text) {
                var m = /^flute:\/\/([a-z][a-z0-9_.-]{0,39})\/([A-Za-z0-9_.:-]{1,80})$/.exec(String(href || ''));
                return m ? '<span data-ref="' + m[1] + '/' + m[2] + '">' + text + '</span>' : false;
            } } });
            global.DOMPurify.addHook('afterSanitizeAttributes', function (/** @type {Element} */ node) {
                if (node.tagName === 'A') {
                    node.setAttribute('target', '_blank');
                    node.setAttribute('rel', 'noopener noreferrer');
                }
            });
        }
        return true;
    }

    var PURIFY = {
        FORBID_TAGS: ['style', 'form', 'input', 'button', 'iframe', 'object', 'embed'],
        FORBID_ATTR: ['onerror', 'onclick', 'onload'],
    };

    /** Markdown → sanitized HTML. Without the vendored libs: escaped text. @param {unknown} src @returns {string} */
    function render(src) {
        if (!lib()) { return '<p>' + esc(String(src)).replace(/\n/g, '<br>') + '</p>'; }
        var html;
        try {
            html = /** @type {string} */ (global.marked.parse(String(src), { async: false }));
        } catch (e) {
            return '<p>' + esc(String(src)) + '</p>';
        }
        return /** @type {string} */ (global.DOMPurify.sanitize(html, PURIFY));
    }

    // A table cell carries database text: only its links survive, any other markup is dropped to its text.
    var PURIFY_LINKS = { ALLOWED_TAGS: ['a', 'span'], ALLOWED_ATTR: ['href', 'title', 'data-ref'] };

    /** One line of markdown (a table cell) → its links as in a message, everything else plain text. @param {unknown} src @returns {string} */
    function inline(src) {
        if (!lib()) { return esc(String(src)); }
        try {
            return /** @type {string} */ (global.DOMPurify.sanitize(global.marked.parseInline(String(src), { async: false }), PURIFY_LINKS));
        } catch (e) {
            return esc(String(src));
        }
    }

    /**
     * Raw source of each block; space tokens are glued onto the block before them so the pieces add up to the input.
     * @param {string} src
     * @returns {string[]}
     */
    function blocks(src) {
        if (!lib()) { return src ? [src] : []; }
        /** @type {string[]} */
        var out = [];
        var tokens;
        try { tokens = global.marked.lexer(src); } catch (e) { return src ? [src] : []; }
        tokens.forEach(function (/** @type {{ type: string, raw: string }} */ t) {
            if (t.type === 'space' && out.length) { out[out.length - 1] += t.raw; }
            else { out.push(t.raw); }
        });
        return out;
    }

    /** Close what an unfinished block left open — its last block only. @param {string} block */
    function repair(block) {
        if (!global.remend) { return block; }
        try { return global.remend(block, { linkMode: 'text-only', katex: false }); } catch (e) { return block; }
    }

    /** Parse an HTML string into nodes, dropping the whitespace between blocks. @param {string} html */
    function nodesOf(html) {
        var tpl = doc.createElement('template');
        tpl.innerHTML = html;
        return /** @type {Node[]} */ ([].slice.call(tpl.content.childNodes)).filter(function (n) {
            return n.nodeType !== 3 || /\S/.test(n.nodeValue || '');
        });
    }

    var DURATION = 150;
    var STAGGER = 40;
    var MAX_BACKLOG = 320;
    var MIN_STEP = 4;
    /** @type {Record<string, number>} */
    var SKIP = { PRE: 1, SVG: 1, MATH: 1 };

    /** Reduced motion zeroes the --dur-* tokens (OS or the admin setting). */
    function motionOff() {
        var v = global.getComputedStyle(doc.documentElement).getPropertyValue('--dur-2').trim();
        return v === '0ms' || v === '0s';
    }

    /** One cursor shared by every block of a message: the next word starts at next, never more than MAX_BACKLOG ahead of now. @returns {FluteAITimeline} */
    function timeline() {
        var next = 0;
        return function take(/** @type {number} */ count, /** @type {number} */ now) {
            var start = Math.max(next, now);
            var end = now + MAX_BACKLOG;
            var step = STAGGER;
            if (count > 1 && start + (count - 1) * STAGGER > end) {
                step = start < end ? Math.max(MIN_STEP, (end - start) / (count - 1)) : MIN_STEP;
            }
            next = start + count * step;
            return { start: start, step: step };
        };
    }

    /** Words with their trailing whitespace glued on (splitByWord). @param {string} text */
    function words(text) {
        return text.match(/\S+\s*|\s+/g) || [];
    }

    /**
     * Wrap every word of root in a fade span; starts[i] is word i's absolute start from the previous render, so finished fades never restart.
     * @param {HTMLElement} root @param {number[]} starts @param {FluteAITimeline} take @param {number} now
     */
    function animate(root, starts, take, now) {
        // Units: text nodes, and inline code as ONE unit — its chip must not
        // show up empty before the word inside it fades in.
        var walker = doc.createTreeWalker(root, global.NodeFilter.SHOW_TEXT | global.NodeFilter.SHOW_ELEMENT, {
            acceptNode: function (n) {
                if (n.nodeType === 1) {
                    var name = n.nodeName.toUpperCase();
                    if (SKIP[name]) { return 2; }
                    return name === 'CODE' ? 1 : 3;
                }
                // An accepted <code> still has its text walked: leave it to the chip.
                for (var p = n.parentNode; p && p !== root; p = p.parentNode) {
                    if (p.nodeName.toUpperCase() === 'CODE') { return 3; }
                }
                return /\S/.test(n.nodeValue || '') ? 1 : 3;
            },
        });
        /** @type {any[]} */
        var texts = [];
        var n;
        while ((n = walker.nextNode())) { texts.push(n); }

        var total = 0;
        texts.forEach(function (t) {
            total += t.nodeType === 1 ? 1 : words(t.nodeValue).filter(function (/** @type {string} */ w) { return /\S/.test(w); }).length;
        });
        // Repair can shrink a block (a half-typed table row turning into a
        // table): drop the surplus so the next new word still gets a slot.
        if (total < starts.length) { starts.length = total; }
        var fresh = total - starts.length;
        if (fresh > 0) {
            var slot = take(fresh, now);
            for (var k = 0; k < fresh; k++) { starts.push(slot.start + k * slot.step); }
        }

        var index = 0;
        texts.forEach(function (t) {
            if (t.nodeType === 1) {
                var d = starts[index++] - now;
                if (d > -DURATION) {
                    t.setAttribute('data-sd-animate', '');
                    t.style.setProperty('--sd-delay', Math.round(d) + 'ms');
                }
                return;
            }
            var frag = doc.createDocumentFragment();
            var any = false;
            words(t.nodeValue).forEach(function (/** @type {string} */ w) {
                if (!/\S/.test(w)) { frag.appendChild(doc.createTextNode(w)); return; }
                var delay = starts[index++] - now;
                if (delay <= -DURATION) { frag.appendChild(doc.createTextNode(w)); return; }
                var span = doc.createElement('span');
                span.setAttribute('data-sd-animate', '');
                span.style.setProperty('--sd-delay', Math.round(delay) + 'ms');
                span.textContent = w;
                frag.appendChild(span);
                any = true;
            });
            if (any && t.parentNode) { t.parentNode.replaceChild(frag, t); }
        });

        // ::marker ignores opacity; fade it by colour with its first word.
        root.querySelectorAll('li').forEach(function (/** @type {HTMLLIElement} */ li) {
            var first = /** @type {HTMLElement|null} */ (li.querySelector('[data-sd-animate]'));
            if (!first || (li.textContent || '').trim().indexOf((first.textContent || '').trim()) !== 0) { return; }
            li.setAttribute('data-sd-animate-marker', '');
            li.style.setProperty('--sd-marker-delay', first.style.getPropertyValue('--sd-delay'));
        });
    }

    /**
     * @constructor
     * @this {FluteAIStream}
     * @param {HTMLElement} container
     * @param {{plain?: boolean}} [opts]
     */
    function Stream(container, opts) {
        this.el = container;
        this.plain = !!(opts && opts.plain);
        this.raw = '';
        /** @type {{src: string, nodes: Node[], starts: number[], open: boolean}[]} */
        this.parts = [];
        this.base = 0;         // chars before this offset belong to frozen blocks
        this.frozen = 0;       // how many of this.parts those are
        this.take = timeline();
        this.done = false;
        // Read once: getComputedStyle forces a style pass, and a long answer
        // with words mid-fade makes that pass expensive every frame.
        this.still = !motionOff();
        var self = this;
        // A finished fade drops its attribute: thousands of filled
        // animations would otherwise stay in every style recalculation.
        container.addEventListener('animationend', function (e) {
            var t = /** @type {Element} */ (e.target);
            if (t.hasAttribute && t.hasAttribute('data-sd-animate')) {
                t.removeAttribute('data-sd-animate');
                /** @type {HTMLElement} */ (t).style.removeProperty('--sd-delay');
            } else if (t.hasAttribute && t.hasAttribute('data-sd-animate-marker')) {
                t.removeAttribute('data-sd-animate-marker');
            }
        });
        this.smooth = global.FluteAISmooth
            ? global.FluteAISmooth.create(function (/** @type {string} */ text) { self.paint(text, false); })
            : null;
    }

    /** @this {FluteAIStream} @param {string} delta */
    Stream.prototype.append = function (delta) {
        if (this.done || !delta) { return; }
        this.raw += delta;
        if (this.smooth && this.still) { this.smooth.target(this.raw); }
        else { this.paint(this.raw, false); }
    };

    /** Let the smoothing drain (≤250 ms), then render the source unrepaired. */
    /** @this {FluteAIStream} */
    Stream.prototype.finish = function () {
        if (this.done) { return; }
        this.done = true;
        var self = this;
        var last = function () { self.paint(self.raw, true); };
        if (this.smooth) { this.smooth.end(last); } else { last(); }
    };

    /**
     * Renders text (a prefix of this.raw while smoothing); only the blocks after base are lexed again.
     * ponytail: a link reference defined in a frozen block does not resolve
     * in later blocks; LLM answers do not use reference links.
     * @this {FluteAIStream} @param {string} text @param {boolean} final
     */
    Stream.prototype.paint = function (text, final) {
        var now = global.performance.now();
        var still = this.still;
        var list = this.plain ? [text.slice(this.base)] : blocks(text.slice(this.base));
        var at = this.frozen;
        var self = this;

        list.forEach(function (raw, i) {
            var tail = i === list.length - 1 && !final;
            var src = tail && !self.plain ? repair(raw) : raw;
            var part = self.parts[at + i];
            if (!part || part.src !== src) { self.put(at + i, src, still, now, tail); }
            else if (part.open && !tail) { self.settle(part); }
        });
        // A re-lexed tail can come back shorter (two blocks merged into one).
        while (this.parts.length > at + list.length) {
            var gone = this.parts.pop();
            if (gone) { gone.nodes.forEach(detach); }
        }
        // Freeze everything but the last two blocks.
        while (list.length > 2) {
            this.base += /** @type {string} */ (list.shift()).length;
            this.frozen++;
            var frozen = this.parts[this.frozen - 1];
            if (frozen) { frozen.starts = []; }
        }
    };

    /** @this {FluteAIStream} @param {number} index @param {string} src @param {boolean} still @param {number} now @param {boolean} open */
    Stream.prototype.put = function (index, src, still, now, open) {
        var old = this.parts[index];
        var holder = doc.createElement('div');
        if (this.plain) { holder.textContent = src; }
        else { nodesOf(render(src)).forEach(function (n) { holder.appendChild(n); }); }
        var starts = old ? old.starts : [];
        if (still) { animate(holder, starts, this.take, now); }
        if (!this.plain && global.FluteAICode) { global.FluteAICode.decorate(holder, open); }
        var nodes = /** @type {Node[]} */ ([].slice.call(holder.childNodes));

        var anchor = old && old.nodes.length ? old.nodes[0] : null;
        for (var i = index + 1; !anchor && i < this.parts.length; i++) {
            anchor = this.parts[i].nodes[0] || null;
        }
        var parent = anchor && anchor.parentNode ? anchor.parentNode : this.el;
        nodes.forEach(function (n) { parent.insertBefore(n, anchor); });
        if (old) { old.nodes.forEach(detach); }
        // After insertion: a citation needs the message's "Sources" list to resolve against.
        if (!this.plain && global.FluteAIRefs) { global.FluteAIRefs.hydrate(this.el); }
        this.parts[index] = { src: src, nodes: nodes, starts: starts, open: open };
    };

    /** @this {FluteAIStream} @param {FluteAIStreamPart} part */
    Stream.prototype.settle = function (part) {
        part.open = false;
        var code = global.FluteAICode;
        if (!code) { return; }
        var settle = code.settle;
        part.nodes.forEach(function (/** @type {Node} */ n) {
            if (n.nodeType === 1) { settle(/** @type {Element} */ (n)); }
        });
    };

    /** @param {Node} n */
    function detach(n) {
        if (n.parentNode) { n.parentNode.removeChild(n); }
    }
    global.FluteAIMarkdown = {
        esc: esc,
        render: render,
        inline: inline,
        blocks: blocks,
        repair: repair,
        Stream: Stream,
        // The old name, for anything still constructing a renderer by it.
        StreamRenderer: Stream,
    };
})(window);
