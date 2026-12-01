// @ts-check
/**
 * `ask()` — the one confirm flow over the shell's native dialogs: fills the body, optionally renames the
 * heading and the confirm button (restored on close), `danger` swaps that button to the kit danger tone.
 * Resolves true when the dialog closed through its confirm button.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.dialog) return;

    var doc = global.document;

    /**
     * @param {{ key?: string, title?: string, content: string | Node | Node[], action?: string, danger?: boolean }} o
     * @returns {Promise<boolean>}
     */
    function ask(o) {
        var key = o.key || 'confirm';
        var dialog = /** @type {HTMLDialogElement | null} */ (doc.querySelector('dialog[data-studio-dialog="' + key + '"]'));
        var body = dialog && dialog.querySelector('[data-studio-dialog-body]');
        var submit = dialog && dialog.querySelector('[data-studio-dialog-submit]');
        var heading = dialog && dialog.querySelector('.modal__heading');

        if (!dialog || !body || !submit) return Promise.resolve(false);
        var open = dialog;
        var press = submit;
        var inner = Array.prototype.slice.call(press.childNodes);
        var title = heading ? heading.textContent : '';
        var tone = press.classList.contains('button--primary') ? 'button--primary' : 'button--accent';

        if (typeof o.content === 'string') body.replaceChildren(para(o.content));
        else if (Array.isArray(o.content)) body.replaceChildren.apply(body, o.content);
        else body.replaceChildren(o.content);
        if (o.title && heading) heading.textContent = o.title;
        if (o.action) press.textContent = o.action;
        if (o.danger) press.classList.replace(tone, 'button--danger');
        open.returnValue = '';
        open.showModal();

        return new Promise(function (resolve) {
            open.addEventListener('close', function () {
                if (o.danger) press.classList.replace('button--danger', tone);
                if (o.action) press.replaceChildren.apply(press, inner);
                if (o.title && heading) heading.textContent = title;
                resolve(open.returnValue === 'confirm');
            }, { once: true });
        });
    }

    /** @param {string} text */
    function para(text) {
        var p = doc.createElement('p');

        p.className = 'studio-dialog__text';
        p.textContent = text;

        return p;
    }

    S.dialog = { ask: ask };
})(window);
