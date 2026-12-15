// @ts-check
/**
 * Rich-text AI shared helpers: action catalogue, SSE transport, text utilities.
 */
(/** @param {Window} global */ function (global) {
    'use strict';

    var RT = /** @type {FluteRtNs} */ (global.FluteRichText = global.FluteRichText || {});
    var AI = (RT.ai = RT.ai || /** @type {FluteRtAi} */ ({}));

    /** @param {string} key @param {string} fallback */
    AI.t = function (key, fallback) {
        var i18n = RT.i18n;
        return (i18n && i18n[key]) || fallback;
    };

    /** @param {string} name */
    AI.icon = function (name) {
        return (RT.icon && RT.icon(name)) || '';
    };

    /**
     * The language of a field's text: its locale tab, else the admin's own.
     * @param {Element} el @return {{code: string, name: string}}
     */
    AI.localeOf = function (el) {
        var pane = el.closest('[data-i18n-pane]');
        var code = (pane && pane.getAttribute('data-i18n-pane')) || global.document.documentElement.lang || '';
        var known = (RT.locales || []).filter(function (l) { return l.code === code; })[0];
        return { code: code, name: known ? known.name : code };
    };

    /** @param {{code: string, name: string}} l */
    AI.langLabel = function (l) {
        return l.code === '' ? '' : l.name + ' (' + l.code + ')';
    };

    /**
     * Languages a field can be translated into in place. None for one tab of a translatable field:
     * a translation belongs in the other tab, not over this one.
     * @param {Element} el
     */
    AI.translateTargets = function (el) {
        var field = el.closest('[data-i18n-field]');
        if (field && field.querySelectorAll('[data-i18n-pane]').length > 1) return [];
        var own = AI.localeOf(el).code;
        return (RT.locales || []).filter(function (l) { return l.code !== own; });
    };

    /**
     * Every runnable choice; seg rows render as one segmented control, sub rows sit under a folded parent.
     * @param {boolean} hasText @param {{code: string, name: string}[]} targets
     */
    AI.actions = function (hasText, targets) {
        var t = AI.t;
        if (!hasText) return [];
        /** @type {any[]} */
        var list = [
            { id: 'improve', group: 'edit', icon: 'ai-improve', label: t('ai_improve', 'Improve') },
            { id: 'fix', group: 'edit', icon: 'ai-fix', label: t('ai_fix', 'Fix grammar') },
            { id: 'shorten', group: 'edit', icon: 'ai-shorten', label: t('ai_shorten', 'Shorten') },
            { id: 'expand', group: 'edit', icon: 'ai-expand', label: t('ai_expand', 'Expand') },
            { id: 'formal', group: 'tone', seg: true, label: t('ai_formal', 'Formal') },
            { id: 'friendly', group: 'tone', seg: true, label: t('ai_friendly', 'Friendly') },
            { id: 'casual', group: 'tone', seg: true, label: t('ai_casual', 'Gaming') },
            { id: 'bold', group: 'tone', seg: true, label: t('ai_bold', 'Bold') },
        ];
        targets.forEach(function (l) {
            list.push({
                id: 'translate', group: 'translate', sub: true, lang: AI.langLabel(l),
                label: l.name, flat: t('ai_translate_to', 'Translate: :lang').replace(':lang', l.name),
            });
        });
        list.push({ id: 'continue', group: 'write', icon: 'ai-continue', label: t('ai_continue', 'Continue writing') });
        return list;
    };

    /** @param {any} a @param {string} q */
    AI.matches = function (a, q) {
        var hay = ((a.flat || a.label) + ' ' + (a.group === 'tone' ? AI.t('ai_tone', 'Tone') : '')).toLowerCase();
        return hay.indexOf(q) !== -1;
    };

    var PREF = 'flute.richtext.ai.humanize';
    AI.humanize = function () {
        try { return global.localStorage.getItem(PREF) === '1'; } catch (e) { return false; }
    };
    /** @param {boolean} on */
    AI.setHumanize = function (on) {
        try { global.localStorage.setItem(PREF, on ? '1' : '0'); } catch (e) { /* per-viewer convenience only */ }
    };

    /**
     * Paint a range with a CSS highlight (no DOM change, so ProseMirror never notices); from null = whole field.
     * @param {string} name @param {any} view @param {number|null} from @param {number} [to]
     */
    AI.mark = function (name, view, from, to) {
        var C = /** @type {any} */ (global).CSS, H = /** @type {any} */ (global).Highlight;
        if (!C || !C.highlights || !H) return;
        try {
            var r = document.createRange();
            if (from === null) {
                r.selectNodeContents(view.dom);
            } else {
                var a = view.domAtPos(from), b = view.domAtPos(to);
                r.setStart(a.node, a.offset);
                r.setEnd(b.node, b.offset);
            }
            C.highlights.set(name, new H(r));
        } catch (e) { /* a hint only */ }
    };
    /** @param {string} name */
    AI.unmark = function (name) {
        var C = /** @type {any} */ (global).CSS;
        if (C && C.highlights) C.highlights.delete(name);
    };

    /**
     * In-flow widget decoration (takes space, never saved); the bundle does not export Decoration,
     * so the classes are borrowed from the Placeholder plugin; null when it is missing.
     * @param {any} editor
     * @return {{show: (pos: number, dom: HTMLElement) => void, hide: () => void}|null}
     */
    AI.widget = function (editor) {
        if (editor.__rtAiWidget) return editor.__rtAiWidget;
        try {
            var st = editor.state, Deco = /** @type {unknown} */ (null), DSet = /** @type {unknown} */ (null);
            var tr = st.tr.replaceWith(0, st.doc.content.size, st.schema.nodes.paragraph.create());
            tr.setSelection(st.selection.constructor.near(tr.doc.resolve(1)));
            var probe = st.apply(tr);
            st.plugins.some(function (/** @type {any} */ pl) {
                var f = pl.props && pl.props.decorations;
                var set = f ? f.call(pl, probe) : null;
                var found = set && set.find ? set.find() : [];
                if (found.length) { Deco = found[0].constructor; DSet = set.constructor; }
                return !!Deco;
            });
            if (!Deco || !DSet) return null;
            var D = /** @type {any} */ (Deco), S = /** @type {any} */ (DSet);
            var at = -1, dom = /** @type {HTMLElement|null} */ (null);
            var Plugin = st.plugins[0].constructor;
            editor.registerPlugin(new Plugin({ props: { decorations: function (/** @type {any} */ s) {
                if (at < 0 || !dom || at > s.doc.content.size) return null;
                var stop = function () { return true; };
                return S.create(s.doc, [D.widget(at, dom, { side: 1, key: 'rt-ai', ignoreSelection: true, stopEvent: stop })]);
            } } }));
            var redraw = function () { editor.view.dispatch(editor.state.tr.setMeta('rtAiWidget', true)); };
            editor.__rtAiWidget = {
                show: function (/** @type {number} */ pos, /** @type {HTMLElement} */ el) { at = pos; dom = el; redraw(); },
                hide: function () { at = -1; dom = null; redraw(); },
            };
            return editor.__rtAiWidget;
        } catch (e) {
            return null;
        }
    };

    /** @param {string} s */
    AI.esc = function (s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    };

    /**
     * Plain text → editor HTML: one line stays inline, several become paragraphs.
     * @param {string} text @param {boolean} [block]
     */
    AI.textToHtml = function (text, block) {
        var parts = String(text).replace(/\r/g, '').split(/\n+/).filter(function (p) { return p.trim() !== ''; });
        if (parts.length <= 1 && !block) return AI.esc(parts[0] || '');
        return parts.map(function (p) { return '<p>' + AI.esc(p) + '</p>'; }).join('');
    };

    /** Model HTML (possibly still open) → safe HTML for the preview. @param {string} html */
    AI.safeHtml = function (html) {
        var P = global.DOMPurify;
        if (P && P.sanitize) return P.sanitize(html, { USE_PROFILES: { html: true } });
        return AI.textToHtml(new DOMParser().parseFromString(html, 'text/html').body.textContent || '', true);
    };

    /** @param {any} err @return {string} */
    AI.errorText = function (err) {
        var msg = String((err && err.message) || err || '');
        var t = AI.t;
        if (err && err.name === 'TypeError') return t('ai_err_network', 'No connection to the server');
        // The server already worded a classified failure in the admin's language.
        if (err && err.kind && msg) return msg;
        if (/empty result/i.test(msg)) return t('ai_err_empty', 'AI returned an empty answer');
        if (/disabled|HTTP 409/i.test(msg)) return t('ai_err_off', 'AI is turned off in settings');
        if (/quota|limit|429|rate|insufficient|balance/i.test(msg)) return t('ai_err_quota', 'The AI request limit is used up');
        return t('ai_error', 'Something went wrong. Try again.');
    };

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    /**
     * SSE over fetch: `delta {text}`, `done {text}`, `error {message}`.
     * @param {Record<string, any>} payload
     * @param {{delta: (s: string) => void, done: (s: string) => void, error: (e: any) => void}} on
     * @param {AbortSignal} signal
     */
    AI.stream = function (payload, on, signal) {
        var settled = false;
        var got = false;
        /** @param {() => void} fn */
        function once(fn) { if (!settled) { settled = true; fn(); } }
        return fetch(((global.FluteAIBackend || {}).base || '/admin/ai') + '/assist', {
            method: 'POST', credentials: 'same-origin', signal: signal,
            headers: {
                'Content-Type': 'application/json', 'X-CSRF-Token': csrf(),
                'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/event-stream',
            },
            body: JSON.stringify(payload),
        }).then(function (res) {
            if (!res.ok || !res.body) {
                return res.json().then(function (d) { throw new Error((d && d.error) || 'HTTP ' + res.status); },
                    function () { throw new Error('HTTP ' + res.status); });
            }
            var reader = res.body.getReader();
            var dec = new TextDecoder();
            var buf = '';
            /** @return {Promise<void>} */
            function pump() {
                return reader.read().then(function (r) {
                    if (r.done) { once(function () { if (got) on.done(''); else on.error(new Error('Empty result.')); }); return; }
                    buf += dec.decode(r.value, { stream: true });
                    var idx;
                    while ((idx = buf.indexOf('\n\n')) >= 0) {
                        var frame = buf.slice(0, idx); buf = buf.slice(idx + 2);
                        var ev = '', data = '';
                        frame.split('\n').forEach(function (line) {
                            if (line.indexOf('event:') === 0) ev = line.slice(6).trim();
                            else if (line.indexOf('data:') === 0) data += line.slice(5).trim();
                        });
                        var d = /** @type {{ text?: string, message?: string, kind?: string }} */ ({});
                        try { d = JSON.parse(data || '{}'); } catch (e) { continue; }
                        if (ev === 'delta' && !settled) { got = got || !!d.text; on.delta(d.text || ''); }
                        else if (ev === 'done') once(function () { on.done(d.text || ''); });
                        else if (ev === 'error') once(function () { on.error(Object.assign(new Error(d.message || ''), { kind: d.kind || '' })); });
                    }
                    return pump();
                });
            }
            return pump();
        }).catch(function (e) {
            if (e && e.name === 'AbortError') return;
            once(function () { on.error(e); });
        });
    };
})(window);
