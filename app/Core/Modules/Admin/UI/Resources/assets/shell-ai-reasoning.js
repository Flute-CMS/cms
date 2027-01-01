// @ts-check
/**
 * Flute AI — reasoning block ("Thinking…" → "Thought for 4 s").
 * Behaviour of AI Elements `reasoning.tsx` (vercel/ai-elements, Apache-2.0,
 * modified): open while the model thinks, the label shimmers; when it stops
 * the label turns into "Thought for N s" and the block closes itself once,
 * a second later — a block the admin re-opens stays open.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIReasoning) {
        return;
    }

    var AUTO_CLOSE_MS = 1000;

    /** @param {{ T: FluteAIL10nTable, MD: FluteAIMarkdownKit, base: FluteAIBase }} deps */
    function create(deps) {
        var T = deps.T;
        var MD = deps.MD;
        var base = deps.base;
        /** @param {number} [dur] */
        function doneLabel(dur) {
            return dur && T.thinkDone ? T.thinkDone.replace(':n', String(dur)) : (T.thinkLabel || '');
        }

        /** @param {boolean} open */
        function shell(open) {
            var f = base.fold('flute-ai-reasoning', open);
            f.trigger.insertAdjacentHTML('beforeend', '<span class="flute-ai-fold__icon">' + base.icon('think') + '</span>');
            var label = doc.createElement('span');
            label.className = 'flute-ai-reasoning__label';
            f.trigger.appendChild(label);
            f.trigger.insertAdjacentHTML('beforeend', '<span class="flute-ai-chev">' + base.icon('chev') + '</span>');
            var text = doc.createElement('div');
            text.className = 'flute-ai-reasoning__text flute-ai-md';
            f.body.appendChild(text);
            return { f: f, label: label, text: text };
        }

        /** @param {FluteAIPart} part */
        function node(part) {
            var s = shell(false);
            s.label.textContent = doneLabel(/** @type {number|undefined} */ (part.dur));
            s.text.insertAdjacentHTML('beforeend', MD.render(part.text || ''));
            return s.f.el;
        }

        function live() {
            var s = shell(true);
            s.f.el.classList.add('is-live');
            s.label.textContent = T.thinking || '';
            base.shimmer(s.label, true);
            var icon = /** @type {HTMLElement|null} */ (s.f.trigger.querySelector('.flute-ai-fold__icon'));
            var bot = icon && global.FluteBotAvatar && global.FluteBotAvatar.spot ? global.FluteBotAvatar.spot(icon, { size: 20 }) : null;
            if (bot && icon) { icon.classList.add('has-bot'); }
            var stream = new MD.Stream(s.text);
            var start = Date.now();
            return {
                el: s.f.el,
                append: function (/** @type {string} */ delta) { stream.append(delta); },
                raw: function () { return stream.raw; },
                done: function () {
                    stream.finish();
                    var dur = Math.max(1, Math.ceil((Date.now() - start) / 1000));
                    s.f.el.classList.remove('is-live');
                    base.shimmer(s.label, false);
                    if (bot && icon) {
                        var mark = icon;
                        bot.release();
                        global.setTimeout(function () { mark.classList.remove('has-bot'); }, 320);
                    }
                    s.label.textContent = doneLabel(dur);
                    // Inside a running work block it stays open: folding it mid-run pulls the thread up under the reader. The block folds whole when the run ends.
                    if (!s.f.el.closest('.flute-ai-work.is-live')) {
                        global.setTimeout(function () { s.f.setOpen(false); }, AUTO_CLOSE_MS);
                    }
                    return dur;
                },
            };
        }

        /** Thinking aloud the model wrote as plain text, folded the same way. @param {HTMLElement} el */
        function wrap(el) {
            var s = shell(false);
            s.label.textContent = T.thinkLabel || '';
            s.text.replaceWith(el);
            return s.f.el;
        }

        return { node: node, live: live, wrap: wrap };
    }

    global.FluteAIReasoning = { create: create };
})(window);
