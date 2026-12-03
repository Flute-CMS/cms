// @ts-check
/**
 * Game menu preview: draws the site's menu tree the way a plugin renderer draws it and lets the admin click
 * or key through it. Nothing is posted to the site: a button only shows the line the player would see while
 * the site works, so no balance moves and no command is queued. Each renderer is a skin in its own file.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var NS = (global.FluteGameMenu = global.FluteGameMenu || { skins: {} });
    var CHAT_KEEP = 12;

    /** @param {string} tag @param {string} [cls] @param {string} [text] @returns {HTMLElement} */
    function el(tag, cls, text) {
        var node = doc.createElement(tag);
        if (cls) {
            node.className = cls;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    /** @param {FluteGameMenu.Segment[]} segments @param {string} [cls] */
    function line(segments, cls) {
        var row = el('div', 'gm-line' + (cls ? ' ' + cls : ''));
        segments.forEach(function (s) {
            var span = el('span', s.cls || '', s.text);
            if (s.color) {
                span.style.color = s.color;
            }
            row.append(span);
        });
        return row;
    }

    /** @param {string} text @param {number} width @returns {string[]} */
    function wrap(text, width) {
        var out = /** @type {string[]} */ ([]);
        String(text).split(/\r?\n/).forEach(function (para) {
            var current = '';
            para.trim().split(/\s+/).forEach(function (word) {
                if (!word) {
                    return;
                }
                if (current && current.length + 1 + word.length > width) {
                    out.push(current);
                    current = '';
                }
                current = current ? current + ' ' + word : word;
            });
            if (current) {
                out.push(current);
            }
        });
        return out;
    }

    /** @param {string} s @param {number} max */
    function cut(s, max) {
        return s.length <= max ? s : s.slice(0, max - 1) + '…';
    }

    /** @param {FluteGameMenu.Node} page @returns {FluteGameMenu.Node[]} */
    function items(page) {
        return Array.isArray(page.items) ? page.items : [];
    }

    /** Same whitelist as the FiveM NUI: a few text tags, no attributes. @param {string} html */
    function sanitize(html) {
        var allowed = ['B', 'STRONG', 'I', 'EM', 'U', 'BR', 'P', 'UL', 'OL', 'LI', 'SPAN', 'SMALL', 'H3', 'H4'];
        var parsed = new DOMParser().parseFromString('<div>' + html + '</div>', 'text/html');
        /** @param {Node} node @returns {DocumentFragment} */
        function clean(node) {
            var out = doc.createDocumentFragment();
            node.childNodes.forEach(function (child) {
                if (child.nodeType === Node.TEXT_NODE) {
                    out.append(child.textContent || '');
                } else if (child instanceof Element) {
                    if (allowed.indexOf(child.tagName) !== -1) {
                        var copy = doc.createElement(child.tagName);
                        copy.append(clean(child));
                        out.append(copy);
                    } else if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT'].indexOf(child.tagName) === -1) {
                        out.append(clean(child));
                    }
                }
            });
            return out;
        }
        return parsed.body.firstChild ? clean(parsed.body.firstChild) : doc.createDocumentFragment();
    }

    /** @param {FluteGameMenu.Menu} m @param {string} cls */
    function chat(m, cls) {
        var box = el('div', cls);
        m.state.chat.forEach(function (segments) {
            box.append(line(segments));
        });
        return box;
    }

    /**
     * The current page as text menus list it: info lines, then options with what they show on the right.
     * A confirm gets a page of its own with yes and no.
     * @param {FluteGameMenu.Menu} m
     * @returns {FluteGameMenu.Entries}
     */
    function entries(m) {
        var L = m.labels;
        var c = m.state.confirm;
        if (c) {
            return {
                title: (c.action && c.action.text) || c.label,
                info: [],
                options: [
                    { node: c, label: L.cs_yes, side: null, disabled: false },
                    { node: null, label: L.cs_no, side: null, disabled: false },
                ],
            };
        }
        var page = m.current();
        var list = items(page);
        return {
            title: page.label_short || page.label,
            info: list.filter(function (n) { return n.type === 'info'; }).map(function (n) { return n.label; }),
            options: list.filter(function (n) { return n.type !== 'info'; }).map(function (n) {
                /** @type {?FluteGameMenu.Side} */
                var side = n.type === 'page' ? { text: '›', tone: 'page' }
                    : n.type === 'toggle' ? (m.isOn(n) ? { text: L.on, tone: 'on' } : { text: L.off, tone: 'off' })
                    : n.price_label ? { text: n.price_label, tone: 'price' } : null;
                if (n.disabled && n.reason) {
                    side = { text: n.reason, tone: 'reason' };
                }
                // The site ends label_short with " [price]"; plugins cut it off and show the price on the right.
                var label = n.label_short || n.label;
                var suffix = n.price_label ? ' [' + n.price_label + ']' : '';
                if (suffix && label.slice(-suffix.length) === suffix) {
                    label = label.slice(0, -suffix.length);
                }
                return { node: n, label: label, side: side, disabled: !!n.disabled };
            }),
        };
    }

    /** Runs an option from entries(): no node means "no" on a confirm. @param {FluteGameMenu.Menu} m @param {FluteGameMenu.Option} o */
    function run(m, o) {
        if (o.node) {
            m.select(o.node);
        } else {
            m.back();
        }
    }

    NS.util = { el: el, line: line, wrap: wrap, cut: cut, items: items, sanitize: sanitize, chat: chat, entries: entries, run: run };

    /** @param {HTMLElement} root */
    function mount(root) {
        var source = root.querySelector('[data-gm-data]');
        var screen = /** @type {HTMLElement|null} */ (root.querySelector('[data-gm-screen]'));
        if (root.hasAttribute('data-gm-mounted') || !source || !screen) {
            return;
        }
        root.setAttribute('data-gm-mounted', '');
        var screenEl = screen;
        /** @type {{renderer: FluteGameMenu.Renderer, labels: Record<string, string>}} */
        var data = JSON.parse(source.textContent || '{}');
        var skin = NS.skins[data.renderer.key];
        if (!skin) {
            return;
        }
        var face = skin;

        /** @type {FluteGameMenu.Menu} */
        var m = {
            renderer: data.renderer,
            labels: data.labels,
            state: { path: [], page: 0, cursor: 0, offsets: [], confirm: null, closed: false, toggles: {}, chat: [], toasts: [] },
            screen: screenEl,
            icons: /** @type {HTMLTemplateElement|null} */ (root.querySelector('[data-gm-icons]')),
            current: function () {
                var page = m.renderer.tree;
                var kept = /** @type {string[]} */ ([]);
                for (var i = 0; i < m.state.path.length; i++) {
                    var id = m.state.path[i];
                    var next = items(page).filter(function (n) { return n.id === id && n.type === 'page'; })[0];
                    if (!next) {
                        break;
                    }
                    kept.push(id);
                    page = next;
                }
                m.state.path = kept;
                return page;
            },
            isOn: function (item) {
                return item.id in m.state.toggles ? m.state.toggles[item.id] : !!item.value;
            },
            open: function (item) {
                m.state.path.push(item.id);
                turn();
                m.render();
            },
            back: function () {
                if (m.state.confirm) {
                    m.state.confirm = null;
                } else {
                    m.state.path.pop();
                    turn();
                }
                m.render();
            },
            close: function () {
                m.state.closed = true;
                m.state.confirm = null;
                m.render();
            },
            select: function (item) {
                if (item.type === 'page') {
                    m.open(item);
                    return;
                }
                if (item.type === 'info') {
                    return;
                }
                if (item.disabled) {
                    if (face.denied) {
                        face.denied(m, item);
                        m.render();
                    }
                    return;
                }
                if (item.type === 'toggle') {
                    m.state.toggles[item.id] = !m.isOn(item);
                } else if (item.action && item.action.type === 'confirm' && m.state.confirm !== item) {
                    m.state.confirm = item;
                    m.state.cursor = 0;
                } else {
                    m.state.confirm = null;
                    m.sent(item);
                    m.state.closed = !!face.closes;
                }
                m.render();
            },
            sent: function (item) {
                var text = m.labels.sim.replace('%label%', item.label);
                if (face.sent) {
                    face.sent(m, text);
                } else {
                    m.say([{ text: '[Flute] ', color: '#40ff40' }, { text: text }]);
                }
            },
            say: function (segments) {
                m.state.chat = m.state.chat.concat([segments]).slice(-CHAT_KEEP);
            },
            render: function () {
                if (face.print && !m.state.closed) {
                    face.print(m);
                }
                screenEl.dataset.renderer = m.renderer.key;
                screenEl.style.setProperty('--gm-art', m.renderer.art ? 'url("' + m.renderer.art + '")' : 'none');
                screenEl.replaceChildren(face.draw(m));
                if (m.state.closed) {
                    screenEl.append(el('div', 'gm-closed', m.labels.closed));
                }
            },
        };

        function turn() {
            m.state.page = 0;
            m.state.cursor = 0;
            m.state.offsets = [];
            m.state.confirm = null;
        }

        screenEl.addEventListener('keydown', function (e) {
            if (!e.metaKey && !e.ctrlKey && !e.altKey && face.key && face.key(m, e)) {
                e.preventDefault();
            }
        });

        root.addEventListener('click', function (e) {
            var target = /** @type {HTMLElement} */ (e.target);
            if (target.closest && target.closest('[data-gm-reopen]')) {
                m.state.path = [];
                turn();
                m.state.closed = false;
                m.render();
                screenEl.focus({ preventScroll: true });
            }
        });

        m.render();
    }

    function mountAll() {
        doc.querySelectorAll('[data-game-menu]').forEach(function (node) {
            mount(/** @type {HTMLElement} */ (node));
        });
    }

    mountAll();
    // A reloaded preview card arrives without running its scripts.
    if (!doc.documentElement.hasAttribute('data-game-menu-js')) {
        doc.documentElement.setAttribute('data-game-menu-js', '');
        doc.body.addEventListener('flute:admin.component.reloaded', mountAll);
    }
})(window);
