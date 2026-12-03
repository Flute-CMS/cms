// @ts-check
/**
 * Minecraft (FluteMCLink): a six-row chest framed with glass panes. The page's own item sits in the top
 * middle, 28 entries fill the inside, and the bottom row holds back, pages and close. Item names and lore use
 * the legacy colour codes the plugin writes.
 */
(function (global) {
    'use strict';

    var NS = (global.FluteGameMenu = global.FluteGameMenu || { skins: {} });
    var MC = { e: '#ffff55', a: '#55ff55', f: '#ffffff', 8: '#555555', 7: '#aaaaaa', 6: '#ffaa00', c: '#ff5555', b: '#55ffff' };
    var ICONS = {
        user: 'PLAYER_HEAD', coins: 'GOLD_NUGGET', crown: 'GOLDEN_HELMET', star: 'NETHER_STAR', gift: 'CHEST',
        key: 'TRIPWIRE_HOOK', link: 'CHAIN', gear: 'COMPARATOR', shop: 'EMERALD', ban: 'BARRIER', clock: 'CLOCK',
        chart: 'MAP', info: 'BOOK', warning: 'REDSTONE_TORCH', shield: 'SHIELD',
    };
    /** Inside of the frame: rows 1-4, columns 1-7. */
    var INSIDE = [10, 11, 12, 13, 14, 15, 16, 19, 20, 21, 22, 23, 24, 25, 28, 29, 30, 31, 32, 33, 34, 37, 38, 39, 40, 41, 42, 43];
    var LORE = 40;

    /** @param {FluteGameMenu.Menu} m @param {FluteGameMenu.Node} item */
    function material(m, item) {
        if (item.type === 'toggle') {
            return m.isOn(item) ? 'LIME_DYE' : 'GRAY_DYE';
        }
        var game = String(item.icon_game || '').toUpperCase();
        if (/^[A-Z0-9_]{2,64}$/.test(game)) {
            return game;
        }
        var mapped = item.icon ? ICONS[/** @type {keyof typeof ICONS} */ (item.icon)] : undefined;
        return mapped || (item.type === 'page' ? 'BOOK' : item.type === 'info' ? 'OAK_SIGN' : 'PAPER');
    }

    /** @param {string} text @param {string} color @returns {FluteGameMenu.Segment[]} */
    function lore(text, color) {
        return /** @type {FluteGameMenu.Util} */ (NS.util).wrap(text, LORE).map(function (l) { return { text: l, color: color }; });
    }

    /** @param {FluteGameMenu.Menu} m @param {FluteGameMenu.Node} item @returns {{name: FluteGameMenu.Segment, lore: FluteGameMenu.Segment[]}} */
    function describe(m, item) {
        var L = m.labels;
        var out = /** @type {FluteGameMenu.Segment[]} */ ([]);
        var name = item.label;
        if (item.type === 'info') {
            var lines = /** @type {FluteGameMenu.Util} */ (NS.util).wrap(name, LORE);
            name = lines[0] || '';
            lines.slice(1).forEach(function (l) { out.push({ text: l, color: MC[7] }); });
            return { name: { text: name, color: MC.f }, lore: out };
        }
        if (item.description) {
            out = out.concat(lore(item.description, MC[7]));
        }
        if (item.type === 'toggle') {
            out.push({ text: '' }, { text: L.mc_status + ': ' + (m.isOn(item) ? L.on : L.off), color: m.isOn(item) ? MC.a : MC.c });
        }
        if (item.price_label) {
            out.push({ text: '' }, { text: L.mc_price + ': ' + item.price_label, color: MC[6] });
        }
        if (item.disabled) {
            out.push({ text: '' });
            out = out.concat(lore('✖ ' + (item.reason || L.mc_locked), MC.c));
        } else {
            out.push({ text: '' }, { text: '» ' + (item.type === 'page' ? L.mc_open : item.type === 'toggle' ? L.mc_toggle : L.mc_pick), color: MC[8] });
        }
        var color = item.disabled ? MC[8] : item.type === 'page' ? MC[6] : item.type === 'toggle' ? MC.b : MC.a;
        return { name: { text: name, color: color }, lore: out };
    }

    /** @param {FluteGameMenu.Menu} m @param {string} mat */
    function icon(m, mat) {
        var holder = /** @type {FluteGameMenu.Util} */ (NS.util).el('span', 'gm-mc__item');
        holder.dataset.material = mat;
        var tpl = m.icons;
        var src = tpl ? tpl.content.querySelector('[data-material="' + mat + '"]') || tpl.content.querySelector('[data-material="PAPER"]') : null;
        if (src) {
            holder.append(src.cloneNode(true));
        }
        return holder;
    }

    /** @param {FluteGameMenu.Menu} m @param {HTMLElement} cell @param {FluteGameMenu.Segment} name @param {FluteGameMenu.Segment[]} more */
    function tooltip(m, cell, name, more) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        hide(m);
        var tip = u.el('div', 'gm-mc__tip');
        tip.append(u.line([name]));
        more.forEach(function (s) { tip.append(u.line([s])); });
        m.screen.append(tip);
        var box = m.screen.getBoundingClientRect();
        var at = cell.getBoundingClientRect();
        var left = at.right - box.left + 6;
        if (left + tip.offsetWidth > box.width) {
            left = Math.max(0, at.left - box.left - tip.offsetWidth - 6);
        }
        tip.style.left = left + 'px';
        tip.style.top = Math.max(0, Math.min(at.top - box.top - 6, box.height - tip.offsetHeight)) + 'px';
    }

    /** @param {FluteGameMenu.Menu} m */
    function hide(m) {
        var old = m.screen.querySelector('.gm-mc__tip');
        if (old) {
            old.remove();
        }
    }

    /**
     * @param {FluteGameMenu.Menu} m
     * @param {string} mat
     * @param {FluteGameMenu.Segment} [name]
     * @param {FluteGameMenu.Segment[]} [more]
     * @param {() => void} [onClick]
     */
    function slot(m, mat, name, more, onClick) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var cell = u.el(name ? 'button' : 'span', 'gm-mc__slot');
        if (/_STAINED_GLASS_PANE$/.test(mat)) {
            cell.append(u.el('span', 'gm-mc__pane gm-mc__pane--' + mat.split('_')[0].toLowerCase()));
            return cell;
        }
        cell.append(icon(m, mat));
        if (cell instanceof HTMLButtonElement && name) {
            var label = name;
            cell.type = 'button';
            cell.addEventListener('mouseenter', function () { tooltip(m, cell, label, more || []); });
            cell.addEventListener('focus', function () { tooltip(m, cell, label, more || []); });
            cell.addEventListener('mouseleave', function () { hide(m); });
            cell.addEventListener('blur', function () { hide(m); });
            if (onClick) {
                cell.addEventListener('click', onClick);
            }
        }
        return cell;
    }

    /** @param {FluteGameMenu.Menu} m @param {number} rows @param {string} title @param {(HTMLElement|null)[]} cells */
    function chest(m, rows, title, cells) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var gui = u.el('div', 'gm-mc__gui');
        gui.append(u.el('div', 'gm-mc__label', title));
        var grid = u.el('div', 'gm-mc__grid');
        for (var i = 0; i < rows * 9; i++) {
            grid.append(cells[i] || u.el('span', 'gm-mc__slot'));
        }
        gui.append(grid, u.el('div', 'gm-mc__label', m.labels.mc_inventory));
        var inv = u.el('div', 'gm-mc__grid gm-mc__grid--inv');
        for (var j = 0; j < 36; j++) {
            inv.append(u.el('span', 'gm-mc__slot'));
        }
        gui.append(inv);
        return gui;
    }

    /** @param {FluteGameMenu.Menu} m */
    function page(m) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var L = m.labels;
        var node = m.current();
        var list = u.items(node);
        var pages = Math.max(1, Math.ceil(list.length / INSIDE.length));
        m.state.page = Math.max(0, Math.min(m.state.page, pages - 1));
        var cells = /** @type {(HTMLElement|null)[]} */ ([]);
        for (var i = 0; i < 54; i++) {
            var frame = i < 9 || i % 9 === 0 || i % 9 === 8;
            cells.push(i >= 45 ? slot(m, 'BLACK_STAINED_GLASS_PANE') : frame ? slot(m, 'GRAY_STAINED_GLASS_PANE') : null);
        }
        var about = node.description ? lore(node.description, MC[7]) : [];
        if (pages > 1) {
            about.push({ text: '' }, { text: L.mc_page.replace('%page%', String(m.state.page + 1)).replace('%pages%', String(pages)), color: MC[8] });
        }
        cells[4] = slot(m, m.state.path.length ? material(m, node) : 'NETHER_STAR', { text: node.label, color: MC[6] }, about);
        list.slice(m.state.page * INSIDE.length, (m.state.page + 1) * INSIDE.length).forEach(function (item, n) {
            var d = describe(m, item);
            cells[INSIDE[n]] = slot(m, material(m, item), d.name, d.lore, item.type === 'info' ? undefined : function () { m.select(item); });
        });
        if (m.state.path.length > 0) {
            cells[45] = slot(m, 'ARROW', { text: L.mc_back, color: MC.e }, [], m.back);
        }
        if (m.state.page > 0) {
            cells[48] = slot(m, 'SPECTRAL_ARROW', { text: L.mc_prev, color: MC.e }, [], function () { m.state.page--; m.render(); });
        }
        if (m.state.page + 1 < pages) {
            cells[50] = slot(m, 'SPECTRAL_ARROW', { text: L.mc_next, color: MC.e }, [], function () { m.state.page++; m.render(); });
        }
        cells[49] = slot(m, 'BARRIER', { text: L.mc_close, color: MC.c }, [], m.close);
        return chest(m, 6, u.cut(node.label_short || node.label, 32), cells);
    }

    /** @param {FluteGameMenu.Menu} m @param {FluteGameMenu.Node} item */
    function confirm(m, item) {
        var L = m.labels;
        var text = lore((item.action && item.action.text) || '', MC[7]);
        var cells = /** @type {(HTMLElement|null)[]} */ ([]);
        for (var i = 0; i < 27; i++) {
            cells.push(i < 9 || i > 17 ? slot(m, 'GRAY_STAINED_GLASS_PANE') : null);
        }
        [10, 11, 12].forEach(function (at) {
            cells[at] = slot(m, 'LIME_CONCRETE', { text: L.mc_confirm, color: MC.a }, text, function () { m.select(item); });
        });
        cells[13] = slot(m, material(m, item), { text: item.label, color: MC.f }, item.price_label ? text.concat([{ text: '' }, { text: L.mc_price + ': ' + item.price_label, color: MC[6] }]) : text);
        [14, 15, 16].forEach(function (at) {
            cells[at] = slot(m, 'RED_CONCRETE', { text: L.mc_cancel, color: MC.c }, [], m.back);
        });
        return chest(m, 3, L.mc_confirm_title, cells);
    }

    NS.skins.chest = {
        draw: function (m) {
            var u = /** @type {FluteGameMenu.Util} */ (NS.util);
            var layer = u.el('div', 'gm-mc');
            if (!m.state.closed) {
                layer.append(m.state.confirm ? confirm(m, m.state.confirm) : page(m));
            }
            layer.append(u.chat(m, 'gm-mc__chat'));
            return layer;
        },
        sent: function (m, text) {
            m.say([{ text: '[', color: MC[7] }, { text: 'Flute', color: MC.b }, { text: '] ', color: MC[7] }, { text: text, color: MC.e }]);
        },
        denied: function (m, item) {
            m.say([{ text: item.reason || m.labels.mc_locked, color: MC.c }]);
        },
        key: function (m, e) {
            if (e.code !== 'Escape' || m.state.closed) {
                return false;
            }
            m.close();
            return true;
        },
    };
})(window);
