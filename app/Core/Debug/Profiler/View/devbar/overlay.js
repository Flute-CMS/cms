// @ts-check
// Issue overlay: a card paging through the page's issues and its background requests.
(function () {
    /** @type {any} */
    var NS = window.__fluteDevbar;
    var el = NS.el;
    var state = { list: /** @type {any[]} */ ([]), at: 0, back: /** @type {HTMLElement|null} */ (null), card: /** @type {HTMLElement|null} */ (null), timer: 0 };

    NS.overlayOpen = function () { return !!NS.overlay && !NS.overlay.hidden; };

    /** @param {number} at @param {string} [token] whose issues; default the page and its requests */
    NS.openIssues = function (at, token) {
        if (!NS.overlay) {
            NS.overlay = el('div', 'overlay');
            NS.overlay.addEventListener('pointerdown', function (/** @type {PointerEvent} */ e) { if (e.target === NS.overlay) NS.closeIssues(); });
            NS.overlay.addEventListener('keydown', function (/** @type {KeyboardEvent} */ e) {
                if (e.key === 'ArrowRight') NS.pageIssues(1);
                else if (e.key === 'ArrowLeft') NS.pageIssues(-1);
            });
            NS.root.append(NS.overlay);
        }
        state.back = /** @type {HTMLElement} */ (NS.root.activeElement) || NS.pill;
        NS.closeMenu && NS.closeMenu(false);
        clearTimeout(state.timer);
        NS.overlay.classList.remove('leave');
        NS.overlay.hidden = false;
        mount(card([el('p', 'note', NS.t('loading'))]));
        NS.replay(NS.overlay, 'enter');
        var own = !token || token === NS.page.t;
        var sources = own ? [NS.page].concat(NS.subs.filter(function (/** @type {any} */ s) { return s.i > 0; })) : [NS.find(token) || { t: token }];
        Promise.all(sources.map(function (src) {
            return NS.summary(src.t).then(function (/** @type {any} */ s) {
                return s.issues.map(function (/** @type {any} */ i) { return Object.assign({ src: src === NS.page ? null : src }, i); });
            }, function (/** @type {Error} */ err) { return [{ level: 'warn', kind: 'status', title: NS.t(err.message), where: '', src: src }]; });
        })).then(function (groups) {
            state.list = [].concat.apply([], /** @type {any} */ (groups));
            state.at = Math.min(at, Math.max(0, state.list.length - 1));
            render();
        });
    };

    NS.closeIssues = function () {
        if (!NS.overlayOpen()) return;
        if (state.back && state.back.isConnected) state.back.focus();
        if (NS.reduced()) {
            NS.overlay.hidden = true;
            return;
        }
        NS.overlay.classList.remove('enter');
        NS.overlay.classList.add('leave');
        state.timer = setTimeout(function () {
            NS.overlay.hidden = true;
            NS.overlay.classList.remove('leave');
        }, 150);
    };

    // The overlay outlives a re-run of this script (body swaps): its listener must reach this run's state.
    NS.pageIssues = go;
    /** @param {number} d */
    function go(d) {
        if (!state.list.length) return;
        state.at = (state.at + d + state.list.length) % state.list.length;
        render(d > 0 ? 'next' : 'prev');
    }

    /** @param {Node[]} body */
    function card(body) {
        // One card per overlay: paging swaps its content, so only the open animates the card.
        var c = state.card || (state.card = el('div', 'card'));
        c.setAttribute('role', 'dialog');
        c.setAttribute('aria-modal', 'true');
        c.setAttribute('aria-label', NS.t('issues'));
        c.tabIndex = -1;
        c.replaceChildren.apply(c, body);
        return c;
    }

    /** @param {string} cls @param {string} text @param {string} label @param {() => void} fn */
    function button(cls, text, label, fn) {
        var b = el('button', cls, text);
        b.type = 'button';
        b.setAttribute('aria-label', label);
        b.title = label;
        b.addEventListener('click', fn);
        return b;
    }

    /** @param {any} i */
    function title(i) {
        return i.key ? NS.t(i.key, i.args || {}) : i.title;
    }

    /** @param {string} [dir] next | prev when paging */
    function render(dir) {
        var list = state.list;
        if (!list.length) {
            mount(card([bar(null), el('p', 'note', NS.t('no_issues'))]));
            return;
        }
        var i = list[state.at];
        var body = [];
        var kicker = el('div', 'kicker', [NS.t(i.level === 'error' ? 'error' : 'warning'), NS.t('kind_' + i.kind), i.type].filter(Boolean).join(' · '));
        kicker.setAttribute('data-level', i.level);
        var h = el('h2', 'title', title(i));
        body.push(kicker, h);
        var where = el('div', 'where');
        if (i.where) where.append(NS.breakable(i.where));
        if (i.src) where.append(el('span', 'from', NS.t('from_request', { request: i.src.m + ' ' + i.src.u })));
        if (where.childNodes.length) body.push(where);
        if (i.kind === 'query' && i.detail) body.push(code([i.detail], 0, 0));
        if (i.frame) body.push(code(i.frame.lines, i.frame.start, i.frame.line, i.frame.file));
        if (i.stack && i.stack.length) body.push(NS.stackView(i.stack));
        var content = el('div', 'card-body' + (dir ? ' ' + dir : ''));
        content.append.apply(content, body);
        var c = card([bar(i), content]);
        mount(c);
        c.focus();
    }

    /** Keep the card node in place: re-inserting it would restart its open animation. @param {HTMLElement} c */
    function mount(c) {
        if (c.parentNode !== NS.overlay) NS.overlay.replaceChildren(c);
    }

    /** @param {any} i */
    function bar(i) {
        var b = el('div', 'card-bar');
        var n = state.list.length;
        var pager = el('div', 'pager');
        pager.append(
            button('btn icon', '‹', NS.t('prev'), function () { go(-1); }),
            el('span', 'count', n ? state.at + 1 + '/' + n : '0'),
            button('btn icon', '›', NS.t('next'), function () { go(1); }),
        );
        b.append(pager, el('span', 'spacer'));
        if (i) {
            var copy = button('btn', NS.t('copy'), NS.t('copy'), function () {
                var text = [title(i), i.where, i.detail].concat((i.stack || []).map(function (/** @type {any} */ f) { return f.where + '  ' + f.fn; }))
                    .filter(Boolean).join('\n');
                navigator.clipboard.writeText(text).then(function () {
                    copy.textContent = NS.t('copied');
                    setTimeout(function () { copy.textContent = NS.t('copy'); }, 1500);
                });
            });
            b.append(copy);
        }
        b.append(button('btn icon', '×', NS.t('close'), NS.closeIssues));
        return b;
    }

    /** @param {string[]} lines @param {number} start @param {number} mark @param {string} [file] */
    function code(lines, start, mark, file) {
        var pre = el('pre', 'code');
        if (file) pre.setAttribute('aria-label', file);
        lines.forEach(function (text, k) {
            var n = start ? start + k : 0;
            var line = el('span', 'line' + (n && n === mark ? ' hot' : ''));
            if (n) line.append(el('span', 'ln', String(n)));
            line.append(el('span', 'src', text || ' '));
            pre.append(line);
        });
        return pre;
    }

    /** @param {any[]} stack */
    NS.stackView = function (stack) {
        var box = el('div', 'stack-box');
        box.append(el('div', 'label', NS.t('call_stack')));
        var list = el('ol', 'frames');
        var hidden = 0;
        stack.forEach(function (f) {
            var li = el('li', f.app ? 'app' : 'lib');
            li.append(el('span', 'fn', f.fn || '—'));
            var w = el('span', 'sub');
            w.append(NS.breakable(f.where));
            li.append(w);
            if (!f.app) {
                li.hidden = true;
                hidden++;
            }
            list.append(li);
        });
        box.append(list);
        if (hidden) {
            var open = false;
            var toggle = el('button', 'btn', NS.t('show_ignored', { count: hidden }));
            toggle.type = 'button';
            toggle.setAttribute('aria-expanded', 'false');
            toggle.addEventListener('click', function () {
                open = !open;
                list.querySelectorAll('.lib').forEach(function (/** @type {Element} */ li, /** @type {number} */ k) {
                    var item = /** @type {HTMLElement} */ (li);
                    item.hidden = !open;
                    item.style.setProperty('--i', String(k));
                    item.classList.toggle('reveal', open);
                });
                toggle.textContent = open ? NS.t('hide_ignored') : NS.t('show_ignored', { count: hidden });
                toggle.setAttribute('aria-expanded', String(open));
            });
            box.append(toggle);
        }
        return box;
    };
})();
