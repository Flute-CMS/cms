// @ts-check
/** Chart kit: donut (part-to-whole, at most four slices, the rest folds into Other) and meter. Registered on window.FluteCharts. */
(function (global) {
    'use strict';

    var FC = global.FluteCharts;
    if (!FC) {
        return;
    }
    /** @type {FluteChartsUtil} */
    var u = FC.util;
    var MAX_SLICES = 4;

    /** Donut slices from labels + the first series; a tail over four becomes "Other". @param {FluteVizInst} inst @returns {FluteVizSlice[]} */
    function slices(inst) {
        var cfg = inst.cfg;
        var data = inst.values[0] || [];
        var list = data.map(function (v, i) { return { i: i, label: cfg.labels[i], value: v === null ? 0 : Math.max(0, v) }; });
        if (list.length > MAX_SLICES + 1) {
            var head = list.slice(0, MAX_SLICES);
            var rest = list.slice(MAX_SLICES).reduce(function (a, b) { return a + b.value; }, 0);
            head.push({ i: MAX_SLICES, label: cfg.other || u.l10n('chart_other', 'Other'), value: rest });
            list = head;
        }
        return list;
    }

    /**
     * @param {FluteVizInst} inst @param {FluteVizCtx} ctx @param {FluteVizArc[]} parts @param {number} total
     * @param {string} center @param {string} caption
     */
    function ring(inst, ctx, parts, total, center, caption) {
        var W = inst.w;
        var H = inst.h;
        var size = Math.min(W, H);
        var stroke = Math.max(10, Math.min(18, size * 0.11));
        var r = size / 2 - stroke / 2 - 1;
        var cx = W / 2;
        var cy = H / 2;
        inst.plot.style.setProperty('--fv-hole', Math.max(0, 2 * (r - stroke / 2) - 16) + 'px');
        var g = u.el('g', { class: 'flute-viz__ring', transform: 'rotate(-90 ' + cx + ' ' + cy + ')' }, ctx.svg);
        u.el('circle', { class: 'flute-viz__track is-ring', cx: cx, cy: cy, r: r, 'stroke-width': stroke, fill: 'none' }, g);
        if (ctx.empty) {
            u.el('circle', { class: 'flute-viz__gap is-ring', cx: cx, cy: cy, r: r, 'stroke-width': stroke, fill: 'none', stroke: ctx.hatch }, g);
        }
        var gapPct = parts.length > 1 ? Math.min(1.2, 60 / (2 * Math.PI * r)) : 0;
        var start = 0;
        /** @type {SVGElement[]} */
        var nodes = [];
        /** @type {number[]} */
        var mids = [];
        parts.forEach(function (p, k) {
            var pct = total ? (p.value / total) * 100 : 0;
            mids.push(start + pct / 2);
            if (pct > 0) {
                var len = Math.max(0.01, pct - gapPct);
                var seg = u.el('circle', {
                    class: 'flute-viz__seg', cx: cx, cy: cy, r: r, fill: 'none', 'stroke-width': stroke, pathLength: 100,
                    'stroke-dasharray': len + ' ' + (100 - len), 'stroke-dashoffset': -start,
                    'data-s': p.s === undefined ? Math.min(k, 3) : p.s, 'data-tone': p.tone,
                }, g);
                seg.style.setProperty('--i', String(k));
                nodes[k] = seg;
            }
            start += pct;
        });
        var mid = u.html('div', 'flute-viz__center');
        var big = u.html('span', 'flute-viz__center-val', center);
        mid.appendChild(big);
        if (caption) { mid.appendChild(u.html('span', 'flute-viz__center-cap', caption)); }
        ctx.overlay = mid;

        return {
            nodes: nodes,
            hit: function (/** @type {number} */ x, /** @type {number} */ y) {
                var dx = x - cx;
                var dy = y - cy;
                var dist = Math.sqrt(dx * dx + dy * dy);
                if (dist < r - stroke || dist > r + stroke) { return null; }
                var a = (Math.atan2(dy, dx) * 180 / Math.PI + 90 + 360) % 360 / 3.6;
                var acc = 0;
                for (var k = 0; k < parts.length; k++) {
                    acc += total ? (parts[k].value / total) * 100 : 0;
                    if (a <= acc) { return k; }
                }
                return parts.length - 1;
            },
            anchor: function (/** @type {number} */ k) {
                var ang = (mids[k] * 3.6 - 90) * Math.PI / 180;
                return { x: cx + Math.cos(ang) * r, y: cy + Math.sin(ang) * r - stroke / 2 };
            },
        };
    }

    FC.define('donut', /** @type {FluteVizDraw} */ (function (inst, ctx) {
        var all = slices(inst);
        var shown = all.map(function (p) { return ctx.visible(p.i) ? p : { i: p.i, label: p.label, value: 0 }; });
        var total = shown.reduce(function (a, b) { return a + b.value; }, 0);
        // Legend keys are slices, not series: the core's series-based empty check does not apply.
        ctx.empty = !total;
        var geo = ring(inst, ctx, shown.map(function (p, k) { return { value: p.value, s: Math.min(k, 4) }; }), total,
            u.fmtValue(inst, total), inst.cfg.caption || '');
        ctx.legendItems = all.map(function (p, k) {
            var pct = total && ctx.visible(p.i) ? Math.round((p.value / total) * 100) + '%' : '';
            return { key: p.i, s: Math.min(k, 4), name: u.fmtLabel(inst, p.label, false), value: pct };
        });
        return {
            count: all.length,
            hit: geo.hit,
            anchor: geo.anchor,
            highlight: function (k) { geo.nodes.forEach(function (n, j) { if (n) { n.classList.toggle('is-active', j === k); } }); },
            tip: function (k) {
                var p = shown[k];
                return {
                    head: u.fmtLabel(inst, p.label, true),
                    rows: [{ s: Math.min(k, 4), value: u.fmtValue(inst, p.value) + (total ? ' · ' + Math.round((p.value / total) * 100) + '%' : '') }],
                };
            },
        };
    }));

    FC.define('meter', /** @type {FluteVizDraw} */ (function (inst, ctx) {
        var cfg = inst.cfg;
        var v = (inst.values[0] || [])[0];
        var max = typeof cfg.max === 'number' && cfg.max > 0 ? cfg.max : 100;
        if (v === null || v === undefined) { ctx.empty = true; v = 0; }
        var clamped = Math.max(0, Math.min(max, v));
        var pct = Math.round((clamped / max) * 100);
        var geo = ring(inst, ctx, [{ value: clamped, s: 0, tone: /** @type {Partial<FluteVizSeries>} */ (cfg.series[0] || {}).tone }], max,
            ctx.empty ? "\u2014" : pct + "%", cfg.caption || "");
        return {
            count: 1,
            hit: function (x, y) { return geo.hit(x, y) === null ? null : 0; },
            anchor: function () { return geo.anchor(0); },
            highlight: function (k) { if (geo.nodes[0]) { geo.nodes[0].classList.toggle('is-active', k === 0); } },
            tip: function () {
                return { head: cfg.label || '', rows: [{ s: 0, value: u.fmtValue(inst, ctx.empty ? null : v) + ' / ' + u.fmtValue(inst, max) }] };
            },
        };
    }));
})(window);
