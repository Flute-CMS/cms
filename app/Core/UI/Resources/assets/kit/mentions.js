// @ts-check
// `@login` hints for any `textarea[data-mentions]` / `input[data-mentions]`: the attribute holds the address
// that answers `?q=<typed>` with `[{login, name, avatar}]`. One list per document, placed at the caret.
(function () {
    'use strict';

    var w = /** @type {any} */ (window);
    if (w.__fluteMentions) return;
    w.__fluteMentions = true;

    var TYPED = /(?:^|[^\p{L}\p{N}_@.])@([\p{L}\p{N}_][\p{L}\p{N}_.-]{0,31})$/u;
    var GAP = 4;
    var EDGE = 8;

    /** @type {HTMLElement|null} */
    var list = null;
    /** @type {HTMLTextAreaElement|HTMLInputElement|null} */
    var field = null;
    /** @type {number|undefined} */
    var timer;
    /** @type {AbortController|null} */
    var pending = null;
    var seq = 0;

    /** @param {EventTarget|null} target @returns {HTMLTextAreaElement|HTMLInputElement|null} */
    function fieldOf(target) {
        if (target instanceof HTMLTextAreaElement && target.hasAttribute('data-mentions')) return target;
        if (target instanceof HTMLInputElement && target.hasAttribute('data-mentions') && /^(text|search)$/.test(target.type)) return target;
        return null;
    }

    /** @param {HTMLTextAreaElement|HTMLInputElement} input @returns {string|null} */
    function typed(input) {
        var match = TYPED.exec(input.value.slice(0, input.selectionStart || 0));
        return match ? match[1] : null;
    }

    function isOpen() {
        return !!list && list.isConnected && !list.hidden;
    }

    function close() {
        window.clearTimeout(timer);
        if (pending) pending.abort();
        pending = null;
        if (field) {
            field.setAttribute('aria-expanded', 'false');
            field.removeAttribute('aria-activedescendant');
        }
        if (!list) return;
        if (typeof list.hidePopover === 'function' && list.matches(':popover-open')) list.hidePopover();
        list.hidden = true;
        list.textContent = '';
    }

    // Inside an open modal dialog the list must live in it: everything outside is inert there.
    /** @param {HTMLTextAreaElement|HTMLInputElement} input */
    function host(input) {
        var dialog = input.closest('dialog[open]');
        var parent = dialog || document.body;
        if (!list || !list.isConnected) {
            list = document.createElement('div');
            list.className = 'mentions';
            list.id = 'flute-mentions';
            list.setAttribute('role', 'listbox');
            list.setAttribute('popover', 'manual');
            list.hidden = true;
        }
        if (list.parentNode !== parent) parent.appendChild(list);
        list.setAttribute('aria-label', input.getAttribute('data-mentions-label') || '@');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-autocomplete', 'list');
        return list;
    }

    /** The caret's box in viewport coordinates; an input or an unmeasurable field gives its own box. */
    /** @param {HTMLTextAreaElement|HTMLInputElement} input @returns {{left: number, top: number, bottom: number}} */
    function caret(input) {
        var box = input.getBoundingClientRect();
        if (!(input instanceof HTMLTextAreaElement)) return { left: box.left, top: box.top, bottom: box.bottom };
        var style = window.getComputedStyle(input);
        var mirror = document.createElement('div');
        ['box-sizing', 'width', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border-top-width', 'border-right-width',
            'border-bottom-width', 'border-left-width', 'border-style', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height',
            'letter-spacing', 'word-spacing', 'text-indent', 'tab-size'].forEach(function (key) {
            mirror.style.setProperty(key, style.getPropertyValue(key));
        });
        mirror.style.position = 'fixed';
        mirror.style.visibility = 'hidden';
        mirror.style.whiteSpace = 'pre-wrap';
        mirror.style.overflowWrap = 'break-word';
        mirror.style.left = '0';
        mirror.style.top = '0';
        // Anchored at the `@`, so the list does not slide while the login grows.
        var end = input.selectionStart || 0;
        var sign = input.value.lastIndexOf('@', end - 1);
        mirror.textContent = input.value.slice(0, sign === -1 ? end : sign);
        var mark = document.createElement('span');
        mark.textContent = '​';
        mirror.appendChild(mark);
        document.body.appendChild(mirror);
        var at = mark.getBoundingClientRect();
        mirror.remove();
        var line = parseFloat(style.lineHeight) || at.height || parseFloat(style.fontSize) * 1.4;
        var top = Math.min(Math.max(box.top + at.top - input.scrollTop, box.top), box.bottom - line);
        var left = Math.min(box.left + at.left - input.scrollLeft, box.right - EDGE);
        return { left: left, top: top, bottom: top + line };
    }

    function place() {
        if (!list || !field || !isOpen()) return;
        var spot = caret(field);
        var view = window.visualViewport;
        var width = view ? view.width : window.innerWidth;
        var height = view ? view.height + view.offsetTop : window.innerHeight;
        var size = list.getBoundingClientRect();
        var left = Math.max(EDGE, Math.min(spot.left, width - size.width - EDGE));
        var below = height - spot.bottom - GAP - EDGE;
        var top = size.height > below && spot.top - GAP - EDGE > below ? spot.top - GAP - size.height : spot.bottom + GAP;
        list.style.left = Math.round(left) + 'px';
        list.style.top = Math.round(top) + 'px';
    }

    /** @param {number} index */
    function select(index) {
        if (!list || !field) return;
        var options = list.querySelectorAll('[role="option"]');
        options.forEach(function (option, i) {
            option.setAttribute('aria-selected', i === index ? 'true' : 'false');
            if (i === index) {
                if (field) field.setAttribute('aria-activedescendant', option.id);
                option.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function current() {
        if (!list) return -1;
        var options = Array.prototype.slice.call(list.querySelectorAll('[role="option"]'));
        return options.findIndex(function (/** @type {Element} */ o) { return o.getAttribute('aria-selected') === 'true'; });
    }

    /** @param {string} login */
    function choose(login) {
        var input = field;
        if (!input || login === '') return;
        var at = input.selectionStart || 0;
        var typedPart = /@[\p{L}\p{N}_.-]*$/u.exec(input.value.slice(0, at));
        close();
        if (!typedPart) return;
        input.setRangeText('@' + login + ' ', at - typedPart[0].length, at, 'end');
        input.focus();
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    /** @param {HTMLTextAreaElement|HTMLInputElement} input @param {Array<{login: string, name: string, avatar: string}>} people */
    function show(input, people) {
        var box = host(input);
        box.textContent = '';
        people.forEach(function (person, i) {
            var option = document.createElement('div');
            option.className = 'mentions__item';
            option.id = 'flute-mention-' + i;
            option.setAttribute('role', 'option');
            option.setAttribute('data-login', person.login);
            var face = document.createElement('img');
            face.src = person.avatar;
            face.alt = '';
            face.loading = 'lazy';
            var who = document.createElement('span');
            who.textContent = person.name || person.login;
            var at = document.createElement('small');
            at.textContent = '@' + person.login;
            option.append(face, who, at);
            box.appendChild(option);
        });
        if (people.length === 0) {
            var none = document.createElement('div');
            none.className = 'mentions__empty';
            none.textContent = input.getAttribute('data-mentions-empty') || '—';
            box.appendChild(none);
        }
        field = input;
        box.hidden = false;
        // ponytail: without the Popover API the list stays a fixed box; inside a translated bottom sheet it may drift.
        if (typeof box.showPopover === 'function' && !box.matches(':popover-open')) box.showPopover();
        input.setAttribute('aria-expanded', 'true');
        select(0);
        place();
    }

    document.addEventListener('input', function (event) {
        var input = fieldOf(event.target);
        if (!input) return;
        var login = typed(input);
        window.clearTimeout(timer);
        if (login === null) {
            if (field === input) close();
            return;
        }
        var url = input.getAttribute('data-mentions') || '';
        if (url === '') return;
        const asked = login;
        const typing = input;
        timer = window.setTimeout(function () {
            if (pending) pending.abort();
            pending = typeof AbortController === 'function' ? new AbortController() : null;
            var mine = ++seq;
            fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(asked), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: pending ? pending.signal : undefined,
            })
                .then(function (response) { return response.ok ? response.json() : []; })
                .then(function (/** @type {unknown} */ people) {
                    if (mine !== seq) return;
                    if (!Array.isArray(people) || document.activeElement !== typing || typed(typing) !== asked) {
                        if (field === typing) close();
                        return;
                    }
                    show(typing, /** @type {Array<{login: string, name: string, avatar: string}>} */ (people));
                })
                .catch(function () { /* aborted or offline: the field stays a plain field */ });
        }, 180);
    });

    // Capture: the list wins Enter/Tab/Esc over a field's own handler (a chat sends on Enter, a dialog closes on Esc).
    document.addEventListener(
        'keydown',
        function (event) {
            if (!isOpen() || !list || event.target !== field || event.isComposing) return;
            var count = list.querySelectorAll('[role="option"]').length;
            var at = current();
            if (count === 0 && event.key !== 'Escape') return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                select((at + (event.key === 'ArrowDown' ? 1 : -1) + count) % count);
            } else if ((event.key === 'Enter' || event.key === 'Tab') && at >= 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                var option = list.querySelectorAll('[role="option"]')[at];
                choose(option ? option.getAttribute('data-login') || '' : '');
            } else if (event.key === 'Escape') {
                close();
            } else {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
        },
        true
    );

    // mousedown keeps the focus (and the phone keyboard) in the field; click picks.
    document.addEventListener('mousedown', function (event) {
        if (list && event.target instanceof Node && list.contains(event.target)) event.preventDefault();
    });

    document.addEventListener('click', function (event) {
        var option = list && event.target instanceof Element ? event.target.closest('.mentions__item') : null;
        if (option && list && list.contains(option)) choose(option.getAttribute('data-login') || '');
    });

    document.addEventListener('focusout', function (event) {
        if (event.target === field) close();
    });

    document.addEventListener('selectionchange', function () {
        if (field && isOpen() && document.activeElement === field && typed(field) === null) close();
    });

    // Measuring the caret mirrors the field and forces layout: once a frame is enough.
    var placing = 0;
    function placeSoon() {
        if (placing || !isOpen()) return;
        placing = requestAnimationFrame(function () {
            placing = 0;
            place();
        });
    }
    window.addEventListener('scroll', placeSoon, true);
    window.addEventListener('resize', placeSoon);
    if (window.visualViewport) window.visualViewport.addEventListener('resize', placeSoon);

    // A swap may take the field away (htmx navigation, a closed dialog): the list goes with it.
    document.addEventListener('htmx:afterSettle', function () {
        if (field && !field.isConnected) {
            close();
            field = null;
        }
    });
})();
