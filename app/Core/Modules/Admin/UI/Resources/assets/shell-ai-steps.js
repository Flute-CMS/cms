// @ts-check
/**
 * Flute AI — the work block: the one line a run's steps fold into.
 * The block is a chain-of-thought (AI Elements `chain-of-thought.tsx`,
 * vercel/ai-elements, Apache-2.0, modified): one quiet line with the step in
 * flight, opening into the reasoning and the steps behind it.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAISteps) {
        return;
    }

    var DOTS = '<span class="flute-ai-dots" aria-hidden="true"><i></i><i></i><i></i><i></i></span>';

    /** @param {{ T: FluteAIL10nTable, base: FluteAIBase }} deps */
    function create(deps) {
        var T = deps.T;
        var base = deps.base;
        /** @type {WeakMap<HTMLElement, {release(): void}>} */
        var bots = new WeakMap();

        /** Plural forms (one|few|many, or one|other) picked by the page language. @param {number} n @param {string} [forms] */
        function plural(n, forms) {
            var list = String(forms || '').split('|');
            var cat = 'other';
            try { cat = new Intl.PluralRules(doc.documentElement.lang || 'en').select(n); } catch (e) { cat = n === 1 ? 'one' : 'other'; }
            var index = cat === 'one' ? 0 : (cat === 'few' ? 1 : list.length - 1);
            return n + ' ' + (list[index] || list[list.length - 1] || '');
        }

        /** 12 s / 2 min 5 s; nothing under a second. @param {number} [ms] */
        function duration(ms) {
            var sec = Math.round((ms || 0) / 1000);
            if (sec < 1) { return ''; }
            if (sec < 60) { return sec + ' ' + (T.sec || 's'); }
            var rest = sec % 60;
            return Math.floor(sec / 60) + ' ' + (T.min || 'min') + (rest ? ' ' + rest + ' ' + (T.sec || 's') : '');
        }

        /** @param {number} steps @param {number} [ms] */
        function workSummary(steps, ms) {
            var time = duration(ms);
            if (!steps) {
                return (T.thinkDone || ':n').replace(':n', String(Math.max(1, Math.round((ms || 0) / 1000))));
            }
            var count = plural(steps, T.stepForms || 'step|steps');
            return time ? (T.workTime || ':t').replace(':t', time) + ' · ' + count : count;
        }

        /** @param {Element} el @param {string} cls */
        function part(el, cls) {
            return /** @type {HTMLElement|null} */ (el.querySelector(':scope > summary .flute-ai-work__' + cls));
        }

        /** @param {string} label */
        function workNode(label) {
            var f = base.fold('flute-ai-work', false);
            f.trigger.insertAdjacentHTML('beforeend',
                '<span class="flute-ai-work__glyph"></span>'
                + '<span class="flute-ai-work__label"></span>'
                + '<span class="flute-ai-work__time"></span>'
                + '<span class="flute-ai-chev">' + base.icon('chev') + '</span>');
            f.body.classList.add('flute-ai-work__body');
            setWorkLabel(f.el, label, false);
            return f.el;
        }

        /** @param {Element} el @param {string} step @param {number} [ms] */
        function setWorkLive(el, step, ms) {
            var glyph = part(el, 'glyph');
            if (glyph && !bots.has(glyph) && !glyph.querySelector('.flute-ai-dots')) {
                if (global.FluteBotAvatar && global.FluteBotAvatar.spot) {
                    glyph.textContent = '';
                    bots.set(glyph, global.FluteBotAvatar.spot(glyph, { size: 18 }));
                } else {
                    glyph.innerHTML = DOTS;
                }
            }
            var l = part(el, 'label');
            if (l && l.textContent !== step) {
                l.textContent = step || '';
                base.shimmer(l, true);
            }
            var t = part(el, 'time');
            if (t) { t.textContent = duration(ms); }
        }

        /** @param {Element} el @param {string} label @param {boolean} [live] */
        function setWorkLabel(el, label, live) {
            var glyph = part(el, 'glyph');
            if (glyph && !live) {
                var bot = bots.get(glyph);
                if (bot) { bots.delete(glyph); bot.release(); }
                glyph.innerHTML = base.icon('think');
            }
            var l = part(el, 'label');
            if (l) {
                l.textContent = label || '';
                base.shimmer(l, !!live);
            }
            var t = part(el, 'time');
            if (t && !live) { t.textContent = ''; }
        }

        return {
            workNode: workNode,
            setWorkLive: setWorkLive,
            setWorkLabel: setWorkLabel,
            workSummary: workSummary,
        };
    }

    global.FluteAISteps = { create: create };
})(window);
