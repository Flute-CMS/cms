// @ts-check
/**
 * Flute AI at a text field. Textareas get it by default; `data-ai="false"` on the control or an ancestor opts out.
 */
(/** @param {any} global */ function (global) {
    'use strict';

    var doc = /** @type {Document} */ (global.document);
    if (!doc || global.FluteFieldAI) return;

    // A textarea without a name is some widget's own input (code editors, the composer), not a form field.
    var FIELDS = 'textarea[name]:not([data-editor]), input[data-ai]:not([data-editor]), [data-i18n-pane] > input:is([type="text"], :not([type])):not([data-editor])';
    // The assistant's own composer, the Translations grid (it has its own AI) and opted-out parts.
    var SKIP = '[data-ai="false"], [data-ai-dock], .flute-aip, [data-i18n-table], .flute-fieldai-pop';

    /** @type {HTMLElement|null} */
    var pop = null;
    /** @type {Element|null} the control the open popover belongs to; ids are optional, so compared by node */
    var popFor = null;
    /** @type {AbortController|null} */
    var job = null;
    /** The bot on a field's AI button while its answer is written. @type {WeakMap<HTMLElement, {release(): void}>} */
    var bots = new WeakMap();

    function backend() { return global.FluteAIBackend || {}; }
    function rt() { return (global.FluteRichText || {}); }
    /** @param {string} key @param {string} fallback */
    function t(key, fallback) { return (rt().i18n || {})[key] || fallback; }

    /** @param {Element} el */
    function wanted(el) {
        var c = /** @type {HTMLInputElement} */ (el);
        return !c.readOnly && !c.disabled && !c.hidden && !c.closest(SKIP) && !c.hasAttribute('data-ai-ready')
            && global.getComputedStyle(c).display !== 'none';
    }

    /** @param {HTMLElement} control */
    function paneOf(control) {
        var field = control.closest('[data-i18n-field]');
        return field && field.querySelectorAll('[data-i18n-pane]').length > 1 ? field : null;
    }

    /** @param {ParentNode} root */
    function scan(root) {
        if (!backend().entry) return;
        root.querySelectorAll(FIELDS).forEach(function (el) {
            if (wanted(el)) attach(/** @type {HTMLInputElement} */ (el));
        });
    }

    /** @param {HTMLInputElement} control */
    function attach(control) {
        control.setAttribute('data-ai-ready', '');
        var box = doc.createElement('span');
        box.className = 'flute-fieldai' + (control.tagName === 'TEXTAREA' ? ' flute-fieldai--area' : '');
        // Moving a node drops its focus: a field focused before the scan (a row just added) keeps it.
        var focused = doc.activeElement === control;
        control.parentNode && control.parentNode.insertBefore(box, control);
        box.appendChild(control);
        if (focused) control.focus({ preventScroll: true });
        var btn = doc.createElement('button');
        btn.type = 'button';
        btn.className = 'flute-fieldai__btn';
        btn.setAttribute('aria-haspopup', 'menu');
        btn.setAttribute('aria-label', t('ai_tip', 'Flute AI'));
        btn.setAttribute('data-tooltip', t('ai_tip', 'Flute AI'));
        btn.innerHTML = ((global.FluteAIL10n || {}).cardIcons || {}).ai || '';
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            if (pop && popFor === control && pop.dataset.kind === 'menu') { close(); return; }
            menu(control, btn);
        });
        box.appendChild(btn);
    }

    function close() {
        if (job) { job.abort(); job = null; }
        doc.querySelectorAll('.flute-fieldai.flute-ai-working').forEach(function (b) { ending(/** @type {HTMLElement} */ (b)); });
        if (!pop) return;
        try { pop.hidePopover(); } catch (e) { /* not shown */ }
        pop.remove();
        pop = null;
        popFor = null;
    }

    /** @param {HTMLElement} box */
    function ending(box) {
        var bot = bots.get(box);
        if (bot) {
            bots.delete(box);
            bot.release();
            global.setTimeout(function () {
                var btn = box.querySelector('.flute-fieldai__btn');
                if (btn && !bots.has(box)) btn.classList.remove('has-bot');
            }, 320);
        }
        box.classList.replace('flute-ai-working', 'flute-ai-ending');
        global.setTimeout(function () { box.classList.remove('flute-ai-ending'); }, 260);
    }

    /** @param {string} kind @param {HTMLElement} control @param {HTMLElement} anchor */
    function open(kind, control, anchor) {
        close();
        var el = doc.createElement('div');
        el.className = 'flute-fieldai-pop flute-fieldai-pop--' + kind;
        el.setAttribute('popover', 'manual');
        el.dataset.kind = kind;
        // Inside the page or the overlay: the kit's button styles are scoped there; showPopover() lifts it to the top layer.
        (control.closest('#flute-admin-overlay, .flute-ui-page, dialog') || doc.body).appendChild(el);
        pop = el;
        popFor = control;
        try { el.showPopover(); } catch (e) { /* older browser: stays in flow, still usable */ }
        place(el, anchor, kind === 'menu' ? 0 : (control.closest('.flute-fieldai') || control).getBoundingClientRect().width);
        return el;
    }

    /** @param {HTMLElement} el @param {HTMLElement} anchor @param {number} width */
    function place(el, anchor, width) {
        var r = anchor.getBoundingClientRect();
        var box = anchor.closest('.flute-fieldai') || anchor;
        var f = box.getBoundingClientRect();
        if (width) el.style.width = Math.max(300, Math.min(width, global.innerWidth - 16)) + 'px';
        var w = el.offsetWidth, h = el.offsetHeight;
        var left = width ? f.left : r.right - w;
        var top = (width ? f.bottom : r.bottom) + 6;
        if (top + h > global.innerHeight - 8) top = Math.max(8, (width ? f.top : r.top) - h - 6);
        el.style.left = Math.max(8, Math.min(left, global.innerWidth - w - 8)) + 'px';
        el.style.top = top + 'px';
    }

    /** @param {HTMLElement} parent @param {string} label @param {() => void} run */
    function item(parent, label, run) {
        var b = doc.createElement('button');
        b.type = 'button';
        b.setAttribute('role', 'menuitem');
        b.textContent = label;
        b.addEventListener('click', function () {
            if (!backend().enabled) { offer(); return; }
            run();
        });
        parent.appendChild(b);
        return b;
    }

    function offer() {
        close();
        var url = backend().offer;
        if (!url) return;
        if (backend().offerTab) global.open(url, '_blank', 'noopener');
        else global.location.assign(url);
    }

    /** @param {HTMLInputElement} control @param {HTMLElement} btn */
    function menu(control, btn) {
        var el = open('menu', control, btn);
        el.setAttribute('role', 'menu');
        var single = control.tagName !== 'TEXTAREA';
        var has = control.value.trim() !== '';
        /** @param {Record<string, string>} cmd */
        function edit(cmd) { return function () { preview(control, cmd, single); }; }
        if (has) {
            item(el, t('ai_improve', 'Improve'), edit({ action: 'improve' }));
            item(el, t('ai_fix', 'Fix mistakes'), edit({ action: 'fix' }));
            item(el, t('ai_shorten', 'Shorten'), edit({ action: 'shorten' }));
            var field = paneOf(control);
            if (field) item(el, t('ai_fill_langs', 'Fill the other languages'), function () { fillLanguages(control, /** @type {Element} */ (field)); });
            var AI = rt().ai;
            (AI && AI.translateTargets ? AI.translateTargets(control) : []).forEach(function (/** @type {{code: string, name: string}} */ l) {
                item(el, t('ai_translate_to', 'Translate: :lang').replace(':lang', l.name), edit({ action: 'translate', lang: AI.langLabel(l) }));
            });
        }
        var ask = doc.createElement('input');
        ask.type = 'text';
        ask.className = 'flute-fieldai-pop__ask';
        ask.placeholder = has ? t('ai_custom_ph', 'What should AI do with the text?') : t('ai_write_ph', 'What should it write?');
        ask.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || ask.value.trim() === '') return;
            e.preventDefault();
            if (!backend().enabled) { offer(); return; }
            preview(control, { action: 'custom', instruction: ask.value.trim() }, single);
        });
        el.appendChild(ask);
        if (!backend().enabled) {
            var url = backend().offer;
            var note = doc.createElement(url ? 'a' : 'p');
            note.className = 'flute-fieldai-pop__offer';
            note.textContent = url ? backend().offerAction : backend().offerText;
            if (url) {
                note.setAttribute('href', url);
                note.setAttribute('hx-boost', 'false');
                if (backend().offerTab) { note.setAttribute('target', '_blank'); note.setAttribute('rel', 'noopener'); }
            }
            el.appendChild(note);
        }
        var first = /** @type {HTMLElement|null} */ (el.querySelector('button, input'));
        if (first) first.focus();
    }

    /** @param {HTMLInputElement} control */
    function previewFrame(control) {
        var el = open('preview', control, control);
        var body = doc.createElement('div');
        body.className = 'flute-fieldai-pop__text';
        body.textContent = t('ai_working', 'Writing…');
        body.setAttribute('aria-live', 'polite');
        var foot = doc.createElement('div');
        foot.className = 'flute-fieldai-pop__foot';
        var cancel = doc.createElement('button');
        cancel.type = 'button';
        cancel.className = 'flute-ui-button flute-ui-button--ghost flute-ui-button--small';
        cancel.textContent = t('ai_discard', 'Cancel');
        cancel.addEventListener('click', function () { close(); control.focus(); });
        var apply = doc.createElement('button');
        apply.type = 'button';
        apply.className = 'flute-ui-button flute-ui-button--primary flute-ui-button--small';
        apply.textContent = t('ai_apply', 'Apply');
        apply.disabled = true;
        foot.append(cancel, apply);
        el.append(body, foot);
        var box = /** @type {HTMLElement} */ (control.closest('.flute-fieldai'));
        box.classList.add('flute-ai-working');
        var mark = /** @type {HTMLElement | null} */ (box.querySelector('.flute-fieldai__btn'));
        if (mark && global.FluteBotAvatar && global.FluteBotAvatar.spot && !bots.has(box)) {
            mark.classList.add('has-bot');
            bots.set(box, global.FluteBotAvatar.spot(mark, { size: 22 }));
        }
        return { el: el, body: body, apply: apply, box: box };
    }

    /** @param {HTMLInputElement} control @param {Record<string, string>} cmd @param {boolean} single */
    function preview(control, cmd, single) {
        var AI = rt().ai;
        if (!AI || !AI.stream) return;
        var ui = previewFrame(control);
        var text = '';
        job = new AbortController();
        AI.stream({
            action: cmd.action, lang: cmd.lang || AI.langLabel(AI.localeOf(control)), instruction: cmd.instruction || '',
            text: control.value, format: 'text', single: single, humanize: false,
        }, {
            /** @param {string} d */
            delta: function (d) { text += d; ui.body.textContent = text; },
            /** @param {string} full */
            done: function (full) {
                text = full || text;
                if (single) text = text.replace(/\s*[\r\n]+\s*/g, ' ').trim();
                ui.body.textContent = text;
                ending(ui.box);
                ui.apply.disabled = text === '';
                ui.apply.onclick = function () { close(); set(control, text); };
                ui.apply.focus();
            },
            /** @param {any} err */
            error: function (err) { failed(ui, err); },
        }, job.signal);
    }

    /** @param {{body: HTMLElement, box: HTMLElement}} ui @param {any} err */
    function failed(ui, err) {
        ending(ui.box);
        var msg = err && err.message ? String(err.message) : '';
        ui.body.textContent = err && err.worded ? msg
            : /quota|429/i.test(msg) ? t('ai_err_quota', 'AI request limit reached') : t('ai_error', 'That did not work. Try again.');
        ui.body.classList.add('is-error');
    }

    /** @param {HTMLInputElement} control @param {string} value */
    function set(control, value) {
        control.value = value;
        control.dispatchEvent(new Event('input', { bubbles: true }));
        control.dispatchEvent(new Event('change', { bubbles: true }));
        control.focus();
        var fx = global.FluteEffects;
        if (fx && fx.reveal) fx.reveal(control);
    }

    /** @param {HTMLInputElement} control @param {Element} field */
    function fillLanguages(control, field) {
        var pane = control.closest('[data-i18n-pane]');
        var source = pane ? pane.getAttribute('data-i18n-pane') || '' : '';
        /** @type {Record<string, HTMLInputElement>} */
        var targets = {};
        field.querySelectorAll('[data-i18n-pane]').forEach(function (p) {
            var code = p.getAttribute('data-i18n-pane') || '';
            var el = /** @type {HTMLInputElement|null} */ (p.querySelector('input, textarea'));
            if (code !== source && el) targets[code] = el;
        });
        var ui = previewFrame(control);
        var meta = doc.querySelector('meta[name="csrf-token"]');
        job = new AbortController();
        global.fetch(global.Flute ? global.Flute.url('/admin/ai/translate') : '/admin/ai/translate', {
            method: 'POST', credentials: 'same-origin', signal: job.signal,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': meta ? meta.getAttribute('content') || '' : '' },
            body: JSON.stringify({ source: source, items: [{ key: 'f', text: control.value, format: 'text', targets: Object.keys(targets) }] }),
        }).then(function (/** @type {Response} */ res) {
            return res.json().then(function (/** @type {any} */ json) {
                if (!res.ok) throw Object.assign(new Error(json && json.error ? json.error : 'HTTP ' + res.status), { worded: !!(json && json.error) });
                return json;
            });
        }).then(function (/** @type {any} */ json) {
            /** @type {Record<string, string>} */
            var got = (json.results || {}).f || {};
            ending(ui.box);
            ui.body.replaceChildren();
            var names = {};
            (rt().locales || []).forEach(function (/** @type {{code: string, name: string}} */ l) { /** @type {any} */ (names)[l.code] = l.name; });
            Object.keys(got).forEach(function (code) {
                var row = doc.createElement('p');
                var tag = doc.createElement('b');
                tag.textContent = (/** @type {any} */ (names)[code] || code.toUpperCase()) + ' · ';
                row.append(tag, doc.createTextNode(got[code]));
                ui.body.appendChild(row);
            });
            if (!Object.keys(got).length) { failed(ui, null); return; }
            ui.apply.disabled = false;
            ui.apply.onclick = function () {
                close();
                Object.keys(got).forEach(function (code) { if (targets[code]) set(targets[code], got[code]); });
                control.focus();
            };
            ui.apply.focus();
        }).catch(function (/** @type {any} */ err) {
            if (err && err.name === 'AbortError') return;
            failed(ui, err);
        });
    }

    doc.addEventListener('pointerdown', function (e) {
        var target = /** @type {Element} */ (e.target);
        if (pop && !pop.contains(target) && !(target.closest && target.closest('.flute-fieldai__btn'))) close();
    }, true);
    doc.addEventListener('keydown', function (e) {
        if (!pop) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            close();
            return;
        }
        if (pop.dataset.kind !== 'menu' || (e.key !== 'ArrowDown' && e.key !== 'ArrowUp')) return;
        var items = Array.prototype.slice.call(pop.querySelectorAll('button, input'));
        var at = items.indexOf(doc.activeElement);
        e.preventDefault();
        var next = items[(at + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length];
        if (next) next.focus();
    }, true);

    // Forms arrive later too: htmx swaps, lazy modals, fragment reloads.
    var scheduled = false;
    function later() {
        if (scheduled) return;
        scheduled = true;
        global.requestAnimationFrame(function () { scheduled = false; scan(doc); });
    }
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', function () { scan(doc); });
    else scan(doc);
    new global.MutationObserver(later).observe(doc.documentElement, { childList: true, subtree: true });

    global.FluteFieldAI = { scan: scan, close: close };
})(window);
