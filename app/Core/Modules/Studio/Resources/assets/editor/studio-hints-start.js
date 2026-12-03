// @ts-check
/**
 * First run without a tour: one welcome card the first time the editor opens (after the assistant's own
 * «how will you edit» choice, when there is one). The empty page's other ways in (a template, the assistant) are
 * buttons of the canvas' start group; they arrive here as `start`.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.hints || S.hintsStart) return;

    var doc = global.document;
    var H = S.hints;
    var welcome = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-welcome]'));
    var narrow = global.matchMedia('(max-width: 899px)');
    var pageKey = S.boot.page ? 'page:' + S.boot.page.id : '';
    var loaded = false;

    /** @param {HTMLElement | null} card @param {boolean} on */
    function show(card, on) {
        if (!card || card.matches(':popover-open') === on) return;
        if (on) card.showPopover();
        else card.hidePopover();
    }

    /** The assistant asks first how the person wants to edit; the welcome waits for that answer. */
    function choosing() {
        if (!S.boot.ai) return false;
        try {
            return !global.localStorage.getItem('flute.studio.mode');
        } catch (e) {
            return false;
        }
    }

    function isEmpty() {
        var page = pageKey ? S.store.doc(pageKey) : null;

        return !!page && page.blocks.length === 0;
    }

    /** The canvas sees no hidden block and no mode: what its start group offers comes from here. */
    function tell() {
        var ch = H.canvas();

        if (ch) ch.send('start', { empty: isEmpty(), ai: S.store.get().mode === 'ai' });
    }

    function update() {
        var page = pageKey ? S.store.doc(pageKey) : null;

        tell();

        if (!page || narrow.matches) {
            show(welcome, false);
            return;
        }
        loaded = true;
        show(welcome, !isEmpty() && H.enabled() && !H.flag('welcome') && !choosing() && S.store.get().mode !== 'ai');
    }

    /** @param {string} how */
    function answer(how) {
        H.mark('welcome', true);
        show(welcome, false);
        if (how === 'steps' && S.hintsSteps) S.hintsSteps.open();
        if (how === 'tour' && S.hintsHelp) S.hintsHelp.open();
    }

    function starter() {
        S.pageCreate.open();
        var tab = /** @type {HTMLButtonElement | null} */ (doc.querySelector('dialog[data-studio-dialog="new-page"] [data-studio-mode="starter"]'));

        if (tab && !tab.disabled) tab.click();
    }

    if (welcome) welcome.addEventListener('click', function (event) {
        var button = /** @type {Element} */ (event.target).closest('[data-studio-welcome]');

        if (button) answer(String(button.getAttribute('data-studio-welcome')));
    });

    // studio-app.js connects S.hint at canvas ready; the start group's buttons ride that same call.
    var plain = S.hint.connect;

    S.hint.connect = function (ch) {
        plain(ch);
        ch.on('ready', tell);
        ch.on('start', function (data) {
            if (data.act === 'starter') starter();
            if (data.act === 'ai' && S.ai) S.ai.mode.set('ai');
        });
    };

    ['docs', 'mode', 'panel'].forEach(function (name) { S.store.on(name, update); });
    H.when('switch', update);
    narrow.addEventListener('change', update);
    global.addEventListener('focus', function () {
        // The assistant's choice may have been made in another tab.
        if (loaded) update();
    });

    S.hintsStart = { update: update };
})(window);
