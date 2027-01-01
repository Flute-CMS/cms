// @ts-check
/**
 * Inspector host for the selected block: header (back, title, type), tabs, and the Настройки tab.
 * Вид and Код are registered by their own files: `register(tab, render)`, where
 * `render(host, doc, block)` fills `host` and may return a cleanup. `block` is the full
 * `studio.content/block` payload. Nothing re-renders while focus is inside the inspector: typing
 * keeps its caret; the refresh runs when focus leaves. `refresh()` forces it (a tab after its own op).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.inspector) return;

    var doc = global.document;
    var boot = S.boot || {};
    var TABS = ['settings', 'look', 'code'];
    // «Код» joins the tab row only for someone who once opened it from the block menu.
    var CODE_SHOWN = 'flute.studio.code.shown';
    var codeOpened = false;
    /** @type {Record<string, (host: HTMLElement, doc: StudioDocKey, block: any) => void | (() => void)>} */
    var tabs = {};
    /** @type {HTMLElement | null} */
    var root = null;
    var parts = /** @type {{ glyph: HTMLElement, heading: HTMLElement, notice: HTMLElement, type: HTMLElement, more: HTMLElement, strip: HTMLElement, list: HTMLElement, indicator: HTMLElement, body: HTMLElement }} */ ({});
    /** What is on screen: block, the revision it was read at, the tab, the settings values shown. */
    var shown = /** @type {{ doc: StudioDocKey, id: string, revision: number, tab: string, values: Record<string, string> } | null} */ (null);
    /** @type {(() => void) | null} */
    var cleanup = null;
    var ask = 0;
    var stale = false;
    /** A read failed offline: the settings come back on their own when the connection does. */
    var waiting = false;
    var built = '';

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    function focused() {
        return !!root && root.contains(doc.activeElement);
    }

    function codeShown() {
        try { return codeOpened || global.localStorage.getItem(CODE_SHOWN) === '1'; } catch (e) { return codeOpened; }
    }

    function available() {
        var sel = S.store.get().selection;

        if (sel && S.foreignInserts && S.foreignInserts.mine(sel.doc)) return ['settings'];
        return TABS.filter(function (tab) {
            return tab === 'settings' || (!!tabs[tab] && (tab !== 'code' || (!!(boot.can && boot.can.css) && codeShown())));
        });
    }

    function tabNow() {
        var tab = S.store.get().tab;

        return available().indexOf(tab) !== -1 ? tab : 'settings';
    }

    /** Tab buttons are built only when the set of tabs changes; selection is updated in place so focus stays. */
    function strip() {
        var list = available();
        var now = tabNow();

        parts.strip.hidden = list.length < 2;
        if (list.join() !== built) {
            built = list.join();
            parts.list.replaceChildren.apply(parts.list, [parts.indicator].concat(list.map(function (tab) {
                var el = /** @type {HTMLButtonElement} */ (node('button', 'tabs__tab'));

                el.type = 'button';
                el.append(S.icon(tab), node('span', '', S.t('inspector.' + tab)));
                // Code is for the few who write templates: a quiet tab apart from the two everyone uses.
                if (tab === 'code') {
                    el.classList.add('studio-inspector__aside');
                    el.setAttribute('data-tooltip', S.t('inspector.code_tip'));
                }
                el.id = 'studio-inspector-tab-' + tab;
                el.setAttribute('role', 'tab');
                el.setAttribute('aria-controls', parts.body.id);
                el.setAttribute('data-studio-inspector-tab', tab);
                el.addEventListener('click', function () { S.store.set({ tab: tab }); });

                return el;
            })));
        }
        parts.list.querySelectorAll('[role="tab"]').forEach(function (el) {
            var on = el.getAttribute('data-studio-inspector-tab') === now;

            el.setAttribute('aria-selected', on ? 'true' : 'false');
            el.setAttribute('data-selected', on ? 'true' : 'false');
            /** @type {HTMLElement} */ (el).tabIndex = on ? 0 : -1;
        });
        parts.body.setAttribute('aria-labelledby', 'studio-inspector-tab-' + now);
        S.motion.slide(parts.indicator, /** @type {HTMLElement | null} */ (parts.list.querySelector('[aria-selected="true"]')));
    }

    /** @param {KeyboardEvent} event */
    function keyTabs(event) {
        var tabs0 = Array.prototype.slice.call(parts.list.querySelectorAll('[role="tab"]'));
        var at = tabs0.indexOf(doc.activeElement);
        var to = { ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: tabs0.length - 1 }[event.key];

        if (at === -1 || to === undefined) return;
        event.preventDefault();
        to = (to + tabs0.length) % tabs0.length;
        tabs0[to].focus();
        S.store.set({ tab: tabs0[to].getAttribute('data-studio-inspector-tab') });
    }

    function drop() {
        if (cleanup) cleanup();
        cleanup = null;
    }

    /** @param {unknown} value */
    function key(value) {
        return JSON.stringify(value === undefined ? '' : value);
    }

    /** @param {StudioDocKey} key0 @param {any} block */
    function settings(key0, block) {
        var fields = Array.isArray(block.fields) ? block.fields : [];
        var values = (shown && shown.values) || {};
        var box = node('div', 'studio-inspector__fields');

        fields.forEach(function (/** @type {any} */ field) {
            box.appendChild(fieldEl(key0, block.id, field, (block.settings || {})[field.key], values));
        });
        if (!fields.length) box.appendChild(node('p', 'studio-inspector__empty', S.t('inspector.no_fields')));
        parts.body.replaceChildren(box);

        return values;
    }

    /** @param {StudioDocKey} key0 @param {string} id @param {any} field @param {unknown} value @param {Record<string, string>} values */
    function fieldEl(key0, id, field, value, values) {
        values[field.key] = key(value);

        var el = S.fields.control(field, value, function (next) {
            /** @type {Record<string, unknown>} */
            var patch = {};

            values[field.key] = key(next);
            patch[field.key] = next;
            S.ops.apply(key0, 'settings', { section: id, settings: patch }).then(function (result) {
                // A refused value stays as typed, with the server's reason under the field.
                if (!result.ok && result.status !== 'stale') S.fields.invalid(el, String(result.message || S.t('status.failed')));
            });
        });

        return el;
    }

    /** Rebuilds only the fields whose value moved (focus is outside). @param {any} block */
    function patch(block) {
        var values = /** @type {NonNullable<typeof shown>} */ (shown).values;

        (Array.isArray(block.fields) ? block.fields : []).forEach(function (/** @type {any} */ field) {
            var value = (block.settings || {})[field.key];
            var old = parts.body.querySelector('.studio-inspector__fields > [data-studio-field="' + CSS.escape(field.key) + '"]');

            // Never under the caret, never over a repeater row the author is still filling in.
            if (!old || values[field.key] === key(value) || old.contains(doc.activeElement) || old.hasAttribute('data-studio-pending')) return;
            // A press in progress: swapping the element now would swallow its click; the next refresh catches up.
            if (old.matches(':active')) return void (stale = true);
            old.replaceWith(fieldEl(/** @type {NonNullable<typeof shown>} */ (shown).doc, block.id, field, value, values));
        });
    }

    /**
     * One line above the tab: a hidden block says so with «Показать».
     * @param {StudioDocKey} key0 @param {any} block
     */
    function notice(key0, block) {
        var line = parts.notice;
        var kind = block.hidden ? 'hidden' : '';
        var was = line.getAttribute('data-kind') || '';

        if (kind === was && (kind !== 'hidden' || line.getAttribute('data-id') === block.id)) return;
        line.setAttribute('data-kind', kind);
        line.setAttribute('data-id', block.id);
        line.replaceChildren();
        if (kind === 'hidden') {
            var show = /** @type {HTMLButtonElement} */ (node('button', 'button button--sm button--secondary', S.t('block.show')));

            show.type = 'button';
            show.setAttribute('data-studio-inspector-show', '');
            show.addEventListener('click', function () { S.app.act(key0, block.id, 'toggle').then(function () { refresh(true, true); }); });
            line.append(S.icon('hide'), node('span', '', S.t('inspector.hidden')), show);
        }
        if (!!kind !== !!was) S.motion.toggle(line, !!kind);
        else line.hidden = !kind;
    }

    function quiet() {
        parts.notice.hidden = true;
        parts.notice.removeAttribute('data-kind');
    }

    /** @param {StudioDocKey} key0 @param {any} block @param {number} revision */
    function render(key0, block, revision) {
        var tab = tabNow();
        var same = !!shown && shown.doc === key0 && shown.id === block.id && shown.tab === tab;
        var switched = !!shown && shown.doc === key0 && shown.id === block.id && shown.tab !== tab;
        var type = boot.types && boot.types[block.type];

        parts.glyph.replaceChildren(S.icon('type:' + block.type));
        parts.heading.textContent = block.title || (type && type.label) || block.type;
        parts.type.textContent = (type && type.label) || block.type;
        parts.type.hidden = parts.type.textContent === parts.heading.textContent;
        parts.heading.title = parts.heading.textContent;
        strip();
        notice(key0, block);
        if (same && tab === 'settings') {
            patch(block);
            /** @type {NonNullable<typeof shown>} */ (shown).revision = revision;

            return;
        }
        drop();
        shown = { doc: key0, id: block.id, revision: revision, tab: tab, values: {} };
        if (tab === 'settings') settings(key0, block);
        else {
            parts.body.replaceChildren();
            cleanup = tabs[tab](parts.body, key0, block) || null;
        }
        // Only the body answers a tab switch; the head and the tab strip stay still.
        if (switched) S.motion.enter(parts.body, 'rise');
    }

    /**
     * Selection, revision or tab moved: read the block (store cache first) and show it.
     * @param {boolean} [force] read again even at the same revision @param {boolean} [now] even with focus inside
     */
    function refresh(force, now) {
        var sel = S.store.get().selection;
        var record = sel && S.store.doc(sel.doc);

        if (!root) return;
        // A site layer node has no block behind it; mounted once, so a docs change never drops typed text.
        if (sel && S.layerCode.panels[sel.doc]) {
            if (!shown || shown.doc !== sel.doc) { drop(); ask++; quiet(); cleanup = S.layerCode.panels[sel.doc](parts.body, parts); }
            return void (shown = { doc: sel.doc, id: '', revision: 0, tab: '', values: {} });
        }
        // The selected block may be gone (undo of an add/duplicate): asking the server would only toast an error.
        if (!sel || !record || !S.store.block(sel.doc, sel.id)) {
            drop();
            shown = null;
            if (sel && !record && S.store.get().unread[sel.doc]) parts.body.replaceChildren.apply(parts.body, S.ops.unread(sel.doc, 'studio-inspector__empty'));

            return;
        }
        var same = !!shown && shown.doc === sel.doc && shown.id === sel.id && shown.tab === tabNow();

        if (same && !force && shown && shown.revision === record.revision) return;
        if (same && focused() && !now) {
            stale = true;

            return;
        }
        stale = false;
        var mine = ++ask;

        S.ops.inspect(sel.doc, sel.id).then(function (block) {
            var now = S.store.get().selection;
            var fresh = S.store.doc(sel.doc);

            if (mine !== ask || !now || now.doc !== sel.doc || now.id !== sel.id) return;
            if (!block && fresh && !S.store.block(sel.doc, sel.id)) {
                S.app.select(null);

                return;
            }
            if (!block) {
                // A block in the outline always has a payload: nothing came back, so the read failed.
                quiet();
                if (global.navigator.onLine === false) {
                    parts.body.replaceChildren(node('p', 'studio-inspector__empty', S.t('inspector.load_offline')));
                    if (!waiting) global.addEventListener('online', function () { waiting = false; refresh(true); }, { once: true });
                    waiting = true;

                    return;
                }
                var again = /** @type {HTMLButtonElement} */ (node('button', 'button button--secondary button--sm', S.t('status.retry')));

                again.type = 'button';
                again.addEventListener('click', function () { refresh(true); });
                parts.body.replaceChildren(node('p', 'studio-inspector__empty', S.t('inspector.load_failed')), again);

                return;
            }
            render(sel.doc, block, fresh ? fresh.revision : 0);
        });
    }

    function build() {
        var head = node('header', 'studio-inspector__head');
        var back = S.controls.iconButton({ icon: 'back', tip: S.t('inspector.back'), onClick: function () { S.app.select(null); } });
        var names = node('div', 'studio-inspector__names');
        var tabsRoot = node('div', 'tabs studio-inspector__tabs');
        var container = node('div', 'tabs__list-container');

        back.setAttribute('data-studio-inspector-back', '');
        parts.glyph = node('span', 'studio-inspector__glyph');
        parts.glyph.setAttribute('aria-hidden', 'true');
        parts.heading = node('h2', 'studio-inspector__title');
        parts.type = node('p', 'studio-inspector__type');
        names.append(parts.heading, parts.type);
        parts.more = S.controls.iconButton({ icon: 'more', tip: S.t('tip.more'), onClick: function () {} });
        S.inspectorMenu.attach(parts.more);
        head.append(back, parts.glyph, names, parts.more);
        parts.indicator = node('span', 'tabs__indicator');
        parts.indicator.setAttribute('data-tabs-indicator', '');
        parts.indicator.setAttribute('aria-hidden', 'true');
        parts.indicator.hidden = true;
        parts.list = node('div', 'tabs__list');
        parts.list.setAttribute('role', 'tablist');
        container.appendChild(parts.list);
        tabsRoot.appendChild(container);
        tabsRoot.hidden = true;
        parts.strip = tabsRoot;
        parts.notice = node('div', 'studio-inspector__notice');
        parts.notice.setAttribute('role', 'status');
        parts.notice.hidden = true;
        parts.body = node('div', 'studio-inspector__body');
        parts.body.setAttribute('role', 'tabpanel');
        parts.body.id = 'studio-inspector-body';
        parts.list.addEventListener('keydown', keyTabs);

        return [head, tabsRoot, parts.notice, parts.body];
    }

    /** @param {HTMLElement} host */
    function mount(host) {
        if (root) return;
        root = host;
        host.classList.add('studio-inspector');
        host.replaceChildren.apply(host, build());
        S.store.on('selection', function () {
            S.inspectorMenu.close();
            refresh();
        });
        ['docs', 'unread'].forEach(function (name) { S.store.on(name, function () { refresh(); }); });
        S.store.on('tab', function () { refresh(true); });
        host.addEventListener('focusout', function () {
            setTimeout(function () {
                if (stale && !focused()) refresh(true);
            });
        });
        refresh();
    }

    /** @param {'look' | 'code'} tab @param {(host: HTMLElement, doc: StudioDocKey, block: any) => void | (() => void)} fn */
    function register(tab, fn) {
        tabs[tab] = fn;
        if (root && shown) {
            strip();
            if (tab === tabNow()) refresh(true);
        }
    }

    /** @param {string} [tab] */
    function open(tab) {
        if (tab === 'code') {
            codeOpened = true;
            try { global.localStorage.setItem(CODE_SHOWN, '1'); } catch (e) { /* storage off: shown until the editor reloads */ }
        }
        var next = tab && TABS.indexOf(tab) !== -1 ? tab : 'settings';

        // The store may already hold a tab the strip did not offer: setting it again changes nothing.
        if (S.store.get().tab === next) refresh(true);
        else S.store.set({ tab: next });
    }

    S.inspector = {
        mount: mount,
        register: register,
        open: open,
        // For Вид / Код after their own ops: read the block again and re-render the open tab, focus or not.
        refresh: function () { refresh(true, true); },
    };
})(window);
