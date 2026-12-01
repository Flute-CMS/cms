// @ts-check
(function () {
    /** @type {any} */
    var NS = window.__fluteDevbar;
    var el = NS.el;
    var VIEWS = { performance: 'viewPerformance', queries: 'viewQueries', requests: 'viewRequests' };
    var PANEL = { performance: 'time', queries: 'db', requests: '' };
    NS.screen = 'home';

    NS.menuOpen = function () { return !!NS.menu && !NS.menu.hidden; };
    NS.toggleMenu = function () { NS.menuOpen() ? NS.closeMenu(true) : NS.openMenu(); };

    NS.openMenu = function () {
        if (!NS.menu) {
            NS.menu = el('div', 'menu');
            NS.menu.setAttribute('role', 'dialog');
            NS.menu.setAttribute('aria-label', NS.t('open_menu'));
            NS.root.append(NS.menu);
            NS.listeners.push(function () { if (NS.menuOpen()) NS.renderMenu(); });
            document.addEventListener('pointerdown', function (e) {
                if (NS.menuOpen() && e.composedPath().indexOf(NS.host) === -1) NS.closeMenu(false);
            });
        }
        if (NS.closeIssues) NS.closeIssues();
        NS.screen = 'home';
        NS.menu.hidden = false;
        NS.animNext = true;
        NS.replay(NS.menu, 'enter');
        NS.corner(NS.cornerName);
        NS.pill.setAttribute('aria-expanded', 'true');
        NS.renderMenu();
        var first = NS.menu.querySelector('.item');
        if (first) first.focus();
    };

    /** @param {boolean} refocus */
    NS.closeMenu = function (refocus) {
        if (!NS.menu) return;
        NS.menu.hidden = true;
        NS.pill.setAttribute('aria-expanded', 'false');
        if (refocus && !NS.dock.hidden) NS.pill.focus();
    };

    /** @param {string} t @param {string} [screen] */
    NS.show = function (t, screen) {
        NS.view = t;
        if (screen) NS.screen = screen;
        if (!NS.menuOpen()) NS.openMenu();
        NS.renderMenu();
    };

    NS.renderMenu = function () {
        var t = NS.view || NS.page.t;
        var e = NS.find(t) || NS.page;
        var s = NS.cache[t];
        NS.menu.classList.toggle('wide', NS.screen !== 'home');
        // Charts grow and numbers count up once per view, not on every live update.
        var anim = !!s && (NS.animNext || NS.lastScreen !== NS.screen || !NS.lastHadData);
        NS.animNext = false;
        NS.lastScreen = NS.screen;
        NS.lastHadData = !!s;
        NS.menu.classList.toggle('anim', anim);
        var body = el('div', 'menu-body');
        if (NS.screen === 'requests') body.append(NS.viewRequests());
        else if (!s) body.append(el('p', 'note', NS.error ? NS.t(NS.error) : NS.t('loading')));
        else if (NS.screen === 'home') body.append(items(s));
        else body.append(NS[/** @type {any} */ (VIEWS)[NS.screen]](s));
        NS.menu.replaceChildren(header(e, s), body);
        if (NS.screen !== 'home') NS.menu.append(footer(t));
        if (anim) body.querySelectorAll('.chip-value').forEach(function (/** @type {Element} */ v) { NS.countUp(/** @type {HTMLElement} */ (v)); });
        if (!s) {
            NS.summary(t).then(function () {
                NS.error = '';
                if (NS.view === t && NS.menuOpen()) NS.renderMenu();
            }, function (/** @type {Error} */ err) {
                NS.error = err.message;
                if (NS.view === t && NS.menuOpen()) NS.renderMenu();
            });
        }
    };

    /** @param {string} cls @param {string} text @param {() => void} go */
    function button(cls, text, go) {
        var b = el('button', cls, text);
        b.type = 'button';
        b.addEventListener('click', go);
        return b;
    }

    /** @param {any} e @param {any} s */
    function header(e, s) {
        var h = el('div', 'menu-head');
        if (NS.screen !== 'home') {
            h.append(button('btn back', '‹ ' + NS.t('back'), function () { NS.screen = 'home'; NS.renderMenu(); }));
            h.append(el('div', 'menu-title', NS.t(NS.screen)));
            return h;
        }
        var title = el('div', 'menu-title');
        title.append(NS.breakable(s ? s.label : e.u));
        var meta = el('div', 'meta');
        var dot = el('span', 'dot');
        dot.setAttribute('data-level', s ? s.level : e.l);
        var status = el('span');
        status.append(dot, e.m + ' ' + e.s + (s && s.statusText ? ' ' + s.statusText : ''));
        meta.append(status, el('span', '', NS.ms(e.ms)), el('span', '', e.k === 'page' ? NS.t('page') : NS.t('request_of', { kind: e.k })));
        h.append(title, meta);
        if (s && s.routeName) h.append(el('div', 'sub', s.routeName));
        if (NS.page && e.t !== NS.page.t) h.append(button('btn back', '‹ ' + NS.t('back_to_page'), function () { NS.show(NS.page.t, 'home'); }));
        return h;
    }

    /** @param {string} label @param {string} value @param {() => void} go @param {string} [level] */
    function item(label, value, go, level) {
        var b = button('item', '', go);
        var v = el('span', 'value', value);
        if (level) v.setAttribute('data-level', level);
        b.append(el('span', '', label), v, el('span', 'chev', '›'));
        return b;
    }

    /** @param {any} s */
    function items(s) {
        var list = el('div', 'items');
        var own = NS.page && s.token === NS.page.t;
        var issues = own ? NS.totals() : { count: s.issues.length, level: s.level };
        list.append(
            item(NS.t('issues'), String(issues.count), function () { NS.openIssues(0, s.token); }, issues.count ? issues.level : ''),
            item(NS.t('performance'), NS.ms(s.ms), function () { NS.screen = 'performance'; NS.renderMenu(); }),
            item(NS.t('queries'), NS.t('sql_value', { count: s.db.count, ms: NS.ms(s.db.ms) }), function () { NS.screen = 'queries'; NS.renderMenu(); },
                s.queries.some(function (/** @type {any} */ q) { return q.nPlusOne || q.slow; }) ? 'warn' : ''),
            item(NS.t('requests'), String(NS.subs.length), function () { NS.screen = 'requests'; NS.renderMenu(); }),
        );
        const hr = window.__fluteHr;
        if (hr) {
            var paused = hr.isPaused();
            var sw = button('item', '', function () { hr.setPaused(!hr.isPaused()); });
            sw.setAttribute('role', 'switch');
            sw.setAttribute('aria-checked', String(!paused));
            var knob = el('span', 'switch');
            knob.append(el('i'));
            sw.append(el('span', '', NS.t('live_reload')), el('span', 'value', NS.t(paused ? 'live_paused' : 'live_on')), knob);
            list.append(sw);
        }
        var full = /** @type {HTMLAnchorElement} */ (el('a', 'item', ''));
        full.href = NS.base + '/' + encodeURIComponent(s.token);
        full.target = '_blank';
        full.rel = 'noopener';
        full.append(el('span', '', NS.t('open_profile')), el('span', 'chev', '↗'));
        var hide = button('item', '', function () { NS.hide(true); });
        hide.append(el('span', '', NS.t('hide')));
        list.append(el('div', 'sep'), full, hide);
        return list;
    }

    /** @param {string} t */
    function footer(t) {
        var f = el('div', 'menu-foot');
        var panel = /** @type {any} */ (PANEL)[NS.screen];
        var home = NS.screen === 'requests';
        var full = /** @type {HTMLAnchorElement} */ (el('a', 'btn full', NS.t(home ? 'open_profiles' : 'open_profile') + ' ↗'));
        full.href = NS.base + (home ? '' : '/' + encodeURIComponent(t) + (panel ? '?panel=' + panel : ''));
        full.target = '_blank';
        full.rel = 'noopener';
        f.append(full, el('span', 'spacer'), button('btn', NS.t('hide'), function () { NS.hide(true); }));
        return f;
    }

    // Boot: every full page (and live reload) ships one record; consume the newest.
    var boots = document.querySelectorAll('script[data-flute-devbar-boot]');
    var node = boots[boots.length - 1];
    if (!node) return;
    var boot;
    try { boot = JSON.parse(node.textContent || '{}'); } catch (e) { return; }
    Array.prototype.forEach.call(boots, function (/** @type {Element} */ n) { n.remove(); });
    NS.mount(boot);
    NS.setPage({ t: boot.token, m: boot.method, u: boot.url, s: boot.status, ms: boot.ms, i: boot.issues, l: boot.level, k: 'page', at: Date.now() });
    NS.renderPill();
})();
