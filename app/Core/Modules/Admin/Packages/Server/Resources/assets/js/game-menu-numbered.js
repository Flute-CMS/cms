// @ts-check
/**
 * Menus picked with number keys: CS 1.6 (AMX Mod X), Source games and CS:GO (SourceMod radio menus) and the
 * CS2 chat menu. Their engines draw plain text with fixed slots for back, next and exit, and close the menu
 * after a pick (the plugin opens the next page itself).
 */
(function (global) {
    'use strict';

    var NS = (global.FluteGameMenu = global.FluteGameMenu || { skins: {} });

    /**
     * @typedef {{key: number, label: string, side: ?FluteGameMenu.Side, off: boolean, nav: boolean, run: () => void}} Slot
     * @typedef {{per: number, back: number, next: number, exit: number}} Layout
     */

    /** @param {FluteGameMenu.Menu} m @param {Layout} layout */
    function slots(m, layout) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var e = u.entries(m);
        var pages = Math.max(1, Math.ceil(e.options.length / layout.per));
        m.state.page = Math.max(0, Math.min(m.state.page, pages - 1));
        var L = m.labels;
        var info = e.info.slice();
        /** @type {Slot[]} */
        var list = e.options.slice(m.state.page * layout.per, (m.state.page + 1) * layout.per).map(function (o, i) {
            // A text menu has no room for a reason on every row: an unavailable item stays grey, its reason shows once above.
            var reason = o.side && o.side.tone === 'reason' ? o.side.text : '';
            if (reason && info.indexOf(reason) < 0) {
                info.push(reason);
            }
            return { key: i + 1, label: o.label, side: reason ? null : o.side, off: o.disabled, nav: false, run: function () { u.run(m, o); } };
        });
        var canBack = m.state.page > 0 || m.state.path.length > 0 || !!m.state.confirm;
        var nav = /** @type {Slot[]} */ ([
            { key: layout.back, label: L.nav_back, side: null, off: !canBack, nav: true, run: function () {
                if (m.state.page > 0) {
                    m.state.page--;
                    m.render();
                } else {
                    m.back();
                }
            } },
            { key: layout.next, label: L.nav_next, side: null, off: m.state.page >= pages - 1, nav: true, run: function () {
                m.state.page++;
                m.render();
            } },
            { key: layout.exit, label: L.nav_exit, side: null, off: false, nav: true, run: m.close },
        ]);
        return { title: e.title, info: info, items: list, nav: nav, page: m.state.page, pages: pages };
    }

    /** @param {Layout} layout @returns {FluteGameMenu.Skin['key']} */
    function digits(layout) {
        return function (m, e) {
            var match = /^(?:Digit|Numpad)(\d)$/.exec(e.code);
            if (!match || m.state.closed) {
                return false;
            }
            var key = Number(match[1]);
            var s = slots(m, layout);
            var hit = s.items.concat(s.nav).filter(function (x) { return x.key === key && !x.off; })[0];
            if (hit) {
                hit.run();
            }
            return true;
        };
    }

    /**
     * @param {string} cls
     * @param {Layout} layout
     * @param {(m: FluteGameMenu.Menu, s: ReturnType<typeof slots>, box: HTMLElement, pick: (x: Slot) => HTMLElement) => void} paint
     * @returns {FluteGameMenu.Skin}
     */
    function textMenu(cls, layout, paint) {
        return {
            closes: true,
            key: digits(layout),
            draw: function (m) {
                var u = /** @type {FluteGameMenu.Util} */ (NS.util);
                var layer = u.el('div', 'gm-num ' + cls);
                if (!m.state.closed) {
                    var box = u.el('div', 'gm-num__menu');
                    paint(m, slots(m, layout), box, function (x) {
                        var row = u.el('div', 'gm-num__row' + (x.off ? ' is-off' : ''));
                        if (!x.off) {
                            row.addEventListener('click', x.run);
                        }
                        return row;
                    });
                    layer.append(box);
                }
                layer.append(u.chat(m, 'gm-num__chat'));
                return layer;
            },
        };
    }

    /** @param {HTMLElement} row @param {FluteGameMenu.Segment[]} segments */
    function fill(row, segments) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        segments.forEach(function (s) {
            var span = u.el('span', s.cls || '', s.text);
            if (s.color) {
                span.style.color = s.color;
            }
            row.append(span);
        });
        return row;
    }

    // AMX Mod X: \y title, \r numbers, \w text, \d unavailable, \R pushes the rest to the right edge.
    var HL = { y: '#ffd240', r: '#ff3c28', w: '#ffffff', d: '#7a7a7a' };
    var HL_TONE = { page: HL.d, on: HL.y, off: HL.d, price: HL.y, reason: HL.r };

    NS.skins.amxx = textMenu('gm-hl', { per: 7, back: 8, next: 9, exit: 0 }, function (m, s, box, pick) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var head = u.el('div', 'gm-num__row gm-num__title');
        fill(head, [{ text: s.title, color: HL.y }]);
        if (s.pages > 1) {
            fill(head, [{ text: s.page + 1 + '/' + s.pages, color: HL.d, cls: 'gm-num__right' }]);
        }
        box.append(head, u.el('div', 'gm-num__gap'));
        s.info.forEach(function (text) {
            box.append(fill(u.el('div', 'gm-num__row'), [{ text: text, color: HL.w }]));
        });
        if (s.info.length) {
            box.append(u.el('div', 'gm-num__gap'));
        }
        s.items.forEach(function (x) {
            /** @type {FluteGameMenu.Segment[]} */
            var segments = x.off
                ? [{ text: x.key + '. ' + x.label, color: HL.d }]
                : [{ text: x.key + '. ', color: HL.r }, { text: x.label, color: HL.w }];
            if (x.side) {
                segments.push({ text: x.side.tone === 'page' ? '»' : x.side.tone === 'reason' ? x.side.text : '[' + x.side.text + ']', color: HL_TONE[x.side.tone], cls: 'gm-num__right' });
            }
            box.append(fill(pick(x), segments));
        });
        box.append(u.el('div', 'gm-num__gap'));
        s.nav.forEach(function (x) {
            box.append(fill(pick(x), x.off ? [{ text: x.key + '. ' + x.label, color: HL.d }] : [{ text: x.key + '. ', color: HL.r }, { text: x.label, color: HL.w }]));
        });
    });

    /** SourceMod radio menus take no colour codes: the engine paints items in its item colour, the rest plain. */
    /** @param {string} cls @param {Layout} layout */
    function radio(cls, layout) {
        return textMenu(cls, layout, function (m, s, box, pick) {
            var u = /** @type {FluteGameMenu.Util} */ (NS.util);
            box.append(fill(u.el('div', 'gm-num__row gm-num__title'), [{ text: s.title }]));
            s.info.forEach(function (text) {
                box.append(fill(u.el('div', 'gm-num__row'), [{ text: text }]));
            });
            box.append(u.el('div', 'gm-num__gap'));
            s.items.forEach(function (x) {
                var side = !x.side ? '' : x.side.tone === 'page' ? ' »' : x.side.tone === 'reason' ? ' (' + x.side.text + ')' : ' [' + x.side.text + ']';
                box.append(fill(pick(x), [{ text: x.key + '. ' + x.label + side, cls: x.off ? '' : 'gm-num__item' }]));
            });
            box.append(u.el('div', 'gm-num__gap'));
            s.nav.forEach(function (x) {
                var row = x.off ? u.el('div', 'gm-num__row is-empty') : fill(pick(x), [{ text: x.key + '. ' + x.label, cls: x.key === layout.exit ? '' : 'gm-num__item' }]);
                box.append(row);
            });
        });
    }

    NS.skins.source = radio('gm-src', { per: 7, back: 8, next: 9, exit: 0 });
    NS.skins.csgo = radio('gm-go', { per: 6, back: 7, next: 8, exit: 9 });

    // CounterStrikeSharp's ChatMenu, printed into chat on every display: !N picks, English navigation.
    var CHAT = { white: '#ffffff', green: '#40ff40', yellow: '#ece37a', grey: '#c5cad0', red: '#ff4040' };

    /** @param {FluteGameMenu.Menu} m @returns {{title: string, options: Slot[]}} */
    function chatOptions(m) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var e = u.entries(m);
        /** @type {Slot[]} */
        var options = e.info.map(function (text) {
            return { key: 0, label: text, side: null, off: true, nav: false, run: function () {} };
        });
        e.options.forEach(function (o) {
            // A chat menu has no side column: the price stays in the label, as the site sends it.
            var price = !m.state.confirm && o.node && o.node.price_label ? ' [' + o.node.price_label + ']' : '';
            var label = o.label + price + (o.side && o.side.tone === 'reason' ? ' (' + o.side.text + ')' : '');
            if (o.node && o.node.type === 'toggle') {
                label = (m.isOn(o.node) ? '[✔]' : '[  ]') + ' ' + label;
            }
            options.push({ key: 0, label: label, side: null, off: o.disabled, nav: false, run: function () { m.state.offsets = []; u.run(m, o); } });
        });
        if (m.state.path.length > 0 && !m.state.confirm) {
            options.push({ key: 0, label: '«', side: null, off: false, nav: false, run: m.back });
        }
        return { title: e.title, options: options };
    }

    /** BaseMenuInstance paging with ExitButton on. @param {FluteGameMenu.Menu} m */
    function chatPage(m) {
        var v = chatOptions(m);
        var per = m.renderer.perPage;
        var offset = m.state.offsets.length ? m.state.offsets[m.state.offsets.length - 1] : 0;
        var hasPrev = m.state.offsets.length > 0;
        var hasNext = v.options.length > per && offset + per < v.options.length;
        var shown = v.options.slice(offset, offset + (hasPrev && hasNext ? per - 1 : per));
        shown.forEach(function (o, i) { o.key = i + 1; });
        var nav = /** @type {Slot[]} */ ([]);
        if (hasPrev) {
            nav.push({ key: 7, label: 'Prev', side: null, off: false, nav: true, run: function () { m.state.offsets.pop(); m.render(); } });
        }
        if (hasNext) {
            nav.push({ key: 8, label: 'Next', side: null, off: false, nav: true, run: function () { m.state.offsets.push(offset + shown.length); m.render(); } });
        }
        nav.push({ key: 9, label: 'Close', side: null, off: false, nav: true, run: m.close });
        return { title: v.title, rows: shown.concat(nav) };
    }

    NS.skins['css-chat'] = {
        closes: true,
        print: function (m) {
            var p = chatPage(m);
            m.say([{ text: ' ' + p.title, color: CHAT.yellow }]);
            m.say([{ text: '---' }]);
            p.rows.forEach(function (x) {
                var color = x.off ? CHAT.grey : x.key === 9 ? CHAT.red : x.nav ? CHAT.yellow : CHAT.green;
                m.say([{ text: ' !' + x.key, color: color }, { text: ' ' + (x.nav ? '-> ' : '') + x.label, color: CHAT.white }]);
            });
        },
        draw: function (m) {
            var u = /** @type {FluteGameMenu.Util} */ (NS.util);
            var layer = u.el('div', 'gm-num gm-cschat');
            layer.append(u.chat(m, 'gm-num__chat'));
            return layer;
        },
        key: function (m, e) {
            var match = /^(?:Digit|Numpad)([1-9])$/.exec(e.code);
            if (!match || m.state.closed) {
                return false;
            }
            var hit = chatPage(m).rows.filter(function (x) { return x.key === Number(match && match[1]) && !x.off; })[0];
            if (hit) {
                hit.run();
            }
            return true;
        },
    };
})(window);
