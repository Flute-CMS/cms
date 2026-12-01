// @ts-check
(function () {
    'use strict';

    var w = /** @type {any} */ (window);
    if (w.__fluteReactions) return;
    w.__fluteReactions = true;

    var RECENT_MAX = 24,
        ONCE_MS = 2600,
        still = window.matchMedia('(prefers-reduced-motion: reduce)'),
        /** @type {Map<string, Promise<string>>} */ loaded = new Map(),
        seq = 0;

    /** @param {EventTarget|null} target @param {string} selector @returns {HTMLElement|null} */
    var closest = function (target, selector) {
        return target instanceof Element ? /** @type {HTMLElement|null} */ (target.closest(selector)) : null;
    };

    /** @param {string} mode @returns {string[]} */
    var recent = function (mode) {
        try {
            var list = JSON.parse(localStorage.getItem('flute.picks.' + mode) || '[]');
            return Array.isArray(list) ? list.filter(function (k) { return typeof k === 'string'; }) : [];
        } catch (_) {
            return [];
        }
    };

    /** @param {string} mode @param {string} key */
    var remember = function (mode, key) {
        var list = [key].concat(recent(mode).filter(function (k) { return k !== key; })).slice(0, RECENT_MAX);
        try {
            localStorage.setItem('flute.picks.' + mode, JSON.stringify(list));
        } catch (_) {
            /* private mode: picks are not kept */
        }
    };

    /** @param {string} url @returns {Promise<string>} */
    var fetchPicker = function (url) {
        var hit = loaded.get(url);
        if (hit) return hit;
        var request = fetch(url, { credentials: 'same-origin', headers: { 'HX-Request': 'true' } }).then(function (r) {
            if (!r.ok) throw new Error(String(r.status));
            return r.text();
        });
        request.catch(function () { loaded.delete(url); });
        loaded.set(url, request);
        return request;
    };

    /** @param {HTMLElement} picker */
    var mount = function (picker) {
        var id = 'emoji-picker-' + (++seq),
            mode = picker.dataset.mode || 'react';
        picker.querySelectorAll('[data-picker-tab]').forEach(function (tab) {
            var name = tab.getAttribute('data-picker-tab');
            tab.id = id + '-tab-' + name;
            tab.setAttribute('aria-controls', id + '-' + name);
        });
        picker.querySelectorAll('[data-picker-panel]').forEach(function (panel) {
            var name = panel.getAttribute('data-picker-panel');
            panel.id = id + '-' + name;
            if (picker.querySelector('[data-picker-tab]')) panel.setAttribute('aria-labelledby', id + '-tab-' + name);
        });
        var box = picker.querySelector('[data-picker-recent]'),
            grid = box && box.querySelector('.emoji-picker__grid');
        if (box && grid) {
            var into = grid;
            recent(mode).forEach(function (key) {
                var cell = picker.querySelector('[data-picker-group] [data-pick="' + CSS.escape(key) + '"]');
                if (cell) into.appendChild(cell.cloneNode(true));
            });
            /** @type {HTMLElement} */ (box).hidden = grid.children.length === 0;
        }
        var first = picker.querySelector('[data-picker-panel]:not([hidden]) [data-pick]');
        if (first) first.setAttribute('tabindex', '0');
        motion(picker);
    };

    /** @param {HTMLElement} slot */
    var fill = function (slot) {
        var url = slot.getAttribute('data-picker-src');
        if (!url || slot.hasAttribute('data-picker-loaded')) return;
        slot.setAttribute('data-picker-loaded', '');
        fetchPicker(url).then(function (html) {
            slot.innerHTML = html;
            slot.removeAttribute('aria-busy');
            var picker = /** @type {HTMLElement|null} */ (slot.querySelector('[data-emoji-picker]'));
            if (picker) mount(picker);
        }, function () {
            slot.removeAttribute('data-picker-loaded');
            slot.remove();
        });
    };

    /** @param {HTMLElement} picker @param {HTMLElement} tab */
    var select = function (picker, tab) {
        picker.querySelectorAll('[data-picker-tab]').forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.setAttribute('tabindex', on ? '0' : '-1');
        });
        picker.querySelectorAll('[data-picker-panel]').forEach(function (panel) {
            /** @type {HTMLElement} */ (panel).hidden = panel.getAttribute('data-picker-panel') !== tab.getAttribute('data-picker-tab');
        });
        var search = /** @type {HTMLInputElement|null} */ (picker.querySelector('[data-picker-search]'));
        if (search && search.value) filter(picker, search.value);
        var panel = picker.querySelector('[data-picker-panel]:not([hidden])');
        if (panel) panel.scrollTop = 0;
    };

    /** @param {HTMLElement} picker @param {string} query */
    var filter = function (picker, query) {
        var words = query.trim().toLowerCase().split(/\s+/).filter(Boolean),
            panel = picker.querySelector('[data-picker-panel]:not([hidden])');
        if (!panel) return;
        var recentBox = /** @type {HTMLElement|null} */ (panel.querySelector('[data-picker-recent]'));
        if (recentBox && recentBox.querySelector('[data-pick]')) recentBox.hidden = words.length > 0;
        var any = false;
        panel.querySelectorAll('[data-picker-group]').forEach(function (group) {
            var shown = 0;
            group.querySelectorAll('[data-pick]').forEach(function (cell) {
                var text = (cell.getAttribute('data-search') || '') + ' ' + (cell.getAttribute('data-insert') || ''),
                    hit = words.every(function (word) { return text.indexOf(word) !== -1; });
                /** @type {HTMLElement} */ (cell).hidden = !hit;
                if (hit) shown++;
            });
            /** @type {HTMLElement} */ (group).hidden = shown === 0;
            if (shown) any = true;
        });
        var empty = /** @type {HTMLElement|null} */ (panel.querySelector('[data-picker-empty]'));
        if (empty) empty.hidden = any;
    };

    /** @param {HTMLElement} cell @returns {HTMLElement[]} */
    var cellsNear = function (cell) {
        var panel = cell.closest('[data-picker-panel], .reactions__quick');
        return panel ? /** @type {HTMLElement[]} */ (Array.from(panel.querySelectorAll('[data-pick]'))).filter(function (c) {
            return !c.closest('[hidden]') && !c.hidden;
        }) : [];
    };

    /** @param {HTMLElement} menu */
    var dismiss = function (menu) {
        menu.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    };

    /** @param {HTMLTextAreaElement} area @param {string} text */
    var insert = function (area, text) {
        var start = area.selectionStart, end = area.selectionEnd, value = area.value,
            before = value.slice(0, start), after = value.slice(end);
        var piece = (text.charAt(0) === '[' && before && !/\s$/.test(before) ? ' ' : '') + text
            + (text.charAt(0) === '[' && !/^\s/.test(after) ? ' ' : '');
        area.focus();
        // execCommand keeps the field's own undo history; setRangeText is the fallback where it is gone.
        if (!document.execCommand || !document.execCommand('insertText', false, piece)) {
            area.setRangeText(piece, start, end, 'end');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };

    /** @param {Event} event */
    var prefetch = function (event) {
        var opener = closest(event.target, '[data-dropdown-open]'),
            menu = opener && document.getElementById(opener.getAttribute('data-dropdown-open') || ''),
            slot = menu && /** @type {HTMLElement|null} */ (menu.querySelector('[data-picker-src]'));
        if (slot) fill(slot);
    };
    // On a phone the sheet opens on the press and swallows the click that follows, so the press starts the load too.
    document.addEventListener('pointerdown', prefetch, true);
    document.addEventListener('click', prefetch, true);

    document.addEventListener('click', function (event) {
        var picker = closest(event.target, '[data-emoji-picker]'),
            tab = closest(event.target, '[data-picker-tab]');
        if (picker && tab) {
            select(picker, tab);
            return;
        }

        var cell = closest(event.target, '[data-pick]'),
            host = cell && closest(cell, '[data-reactions-for], [data-picker-for]');
        if (!cell || !host) return;
        var key = cell.getAttribute('data-pick') || '',
            popover = closest(host, '[data-dropdown]');
        var field = host.getAttribute('data-picker-for');
        if (field) {
            var area = document.getElementById(field);
            if (area instanceof HTMLTextAreaElement) insert(area, cell.getAttribute('data-insert') || '');
            remember('insert', key);
            if (popover) dismiss(popover);
            return;
        }
        remember('react', key);
        if (!cell.hasAttribute('data-wire-action')) {
            var strip = document.getElementById(host.getAttribute('data-reactions-for') || ''),
                send = strip && strip.querySelector('[data-reactions-send]');
            if (send) {
                send.setAttribute('data-wire-param-key', key);
                /** @type {HTMLElement} */ (send).click();
            }
        }
        if (popover) dismiss(popover);
    });

    document.addEventListener('input', function (event) {
        var search = closest(event.target, '[data-picker-search]'),
            picker = search && closest(search, '[data-emoji-picker]');
        if (picker && search) filter(picker, /** @type {HTMLInputElement} */ (search).value);
    });

    document.addEventListener('keydown', function (event) {
        var tab = closest(event.target, '[data-picker-tab]');
        if (tab && (event.key === 'ArrowRight' || event.key === 'ArrowLeft')) {
            var tabs = Array.from(tab.parentElement ? tab.parentElement.querySelectorAll('[data-picker-tab]') : []),
                next = /** @type {HTMLElement|undefined} */ (tabs[(tabs.indexOf(tab) + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length]);
            var picker = closest(tab, '[data-emoji-picker]');
            if (next && picker) {
                event.preventDefault();
                select(picker, next);
                next.focus();
            }
            return;
        }
        var search = closest(event.target, '[data-picker-search]');
        if (search && event.key === 'ArrowDown') {
            var scope = closest(search, '[data-emoji-picker]'),
                firstCell = scope && /** @type {HTMLElement|null} */ (scope.querySelector('[data-picker-panel]:not([hidden]) [data-pick]:not([hidden])'));
            if (firstCell && !firstCell.closest('[hidden]')) {
                event.preventDefault();
                firstCell.focus();
            }
            return;
        }
        var cell = closest(event.target, '[data-pick]');
        if (!cell) return;
        var cells = cellsNear(cell), at = cells.indexOf(cell);
        if (at === -1) return;
        var columns = 1, top = cells[0].offsetTop;
        while (columns < cells.length && cells[columns].offsetTop === top) columns++;
        var to = { ArrowRight: at + 1, ArrowLeft: at - 1, ArrowDown: at + columns, ArrowUp: at - columns, Home: 0, End: cells.length - 1 }[event.key];
        if (to === undefined) return;
        event.preventDefault();
        if (to < 0 && event.key === 'ArrowUp') {
            var field = closest(cell, '[data-emoji-picker]');
            var input = field && /** @type {HTMLElement|null} */ (field.querySelector('[data-picker-search]'));
            if (input) input.focus();
            return;
        }
        var target = cells[Math.max(0, Math.min(cells.length - 1, to))];
        cell.setAttribute('tabindex', '-1');
        target.setAttribute('tabindex', '0');
        target.focus();
    });

    /** @param {HTMLImageElement} img @param {boolean} on */
    var animate = function (img, on) {
        var src = img.getAttribute('data-emoji-motion');
        if (!src) return;
        if (!img.dataset.still) img.dataset.still = img.src;
        img.src = on && !still.matches ? src : img.dataset.still;
    };

    var lottieLib = /** @type {Promise<any>|null} */ (null);
    var lottie = function () {
        if (w.lottie) return Promise.resolve(w.lottie);
        if (lottieLib) return lottieLib;
        var src = document.querySelector('script[data-lottie]');
        var url = src && src.getAttribute('data-lottie');
        if (!url) return Promise.reject(new Error('lottie'));
        lottieLib = new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = url || '';
            var nonce = /** @type {HTMLScriptElement} */ (src).nonce;
            if (nonce) s.nonce = nonce;
            s.onload = function () { resolve(w.lottie); };
            s.onerror = reject;
            document.head.appendChild(s);
        });
        return lottieLib;
    };

    /** @param {HTMLElement} box */
    var playLottie = function (box) {
        if (box.hasAttribute('data-playing')) return;
        box.setAttribute('data-playing', '');
        Promise.all([lottie(), fetch(box.getAttribute('data-sticker-lottie') || '').then(function (r) { return r.json(); })]).then(function (got) {
            var poster = box.querySelector('img');
            var anim = got[0].loadAnimation({ container: box, renderer: 'svg', loop: true, autoplay: true, animationData: got[1] });
            anim.addEventListener('DOMLoaded', function () { if (poster) poster.remove(); });
            /** @type {any} */ (box)._lottie = anim;
        }, function () {
            box.removeAttribute('data-playing');
        });
    };

    var seen = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            var el = /** @type {HTMLElement} */ (entry.target);
            if (el instanceof HTMLVideoElement) {
                if (entry.isIntersecting && !still.matches) el.play().catch(function () {});
                else el.pause();
                return;
            }
            if (el.hasAttribute('data-sticker-lottie')) {
                var anim = /** @type {any} */ (el)._lottie;
                if (!entry.isIntersecting) { if (anim) anim.pause(); return; }
                if (still.matches) return;
                if (anim) anim.play(); else playLottie(el);
                return;
            }
            if (entry.isIntersecting && el instanceof HTMLImageElement && !el.hasAttribute('data-played')) {
                var img = el;
                img.setAttribute('data-played', '');
                animate(img, true);
                window.setTimeout(function () { animate(img, false); }, ONCE_MS);
                /** @type {IntersectionObserver} */ (seen).unobserve(el);
            }
        });
    }, { rootMargin: '64px' }) : null;

    /** @param {ParentNode} root */
    var motion = function (root) {
        if (!seen) return;
        root.querySelectorAll('[data-sticker-video], [data-sticker-lottie], img[data-emoji-motion][data-emoji-play="once"]').forEach(function (el) {
            if (el.hasAttribute('data-watched')) return;
            el.setAttribute('data-watched', '');
            /** @type {IntersectionObserver} */ (seen).observe(el);
        });
    };

    document.addEventListener('pointerover', function (event) {
        var img = closest(event.target, 'img[data-emoji-motion][data-emoji-play="hover"]');
        if (img) animate(/** @type {HTMLImageElement} */ (img), true);
    });
    document.addEventListener('pointerout', function (event) {
        var img = closest(event.target, 'img[data-emoji-motion][data-emoji-play="hover"]');
        if (img) animate(/** @type {HTMLImageElement} */ (img), false);
    });

    var scan = function () { motion(document); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan);
    else scan();
    document.addEventListener('htmx:afterSettle', scan);
    document.addEventListener('flute:wire-settled', scan);
})();
