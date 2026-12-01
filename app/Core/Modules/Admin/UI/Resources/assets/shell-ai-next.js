// @ts-check
/** Flute AI next-message hint: a guess at what the admin sends next, faded in the empty composer. Tab or → puts it in the field; nothing is sent. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAINext) {
        return;
    }

    var ASKED_MAX = 2000;
    var ANSWER_MAX = 4000;

    /**
     * @param {FluteAINextDeps} deps
     * @returns {FluteAINextApi}
     */
    function create(deps) {
        var app = deps.app;
        var input = deps.input;
        var store = deps.store;
        var host = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-next]'));
        var label = host && host.querySelector('[data-ai-next-text]');
        var key = host && host.querySelector('[data-ai-next-accept]');
        var box = input.closest('.flute-aip__box');
        var shown = '';

        /** @returns {FluteAIMsg|null} */
        function lastMsg() {
            var d = store.active();
            return d && d.msgs.length ? d.msgs[d.msgs.length - 1] : null;
        }

        // The hint belongs to the answer the dialog ends on: a later message retires it.
        function current() {
            var last = lastMsg();
            return last && last.role === 'ai' && typeof last.next === 'string' && input.value === '' && deps.idle()
                ? last.next
                : '';
        }

        function sync() {
            if (!host || !label) { return; }
            var text = current();
            if (text === shown) { return; }
            shown = text;
            host.hidden = text === '';
            label.textContent = text;
            app.classList.toggle('has-next', text !== '');
            if (text) { input.setAttribute('aria-description', text); } else { input.removeAttribute('aria-description'); }
            if (!box) { return; }
            // A hint cut short next to the controls gets the row to itself, like a wrapped draft.
            // ponytail: measured once per hint, so a resize keeps the row it chose; re-measure on resize if that shows.
            box.classList.remove('is-next-wide');
            box.classList.toggle('is-next-wide', text !== '' && label.scrollWidth > label.clientWidth);
        }

        function accept() {
            var text = current();
            if (!text) { return false; }
            input.value = text;
            input.dispatchEvent(new global.Event('input', { bubbles: true }));
            input.focus();
            input.setSelectionRange(text.length, text.length);
            return true;
        }

        /** @param {KeyboardEvent} e */
        function handleKey(e) {
            if ((e.key !== 'Tab' && e.key !== 'ArrowRight') || e.shiftKey || e.altKey || e.metaKey || e.ctrlKey) { return false; }
            if (!accept()) { return false; }
            e.preventDefault();
            return true;
        }

        /** @param {FluteAIMsg} msg the answer a run just ended on */
        function request(msg) {
            delete msg.next;
            sync();
            if (global.FluteAIBackend && global.FluteAIBackend.nextPrompt === false) { return; }
            var transport = deps.transport.get();
            var d = store.active();
            if (!transport || !transport.suggest || !d || lastMsg() !== msg) { return; }
            var msgs = d.msgs;
            var asked = '';
            for (var i = msgs.length - 2; i >= 0 && !asked; i--) {
                if (msgs[i].role === 'user') { asked = msgs[i].text || ''; }
            }
            var answer = store.msgText(msg);
            if (!asked || !answer) { return; }
            transport.suggest({ user: asked.slice(0, ASKED_MAX), answer: answer.slice(-ANSWER_MAX) }).then(/** @param {string} text */ function (text) {
                if (!text || msgs[msgs.length - 1] !== msg) { return; }
                msg.next = text;
                store.save();
                sync();
            });
        }

        if (key) { deps.on(key, 'click', accept); }

        return { sync: sync, handleKey: handleKey, request: request };
    }

    global.FluteAINext = { create: create };
})(window);
