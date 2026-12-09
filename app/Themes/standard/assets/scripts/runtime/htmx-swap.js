// @ts-check

(function () {
    'use strict';

    /** @type {{id: string, name: string, radio: boolean}|null} */
    var focused = null;
    /** @type {number|null} */
    var cursorPosition = null;
    var restorePending = false;

    function unlockScroll() {
        document.body.classList.remove('no-scroll');
    }

    // A swapped-in modal must not duplicate one already mounted in #modals.
    /** @param {Event} evt */
    function dropDuplicateModals(evt) {
        var event = /** @type {FluteThemeHtmxEvent} */ (evt);
        var incomingHtml = event.detail && event.detail.xhr && event.detail.xhr.response;
        if (!incomingHtml) return;

        try {
            var doc = new DOMParser().parseFromString(incomingHtml, 'text/html');
            doc.querySelectorAll('.modal').forEach(function (modal) {
                if (!modal.id) return;

                document.querySelectorAll('#modals > .modal#' + modal.id).forEach(function (existing) {
                    existing.remove();
                });
            });
        } catch (error) {
            console.warn('Error handling modals in HTMX swap:', error);
        }
    }

    function captureFocusedInput() {
        var active = /** @type {HTMLInputElement|HTMLTextAreaElement|null} */ (document.activeElement);
        if (!active) return;
        if (active.tagName !== 'INPUT' && active.tagName !== 'TEXTAREA') return;

        focused = { id: active.id, name: active.name, radio: active.type === 'radio' };
        restorePending = true;

        try {
            cursorPosition = typeof active.selectionStart === 'number' ? active.selectionStart : null;
        } catch (e) {
            cursorPosition = null;
        }
    }

    function restoreFocusedInput() {
        if (!restorePending || !focused) return;

        var input = /** @type {HTMLInputElement|HTMLTextAreaElement|null} */ (focused.id ? document.getElementById(focused.id) : null);
        if (!input && focused.name) {
            // A radio group shares one name: focus follows the checked one, as arrow keys leave it natively.
            if (focused.radio) input = document.querySelector('input[name="' + focused.name + '"]:checked');
            input = input || document.querySelector('input[name="' + focused.name + '"], textarea[name="' + focused.name + '"]');
        }
        if (!input) return;

        try {
            input.focus({ preventScroll: true });
        } catch (e) {
            try { input.focus(); } catch (e2) { }
        }

        var position = cursorPosition === null ? null : Math.min(cursorPosition, (input.value || '').length);
        if (position !== null && typeof input.setSelectionRange === 'function') {
            try { input.setSelectionRange(position, position); } catch (e) { }
        }

        focused = null;
        cursorPosition = null;
        restorePending = false;
    }

    if (!htmx) return;

    htmx.on('htmx:beforeSwap', unlockScroll);
    htmx.on('htmx:afterSwap', unlockScroll);
    htmx.on('htmx:afterSettle', unlockScroll);
    htmx.on('htmx:historyRestore', unlockScroll);

    htmx.on('htmx:beforeSwap', dropDuplicateModals);

    htmx.on('htmx:beforeRequest', captureFocusedInput);
    htmx.on('htmx:beforeSwap', captureFocusedInput);
    htmx.on('htmx:afterSwap', restoreFocusedInput);
    htmx.on('htmx:afterSettle', restoreFocusedInput);

    htmx.onLoad(function () {
        /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('.clear-input')).forEach(function (el) {
            el.style.display = 'none';
        });
    });
})();
