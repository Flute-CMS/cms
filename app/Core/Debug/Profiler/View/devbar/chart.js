// @ts-check
// Waterfall of request stages and a bar sparkline of the tab's requests.
(function () {
    /** @type {any} */
    var NS = window.__fluteDevbar;

    /** @param {Array<{label:string, ms:number}>} phases */
    NS.waterfall = function (phases) {
        var total = phases.reduce(function (sum, p) { return sum + p.ms; }, 0) || 1;
        var box = NS.el('div', 'fall');
        var at = 0;
        phases.forEach(function (p, i) {
            var label = NS.t('phase_' + p.label) === 'phase_' + p.label ? p.label : NS.t('phase_' + p.label);
            var row = NS.el('div', 'fall-row');
            var track = NS.el('div', 'fall-track');
            var bar = NS.el('span');
            bar.style.left = (at / total) * 100 + '%';
            bar.style.width = Math.max(0.6, (p.ms / total) * 100) + '%';
            bar.style.setProperty('--i', String(i));
            track.append(bar);
            row.append(NS.el('span', 'fall-label', label), track, NS.el('span', 'fall-ms', NS.ms(p.ms)));
            row.title = label + ' · ' + NS.ms(p.ms);
            box.append(row);
            at += p.ms;
        });
        return box;
    };

    /**
     * @param {Array<any>} list entries, oldest first
     * @param {string} current token shown
     * @param {(t: string) => void} pick
     */
    NS.spark = function (list, current, pick) {
        var wrap = NS.el('div');
        var bars = NS.el('div', 'spark');
        var values = list.map(function (e) { return e.ms || 0; });
        var max = Math.max.apply(null, values.concat([1]));
        var sorted = values.slice().sort(function (a, b) { return a - b; });
        var median = sorted.length ? sorted[Math.floor((sorted.length - 1) / 2)] : 0;
        // A request that arrived since the last draw slides in (unless the whole chart grows in).
        var seen = NS.sparkSeen;
        var growing = NS.menu && NS.menu.classList.contains('anim');
        NS.sparkSeen = {};
        list.forEach(function (e, i) {
            NS.sparkSeen[e.t] = 1;
            var b = NS.el('button');
            b.style.setProperty('--i', String(i));
            if (seen && !seen[e.t] && !growing) b.classList.add('new');
            b.type = 'button';
            b.style.height = Math.max(6, Math.round(((e.ms || 0) / max) * 100)) + '%';
            var level = e.s >= 500 || e.l === 'error' ? 'error' : e.s >= 400 || e.l === 'warn' ? 'warn' : '';
            if (level) b.setAttribute('data-level', level);
            if (e.t === current) b.classList.add('on');
            var label = e.m + ' ' + e.u + ' · ' + e.s + ' · ' + NS.ms(e.ms) + (e.k !== 'page' ? ' · ' + e.k : '');
            b.title = label;
            b.setAttribute('aria-label', label);
            b.addEventListener('click', function () { pick(e.t); });
            bars.append(b);
        });
        var axis = NS.el('div', 'axis', NS.t('recent_axis', { median: NS.ms(median), max: NS.ms(max) }));
        wrap.append(bars, axis);
        return wrap;
    };
})();
