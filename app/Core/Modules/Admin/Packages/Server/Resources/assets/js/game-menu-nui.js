// @ts-check
/**
 * FiveM and RedM (FluteFiveMConnect): the plugin's own NUI page. A glass panel on the right with rows that
 * carry a description, a price, a switch or a chevron; arrows and Enter drive it, the mouse works too.
 */
(function (global) {
    'use strict';

    var NS = (global.FluteGameMenu = global.FluteGameMenu || { skins: {} });
    var PAGE = 10;

    /** @param {FluteGameMenu.Menu} m */
    function pageOf(m) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var node = m.current();
        var list = u.items(node);
        var pages = Math.max(1, Math.ceil(list.length / PAGE));
        m.state.page = Math.max(0, Math.min(m.state.page, pages - 1));
        var shown = list.slice(m.state.page * PAGE, (m.state.page + 1) * PAGE);
        var stops = shown.map(function (n, i) { return n.type === 'info' ? -1 : i; }).filter(function (i) { return i >= 0; });
        if (stops.indexOf(m.state.cursor) === -1) {
            m.state.cursor = stops.length ? stops[0] : 0;
        }
        return { node: node, shown: shown, pages: pages, stops: stops };
    }

    /** @param {string} key @param {string} label */
    function hint(key, label) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var span = u.el('span', 'gm-nui__hint');
        span.append(u.el('kbd', '', key), label);
        return span;
    }

    /** @param {FluteGameMenu.Menu} m */
    function panel(m) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var L = m.labels;
        var p = pageOf(m);
        var box = u.el('section', 'gm-nui__panel');
        var header = u.el('header', 'gm-nui__head');
        if (m.state.path.length) {
            var up = u.el('button', 'gm-nui__icon', '‹');
            up.setAttribute('aria-label', L.nui_back);
            up.addEventListener('click', m.back);
            header.append(up);
        }
        var titles = u.el('div', 'gm-nui__titles');
        if (m.state.path.length) {
            var parent = m.renderer.tree;
            m.state.path.slice(0, -1).forEach(function (id) {
                parent = u.items(parent).filter(function (n) { return n.id === id; })[0] || parent;
            });
            titles.append(u.el('small', '', parent.label));
        }
        titles.append(u.el('h1', '', p.node.label || ''));
        var shut = u.el('button', 'gm-nui__icon', '✕');
        shut.setAttribute('aria-label', L.nui_close);
        shut.addEventListener('click', m.close);
        header.append(titles, shut);
        box.append(header);

        if (p.node.image && /^https:\/\/[^\s"'<>]+$/.test(p.node.image)) {
            var img = /** @type {HTMLImageElement} */ (u.el('img', 'gm-nui__image'));
            img.src = p.node.image;
            img.alt = '';
            box.append(img);
        }
        if (p.node.description) {
            var about = u.el('div', 'gm-nui__about');
            about.append(u.sanitize(p.node.description));
            box.append(about);
        }

        var list = u.el('ul', 'gm-nui__list');
        p.shown.forEach(function (item, i) {
            var on = m.isOn(item);
            var row = u.el('li', 'gm-nui__row is-' + item.type + (item.disabled ? ' is-off' : '') + (i === m.state.cursor ? ' is-focus' : ''));
            var text = u.el('span', 'gm-nui__text');
            text.append(u.el('b', '', item.label || item.label_short || item.id));
            if (item.description && item.type !== 'info') {
                text.append(u.el('small', '', item.description));
            }
            if (item.disabled && item.reason) {
                text.append(u.el('small', 'gm-nui__reason', item.reason));
            }
            row.append(text);
            if (item.type === 'page') {
                row.append(u.el('span', 'gm-nui__chev', '›'));
            } else if (item.type === 'toggle') {
                row.append(u.el('span', 'gm-nui__switch' + (on ? ' is-on' : '')));
            } else if (item.price_label) {
                row.append(u.el('span', 'gm-nui__price', item.price_label));
            }
            if (item.type !== 'info') {
                // Moving the ring by hand keeps the list's scroll position; a re-render would reset it.
                row.addEventListener('mouseenter', function () {
                    m.state.cursor = i;
                    Array.prototype.forEach.call(list.children, function (/** @type {Element} */ other) {
                        other.classList.toggle('is-focus', other === row);
                    });
                });
                row.addEventListener('click', function () { m.select(item); });
            }
            list.append(row);
        });
        if (p.shown.length === 0) {
            list.append(u.el('li', 'gm-nui__row is-info', L.nui_empty));
        }
        global.requestAnimationFrame(function () {
            var focus = /** @type {HTMLElement|null} */ (list.querySelector('.is-focus'));
            if (focus && focus.offsetTop + focus.offsetHeight > list.clientHeight) {
                list.scrollTop = focus.offsetTop + focus.offsetHeight - list.clientHeight;
            }
        });
        box.append(list);

        var foot = u.el('footer', 'gm-nui__foot');
        foot.append(hint('↑↓', L.nui_move), hint('Enter', L.nui_pick), hint('Esc', L.nui_close));
        if (p.pages > 1) {
            var pager = u.el('span', 'gm-nui__pager');
            var prev = /** @type {HTMLButtonElement} */ (u.el('button', 'gm-nui__icon', '‹'));
            prev.disabled = m.state.page === 0;
            prev.addEventListener('click', function () { m.state.page--; m.render(); });
            var next = /** @type {HTMLButtonElement} */ (u.el('button', 'gm-nui__icon', '›'));
            next.disabled = m.state.page >= p.pages - 1;
            next.addEventListener('click', function () { m.state.page++; m.render(); });
            pager.append(prev, u.el('span', '', m.state.page + 1 + ' / ' + p.pages), next);
            foot.append(pager);
        }
        box.append(foot);
        return box;
    }

    /** @param {FluteGameMenu.Menu} m @param {FluteGameMenu.Node} item */
    function dialog(m, item) {
        var u = /** @type {FluteGameMenu.Util} */ (NS.util);
        var L = m.labels;
        var shade = u.el('div', 'gm-nui__shade');
        var box = u.el('section', 'gm-nui__dialog');
        box.append(u.el('h2', '', item.label), u.el('p', '', (item.action && item.action.text) || ''));
        if (item.price_label) {
            box.append(u.el('span', 'gm-nui__price', item.price_label));
        }
        var actions = u.el('div', 'gm-nui__actions');
        var no = u.el('button', 'gm-nui__btn', L.nui_no);
        no.addEventListener('click', m.back);
        var yes = u.el('button', 'gm-nui__btn is-primary', L.nui_yes);
        yes.addEventListener('click', function () { m.select(item); });
        actions.append(no, yes);
        box.append(actions);
        shade.append(box);
        return shade;
    }

    NS.skins.nui = {
        draw: function (m) {
            var u = /** @type {FluteGameMenu.Util} */ (NS.util);
            var layer = u.el('div', 'gm-nui');
            if (!m.state.closed) {
                layer.append(panel(m));
                if (m.state.confirm) {
                    layer.append(dialog(m, m.state.confirm));
                }
            }
            var toasts = u.el('div', 'gm-nui__toasts');
            m.state.toasts.slice(-3).forEach(function (text) {
                toasts.append(u.el('div', 'gm-nui__toast', text));
            });
            layer.append(toasts);
            return layer;
        },
        sent: function (m, text) {
            m.state.toasts.push(text);
            // The plugin drops a toast after six seconds.
            var timer = global.setTimeout(function () {
                m.state.toasts.splice(m.state.toasts.indexOf(text), 1);
                m.render();
            }, 6000);
            if (global.Flute) {
                global.Flute.lifetime(m.screen).addEventListener('abort', function () { global.clearTimeout(timer); });
            }
        },
        key: function (m, e) {
            if (m.state.closed) {
                return false;
            }
            var code = e.code;
            if (code === 'Escape' || code === 'Backspace') {
                if (m.state.confirm || (code === 'Backspace' && m.state.path.length)) {
                    m.back();
                } else if (code === 'Escape') {
                    m.close();
                }
                return true;
            }
            if (m.state.confirm) {
                if (code === 'Enter') {
                    m.select(m.state.confirm);
                    return true;
                }
                return false;
            }
            var p = pageOf(m);
            if (code === 'ArrowUp' || code === 'ArrowDown') {
                var n = p.stops.length;
                if (n) {
                    var at = p.stops.indexOf(m.state.cursor);
                    m.state.cursor = p.stops[(at + (code === 'ArrowUp' ? n - 1 : 1)) % n];
                    m.render();
                }
                return true;
            }
            if ((code === 'ArrowLeft' || code === 'ArrowRight') && p.pages > 1) {
                m.state.page = Math.max(0, Math.min(p.pages - 1, m.state.page + (code === 'ArrowLeft' ? -1 : 1)));
                m.state.cursor = 0;
                m.render();
                return true;
            }
            if (code === 'Enter' && p.shown[m.state.cursor]) {
                m.select(p.shown[m.state.cursor]);
                return true;
            }
            return false;
        },
    };
})(window);
