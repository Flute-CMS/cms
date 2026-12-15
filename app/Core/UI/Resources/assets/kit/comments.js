// @ts-check
(function () {
    'use strict';

    var w = /** @type {any} */ (window);
    if (w.__fluteComments) return;
    w.__fluteComments = true;

    /** @param {EventTarget|null} target @param {string} selector @returns {HTMLElement|null} */
    var closest = function (target, selector) {
        return target instanceof Element ? /** @type {HTMLElement|null} */ (target.closest(selector)) : null;
    };

    /** @param {HTMLElement} form */
    var sync = function (form) {
        var area = form.querySelector('textarea'),
            counter = /** @type {HTMLElement|null} */ (form.querySelector('[data-comment-counter]')),
            error = form.querySelector('[data-slot="field-error"]'),
            max = Number(form.dataset.max) || 0;
        if (!area) return;
        var length = area.value.length,
            over = max > 0 && length > max;
        if (counter) {
            counter.textContent = length + ' / ' + max;
            counter.toggleAttribute('data-over', over);
            counter.hidden = max > 0 && length < max * 0.9;
        }
        if (over !== (form.dataset.over === 'true')) {
            form.dataset.over = String(over);
            if (over) area.setAttribute('aria-invalid', 'true');
            else area.removeAttribute('aria-invalid');
            if (error) error.textContent = over ? form.dataset.tooLong || '' : '';
        }
    };

    document.addEventListener('input', function (event) {
        var form = closest(event.target, '[data-comment-form]');
        if (form) sync(form);
    });

    document.addEventListener('keydown', function (event) {
        var form = closest(event.target, '[data-comment-form]');
        if (!form || event.key !== 'Enter' || !(event.ctrlKey || event.metaKey)) return;
        event.preventDefault();
        /** @type {HTMLFormElement} */ (form).requestSubmit();
    });

    // An over-long text never leaves (the field already says why), nor does a second send while the first is busy.
    document.addEventListener('submit', function (event) {
        var form = closest(event.target, '[data-comment-form]');
        if (!form) return;
        var button = form.querySelector('[type="submit"]');
        if (button && button.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        sync(form);
        if (form.dataset.over !== 'true') return;
        event.preventDefault();
        event.stopImmediatePropagation();
        var area = form.querySelector('textarea');
        if (area) area.focus();
    }, true);

    // A new top-level comment is answered with a reload of the whole thread, a second request after the
    // first settles: the send button stays busy until the redrawn thread (with an empty form) lands.
    /** @type {HTMLElement|null} */
    var sent = null;
    document.addEventListener('submit', function (event) {
        sent = closest(event.target, '[data-comment-form]');
    });
    document.addEventListener('flute:component.reload', function (event) {
        var id = (/** @type {CustomEvent} */ (event).detail || {}).id,
            thread = sent && sent.closest('[data-wire-fragment]');
        if (sent && thread && id && thread.getAttribute('data-wire-fragment') === id) sent.dataset.commentReload = '';
    });
    document.addEventListener('flute:wire-settled', function (event) {
        var button = /** @type {HTMLElement|null} */ (event.target instanceof HTMLElement ? event.target : null),
            form = closest(button, '[data-comment-form]'),
            kit = w.FluteBusy;
        if (!button || !form || form.dataset.commentReload === undefined) return;
        delete form.dataset.commentReload;
        if (!kit) return;
        kit.on(button);
        var timer = 0;
        var release = function () {
            clearTimeout(timer);
            document.removeEventListener('flute:ui.reloaded', release);
            kit.off(button);
        };
        document.addEventListener('flute:ui.reloaded', release);
        timer = window.setTimeout(release, 10000);
    });

    document.addEventListener('click', function (event) {
        var cancel = closest(event.target, '[data-comment-cancel]'),
            slot = cancel && cancel.closest('.comments__reply-slot');
        if (slot) {
            slot.replaceChildren();
            return;
        }
        var copied = closest(event.target, '[data-comment-copied]');
        if (copied) (w.__fluteToasts = w.__fluteToasts || []).push({ type: 'success', message: copied.dataset.commentCopied });
        // The kit leaves a menu open after a choice; a redraw would then orphan it on the page.
        var chosen = closest(event.target, '[id^="comment-menu-"] [role="menuitem"], .reactions__pick');
        if (chosen) chosen.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    });

    // Swapping the whole thread can move the page away from it: bring the new or pinned comment into view.
    document.addEventListener('flute:ui.reloaded', function (event) {
        var thread = closest(event.target, '.comments'),
            fresh = thread && thread.querySelector('.comments__item[data-fresh]');
        if (fresh) fresh.scrollIntoView({ block: 'center' });
    });

    // A reply form that has just arrived takes the cursor.
    document.addEventListener('htmx:afterSwap', function (event) {
        var slot = closest(event.target, '.comments__reply-slot'),
            area = slot && slot.querySelector('textarea');
        if (area) area.focus();
    });

    // Pinning redraws the whole thread: the request says how many branches are on screen, so the loaded pages stay.
    document.addEventListener('click', function (event) {
        var target = closest(event.target, '[data-wire-surface="discussion"][data-wire-action$="pin"]');
        var input = target && target.querySelector('input[name="comment_id"]'),
            id = (input instanceof HTMLInputElement && input.value) || (target && target.getAttribute('data-wire-param-comment_id'));
        var branch = target && document.getElementById('comment-branch-' + id);
        var thread = branch && branch.closest('.comments');
        if (!target || !thread) return;
        var shown = String(thread.querySelectorAll('.comments__branch').length);
        target.setAttribute('data-wire-param-shown', shown);
        // The action may be a form of its own: then the number travels as its field.
        var form = target instanceof HTMLFormElement ? target : null,
            field = form && (form.querySelector('input[name="shown"]') || form.appendChild(document.createElement('input')));
        if (field instanceof HTMLInputElement) {
            field.type = 'hidden';
            field.name = 'shown';
            field.value = shown;
        }
    }, true);
})();
