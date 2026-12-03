// @ts-check
/**
 * Flute AI — the clarifying question the run stops on.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIQuestion) {
        return;
    }

    /** @param {{ T: FluteAIL10nTable }} deps */
    function create(deps) {
        var T = deps.T;

        /** @param {{ answer?: string, topic?: string, question?: string }} part */
        function questionNode(part) {
            var card = doc.createElement('div');
            card.className = 'flute-ai-question ' + (part.answer ? 'is-done' : 'is-await');
            var topic = doc.createElement('div');
            topic.className = 'flute-ai-question__topic';
            topic.textContent = part.topic || T.questionTopic || '';
            topic.hidden = !topic.textContent;
            var text = doc.createElement('div');
            text.className = 'flute-ai-question__text';
            text.textContent = part.question || '';
            card.appendChild(topic);
            card.appendChild(text);
            if (part.answer) {
                var picked = doc.createElement('div');
                picked.className = 'flute-ai-question__answer';
                picked.textContent = part.answer;
                card.appendChild(picked);
            }
            return card;
        }

        /** @param {Element} card @param {Array<string | { label?: string, description?: string }>} options @param {(answer: string) => void} decide */
        function questionControls(card, options, decide) {
            var wrap = doc.createElement('div');
            wrap.className = 'flute-ai-question__controls';
            var settled = false;
            /** @type {string[]} */
            var picks = [];

            /** @param {string} answer */
            function choose(answer) {
                if (settled) { return; }
                settled = true;
                doc.removeEventListener('keydown', onKey, true);
                wrap.remove();
                decide(answer);
            }

            (options || []).forEach(function (option, index) {
                var label = option && typeof option === 'object' ? (option.label || '') : String(option);
                var hint = option && typeof option === 'object' ? (option.description || '') : '';
                if (!label) { return; }
                var btn = doc.createElement('button');
                btn.type = 'button';
                btn.className = 'flute-ai-question__option';
                var body = doc.createElement('span');
                var b = doc.createElement('b');
                b.textContent = label;
                body.appendChild(b);
                if (hint) {
                    var small = doc.createElement('small');
                    small.textContent = hint;
                    body.appendChild(small);
                }
                var kbd = doc.createElement('kbd');
                kbd.textContent = String(index + 1);
                btn.appendChild(body);
                btn.appendChild(kbd);
                btn.addEventListener('click', function () { choose(label); });
                picks.push(label);
                wrap.appendChild(btn);
            });

            var row = doc.createElement('div');
            row.className = 'flute-ai-question__free';
            var input = doc.createElement('input');
            input.type = 'text';
            input.placeholder = T.questionPlaceholder || '';
            input.maxLength = 300;
            var send = doc.createElement('button');
            send.type = 'button';
            send.className = 'flute-ai-confirm__allow';
            send.textContent = T.questionSend || 'OK';
            function submitFree() {
                var value = input.value.replace(/\s+/g, ' ').trim();
                if (value !== '') { choose(value); }
            }
            send.addEventListener('click', submitFree);
            input.addEventListener('keydown', function (e) {
                e.stopPropagation();
                if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); submitFree(); }
            });
            row.appendChild(input);
            row.appendChild(send);
            wrap.appendChild(row);
            card.appendChild(wrap);

            // Digits pick an option — never while the admin types somewhere.
            /** @param {KeyboardEvent} e */
            function onKey(e) {
                // A cancelled or detached run leaves the card behind: it must not keep taking digits.
                if (!card.isConnected) { doc.removeEventListener('keydown', onKey, true); return; }
                if (settled || e.metaKey || e.ctrlKey || e.altKey || !card.getClientRects().length) { return; }
                var el = doc.activeElement;
                if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || /** @type {HTMLElement} */ (el).isContentEditable)) { return; }
                var n = parseInt(e.key, 10);
                if (!n || n < 1 || n > picks.length) { return; }
                e.preventDefault();
                choose(picks[n - 1]);
            }
            doc.addEventListener('keydown', onKey, true);

            return { focus: function () { input.focus(); } };
        }

        return { questionNode: questionNode, questionControls: questionControls };
    }

    global.FluteAIQuestion = { create: create };
})(window);
