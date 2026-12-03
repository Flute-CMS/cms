// @ts-check
/** Translatable form fields: the AI flyout of the language switcher menu (beside the menu; on phones, with no room, it covers the menu instead). */
(function (global) {
    'use strict';

    var doc = global.document;

    /** @param {Element} bar */
    function subOf(bar) {
        return /** @type {HTMLElement|null} */ (bar.querySelector('[data-i18n-ai-menu]'));
    }

    /** @param {HTMLElement} sub @returns {HTMLElement[]} */
    function subItems(sub) {
        return Array.prototype.slice.call(sub.querySelectorAll('[role="menuitem"]')).filter(function (el) {
            return el.getClientRects().length > 0 && !el.hasAttribute('disabled');
        });
    }

    /** @param {Element} bar @param {boolean} focus @param {boolean} hover */
    function openSub(bar, focus, hover) {
        var sub = subOf(bar);
        var opener = bar.querySelector('[data-i18n-ai-open]');
        var menu = sub && sub.closest('.flute-more__menu');
        if (!sub || !opener || !menu || opener.hasAttribute('disabled')) return;
        if (sub.hidden) {
            sub.classList.remove('is-right', 'is-cover');
            sub.style.top = '';
            sub.hidden = false;
            var m = menu.getBoundingClientRect();
            var w = sub.offsetWidth;
            if (m.left < w + 12) {
                sub.classList.add(doc.documentElement.clientWidth - m.right >= w + 12 ? 'is-right' : 'is-cover');
            }
            if (sub.classList.contains('is-cover')) {
                // Hovering must not swap the whole menu away under the pointer.
                if (hover) {
                    sub.hidden = true;
                    return;
                }
            } else {
                var top = /** @type {HTMLElement} */ (opener).offsetTop - 4;
                var room = global.innerHeight - 8 - sub.offsetHeight - m.top;
                sub.style.top = Math.max(Math.min(top, room), 8 - m.top) + 'px';
            }
            opener.setAttribute('aria-expanded', 'true');
        }
        if (focus) {
            var first = subItems(sub)[0];
            if (first) first.focus();
        }
    }

    /** @param {Element} bar @param {boolean} focusOpener */
    function closeSub(bar, focusOpener) {
        var sub = subOf(bar);
        var opener = /** @type {HTMLElement|null} */ (bar.querySelector('[data-i18n-ai-open]'));
        if (!sub || sub.hidden) return;
        sub.hidden = true;
        if (opener) {
            opener.setAttribute('aria-expanded', 'false');
            if (focusOpener) opener.focus();
        }
    }

    /** @param {Element} bar */
    function bindSubmenu(bar) {
        var sub = subOf(bar);
        var group = bar.querySelector('.flute-i18n-bar__ai');
        var details = bar.querySelector('details');
        if (!sub || !group) return;
        var box = sub;

        if (details) {
            var d = details;
            d.addEventListener('toggle', function () { if (!d.open) closeSub(bar, false); });
        }

        bar.addEventListener('keydown', function (evt) {
            var e = /** @type {KeyboardEvent} */ (evt);
            var t = /** @type {HTMLElement} */ (e.target);
            if (e.key === 'ArrowRight' && t.hasAttribute('data-i18n-ai-open')) {
                e.preventDefault();
                e.stopPropagation();
                openSub(bar, true, false);
                return;
            }
            if (!box.contains(t)) return;
            if (e.key === 'ArrowLeft' || e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                closeSub(bar, true);
                return;
            }
            var list = subItems(box);
            var at = list.indexOf(t);
            /** @type {Record<string, number>} */
            var moves = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: list.length - 1 };
            var next = moves[e.key];
            if (next === undefined || !list.length) return;
            e.preventDefault();
            e.stopPropagation();
            list[(next + list.length) % list.length].focus();
        });

        // Keyboard focus back on another top-level item closes the flyout.
        bar.addEventListener('focusin', function (e) {
            var t = /** @type {Element} */ (e.target);
            if (!box.contains(t) && !t.hasAttribute('data-i18n-ai-open') && t.closest('.flute-more__menu')) closeSub(bar, false);
        });

        var timer = 0;
        group.addEventListener('pointerenter', function (e) {
            if (/** @type {PointerEvent} */ (e).pointerType !== 'mouse') return;
            global.clearTimeout(timer);
            timer = global.setTimeout(function () { openSub(bar, false, true); }, 120);
        });
        group.addEventListener('pointerleave', function (e) {
            if (/** @type {PointerEvent} */ (e).pointerType !== 'mouse') return;
            global.clearTimeout(timer);
            timer = global.setTimeout(function () {
                if (!box.classList.contains('is-cover') && !box.contains(doc.activeElement)) closeSub(bar, false);
            }, 300);
        });
    }

    global.__fluteI18nMenu = { openSub: openSub, closeSub: closeSub, bindSubmenu: bindSubmenu };
})(window);
