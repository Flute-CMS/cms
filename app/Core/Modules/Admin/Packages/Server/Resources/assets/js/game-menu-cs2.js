// @ts-check
/**
 * CS2 (CounterStrikeSharp, SwiftlyS2): the centre-screen menu. Only coloured text fits there, so the menu is
 * a short list with a cursor: W/S move it, E picks, A goes back, R closes; the window scrolls past five rows.
 */
(function (global) {
    'use strict';

    var NS = (global.FluteGameMenu = global.FluteGameMenu || { skins: {} });
    var C = { accent: '#fb691e', title: '#ffffff', text: '#c9ced3', dim: '#6f757b', hint: '#8c9298', price: '#f2c14e', on: '#5bd27a', off: '#ff6464' };
    var WINDOW = 5;
    var TONE = { page: C.hint, on: C.on, off: C.off, price: C.price, reason: C.dim };

    /** @param {FluteGameMenu.Option[]} options @param {number} from @param {number} step */
    function nextEnabled(options, from, step) {
        for (var i = 1; i <= options.length; i++) {
            var at = (from + step * i + options.length * i) % options.length;
            if (!options[at].disabled) {
                return at;
            }
        }
        return from;
    }

    /** @param {FluteGameMenu.Menu} m */
    function view(m) {
        var e = /** @type {FluteGameMenu.Util} */ (NS.util).entries(m);
        var n = e.options.length;
        if (n && (m.state.cursor >= n || e.options[m.state.cursor].disabled)) {
            m.state.cursor = nextEnabled(e.options, Math.min(m.state.cursor, n - 1), 1);
        }
        return e;
    }

    /** @type {FluteGameMenu.Skin} */
    var skin = {
        draw: function (m) {
            var u = /** @type {FluteGameMenu.Util} */ (NS.util);
            var layer = u.el('div', 'gm-cs');
            if (!m.state.closed) {
                var e = view(m);
                var box = u.el('div', 'gm-cs__center');
                var size = WINDOW;
                var start = Math.max(0, Math.min(m.state.cursor - Math.floor(size / 2), e.options.length - size));
                /** @type {FluteGameMenu.Segment[]} */
                var head = [{ text: e.title, color: C.accent, cls: 'gm-cs__title' }];
                if (e.options.length > size) {
                    head.push({ text: '  ' + (m.state.cursor + 1) + '/' + e.options.length, color: C.hint, cls: 'gm-cs__small' });
                }
                box.append(u.line(head));
                // The centre-screen menu is too narrow for a reason on every row: it shows once, under the title.
                var reasons = /** @type {string[]} */ ([]);
                e.options.forEach(function (o) {
                    if (o.side && o.side.tone === 'reason' && reasons.indexOf(o.side.text) < 0) {
                        reasons.push(o.side.text);
                    }
                });
                e.info.concat(reasons).forEach(function (text) {
                    box.append(u.line([{ text: text, color: C.hint, cls: 'gm-cs__small' }]));
                });
                e.options.slice(start, start + size).forEach(function (o, i) {
                    var at = start + i;
                    var on = at === m.state.cursor;
                    /** @type {FluteGameMenu.Segment[]} */
                    var segments = [
                        { text: on ? '➤ ' : '', color: C.accent, cls: 'gm-cs__mark' },
                        { text: o.label, color: o.disabled ? C.dim : on ? C.title : C.text, cls: on ? 'gm-cs__on' : '' },
                    ];
                    if (o.side && o.side.tone !== 'reason') {
                        segments.push({ text: '  ' + o.side.text, color: TONE[o.side.tone] });
                    }
                    var row = u.line(segments, 'gm-cs__row');
                    row.addEventListener('mouseenter', function () {
                        if (!o.disabled && m.state.cursor !== at) {
                            m.state.cursor = at;
                            m.render();
                        }
                    });
                    row.addEventListener('click', function () {
                        if (!o.disabled) {
                            u.run(m, o);
                        }
                    });
                    box.append(row);
                });
                box.append(u.line([
                    { text: 'W/S', color: C.title }, { text: ' ▲▼   ', color: C.hint },
                    { text: 'E', color: C.title }, { text: ' ✔   ', color: C.hint },
                    { text: 'A', color: C.title }, { text: ' ←   ', color: C.hint },
                    { text: 'R', color: C.title }, { text: ' ✖', color: C.hint },
                ], 'gm-cs__legend'));
                layer.append(box);
            }
            layer.append(u.chat(m, 'gm-cs__chat'));
            return layer;
        },
        key: function (m, e) {
            if (m.state.closed) {
                return false;
            }
            var u = /** @type {FluteGameMenu.Util} */ (NS.util);
            var v = view(m);
            var code = e.code;
            if ((code === 'KeyW' || code === 'ArrowUp' || code === 'KeyS' || code === 'ArrowDown') && v.options.length) {
                m.state.cursor = nextEnabled(v.options, m.state.cursor, code === 'KeyW' || code === 'ArrowUp' ? -1 : 1);
                m.render();
            } else if ((code === 'KeyE' || code === 'Enter' || code === 'Space') && v.options[m.state.cursor]) {
                u.run(m, v.options[m.state.cursor]);
            } else if (code === 'KeyA' || code === 'ArrowLeft' || code === 'Backspace') {
                if (m.state.confirm || m.state.path.length) {
                    m.back();
                }
            } else if (code === 'KeyR' || code === 'Escape') {
                m.close();
            } else {
                return false;
            }
            return true;
        },
    };

    NS.skins['css-centerhtml'] = skin;
})(window);
