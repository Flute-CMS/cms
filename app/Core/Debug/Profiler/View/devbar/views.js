// @ts-check
// Menu sub-views: Performance, Queries and Requests.
(function () {
    /** @type {any} */
    var NS = window.__fluteDevbar;
    var el = NS.el;

    /** @param {string} label @param {Node} body */
    function section(label, body) {
        var s = el('div', 'section');
        s.append(el('div', 'label', label), body);
        return s;
    }

    /** @param {string} label @param {string} value @param {string} rating '' when unknown @param {string} [note] */
    function chip(label, value, rating, note) {
        var c = el('div', 'chip');
        c.style.setProperty('--i', String(chipIndex++));
        c.append(el('div', 'chip-label', label), el('div', 'chip-value', value));
        var r = el('div', 'chip-rate');
        var dot = el('span', 'dot');
        dot.setAttribute('data-rate', rating || 'none');
        r.append(dot, rating ? NS.t(rating) : note || NS.t('no_data'));
        c.append(r);
        return c;
    }

    /** @param {HTMLElement} r @param {() => void} go */
    NS.clickable = function (r, go) {
        r.classList.add('link');
        r.setAttribute('role', 'button');
        r.tabIndex = 0;
        r.addEventListener('click', go);
        r.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); }
        });
        return r;
    };

    var chipIndex = 0;

    /** @param {any} s */
    NS.viewPerformance = function (s) {
        chipIndex = 0;
        var box = el('div');
        var grid = el('div', 'chips');
        var memMb = s.memory / 1048576;
        grid.append(chip(NS.t('server_time'), NS.ms(s.ms), NS.rate('server', s.ms)));
        if (NS.page && s.token === NS.page.t) {
            var v = NS.vitals;
            grid.append(
                chip('TTFB', v.ttfb === null ? '—' : NS.ms(v.ttfb), NS.rate('ttfb', v.ttfb)),
                chip('LCP', v.lcp === null ? '—' : NS.ms(v.lcp), NS.rate('lcp', v.lcp)),
                chip('INP', v.inp === null ? '—' : NS.ms(v.inp), NS.rate('inp', v.inp), NS.t('no_interaction')),
                chip('CLS', v.cls.toFixed(3), NS.rate('cls', v.cls)),
            );
        }
        grid.append(
            chip(NS.t('sql'), NS.t('sql_value', { count: s.db.count, ms: NS.ms(s.db.ms) }), NS.rate('sql', s.db.count)),
            chip(NS.t('memory'), NS.mb(s.memory), NS.rate('memory', memMb)),
        );
        box.append(grid);
        if (NS.page && s.token === NS.page.t) box.append(el('p', 'note', NS.t('browser_note')));
        if (s.phases.length) box.append(section(NS.t('phases'), NS.waterfall(s.phases)));
        var recent = NS.history();
        if (recent.length > 1) box.append(section(NS.t('recent'), NS.spark(recent, s.token, NS.show)));
        return box;
    };

    /** @param {any} s */
    NS.viewQueries = function (s) {
        if (!s.queries.length) return el('p', 'note', NS.t('no_queries'));
        var box = el('div');
        box.append(el('div', 'label', NS.t('queries_total', { count: s.db.count, ms: NS.ms(s.db.ms) })));
        var table = el('div', 'qtable');
        table.setAttribute('role', 'table');
        var head = el('div', 'qrow qhead');
        head.setAttribute('role', 'row');
        head.append(el('span', '', NS.t('col_query')), el('span', 'num', NS.t('col_calls')), el('span', 'num', NS.t('col_time')));
        table.append(head);
        var max = Math.max.apply(null, s.queries.map(function (/** @type {any} */ q) { return q.ms; }).concat([0.001]));
        s.queries.forEach(function (/** @type {any} */ q) {
            var row = el('div', 'qrow');
            row.setAttribute('role', 'row');
            var cell = el('div', 'qsql');
            cell.append(el('span', 'sql', q.sql));
            if (q.caller) {
                var from = el('span', 'sub');
                from.append(NS.breakable(q.caller));
                cell.append(from);
            }
            var calls = el('div', 'num', String(q.count));
            if (q.nPlusOne) calls.append(el('span', 'tag', 'N+1'));
            var time = el('div', 'num qtime' + (q.slow ? ' warn' : ''));
            var bar = el('span', 'qbar');
            var fill = el('i');
            fill.style.width = Math.max(2, (q.ms / max) * 100) + '%';
            bar.append(fill);
            time.append(el('span', '', NS.ms(q.ms)), bar);
            row.append(cell, calls, time);
            row.title = NS.t('show_query');
            table.append(NS.clickable(row, function () { row.classList.toggle('open'); }));
        });
        box.append(table);
        return box;
    };

    NS.viewRequests = function () {
        var list = el('div', 'rows');
        [NS.page].concat(NS.subs.slice().reverse()).forEach(function (/** @type {any} */ e) {
            var r = el('div', 'row');
            var main = el('div', 'main');
            main.append(NS.breakable(e.m + ' ' + e.u));
            var sub = el('div', 'sub', (e.k === 'page' ? NS.t('this_page') : e.k) + ' · ' + e.s);
            if (e.s >= 400) sub.classList.add(e.s >= 500 ? 'error' : 'warn');
            r.append(main, el('div', 'num', NS.ms(e.ms)), sub);
            if (e.t === NS.view) r.classList.add('cur');
            list.append(NS.clickable(r, function () { NS.show(e.t, 'performance'); }));
        });
        var box = el('div');
        if (!NS.subs.length) box.append(el('p', 'note', NS.t('no_requests')));
        box.append(list);
        return box;
    };
})();
