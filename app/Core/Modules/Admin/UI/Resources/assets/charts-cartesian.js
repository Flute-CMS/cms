// @ts-check
/** Charts on x/y axes: bar, line / area, sparkline and hbar. Registered on window.FluteCharts. */
(function (global) {
    'use strict';

    var FC = global.FluteCharts;
    if (!FC) {
        return;
    }
    /** @type {FluteChartsUtil} */
    var u = FC.util;

    /**
     * Rect with only the far corners rounded (top for bars, right for hbars).
     * @param {number} x @param {number} y @param {number} w @param {number} h @param {number} r @param {string} [dir]
     */
    function barPath(x, y, w, h, r, dir) {
        r = Math.max(0, Math.min(r, w / 2, h));
        if (dir === 'right') {
            return 'M' + x + ',' + y + 'H' + (x + w - r) + 'Q' + (x + w) + ',' + y + ' ' + (x + w) + ',' + (y + r)
                + 'V' + (y + h - r) + 'Q' + (x + w) + ',' + (y + h) + ' ' + (x + w - r) + ',' + (y + h) + 'H' + x + 'Z';
        }
        if (dir === 'down') {
            return 'M' + x + ',' + y + 'H' + (x + w) + 'V' + (y + h - r) + 'Q' + (x + w) + ',' + (y + h) + ' ' + (x + w - r) + ',' + (y + h)
                + 'H' + (x + r) + 'Q' + x + ',' + (y + h) + ' ' + x + ',' + (y + h - r) + 'Z';
        }
        return 'M' + x + ',' + (y + h) + 'V' + (y + r) + 'Q' + x + ',' + y + ' ' + (x + r) + ',' + y
            + 'H' + (x + w - r) + 'Q' + (x + w) + ',' + y + ' ' + (x + w) + ',' + (y + r) + 'V' + (y + h) + 'Z';
    }

    /** Monotone cubic (Fritsch–Carlson): smooth, never overshoots a peak. @param {number[][]} pts */
    function smooth(pts) {
        var n = pts.length;
        if (n < 3) { return straight(pts); }
        /** @type {number[]} */
        var dx = [];
        /** @type {number[]} */
        var m = [];
        /** @type {number[]} */
        var t = [];
        for (var i = 0; i < n - 1; i++) {
            dx[i] = pts[i + 1][0] - pts[i][0];
            m[i] = (pts[i + 1][1] - pts[i][1]) / (dx[i] || 1);
        }
        t[0] = m[0];
        t[n - 1] = m[n - 2];
        for (i = 1; i < n - 1; i++) {
            t[i] = m[i - 1] * m[i] <= 0 ? 0 : 3 * (dx[i - 1] + dx[i]) / ((2 * dx[i] + dx[i - 1]) / m[i - 1] + (dx[i] + 2 * dx[i - 1]) / m[i]);
        }
        var d = 'M' + pts[0][0] + ',' + pts[0][1];
        for (i = 0; i < n - 1; i++) {
            var h = dx[i] / 3;
            d += 'C' + (pts[i][0] + h) + ',' + (pts[i][1] + t[i] * h) + ' '
                + (pts[i + 1][0] - h) + ',' + (pts[i + 1][1] - t[i + 1] * h) + ' '
                + pts[i + 1][0] + ',' + pts[i + 1][1];
        }
        return d;
    }

    /** @param {number[][]} pts */
    function straight(pts) {
        return pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0] + ',' + p[1]; }).join('');
    }

    /** @param {number} v */
    function r1(v) { return Math.round(v * 10) / 10; }

    /** @param {FluteVizInst} inst @param {FluteVizCtx} ctx */
    function series(inst, ctx) {
        /** @type {FluteVizShownSeries[]} */
        var out = [];
        inst.cfg.series.forEach(function (s, si) {
            if (ctx.visible(si)) { out.push({ s: si, tone: s.tone, name: s.name, data: inst.values[si] || [] }); }
        });
        return out;
    }

    /** @param {FluteVizInst} inst */
    function countOf(inst) {
        var n = inst.cfg.labels.length;
        inst.values.forEach(function (d) { n = Math.max(n, d.length); });
        return n;
    }

    /**
     * Shared frame: y scale, gridlines, tick labels, x labels.
     * @param {FluteVizInst} inst @param {FluteVizCtx} ctx @param {FluteVizShownSeries[]} list @param {number} n
     * @param {{compact?: boolean, stacked?: boolean, line?: boolean}} opts
     * @returns {FluteVizFrame}
     */
    function frame(inst, ctx, list, n, opts) {
        var cfg = inst.cfg;
        var compact = !!opts.compact;
        var W = inst.w;
        var H = inst.h;
        var lo = 0;
        var hi = 0;
        var integer = true;
        for (var i = 0; i < n; i++) {
            var pos = 0;
            var neg = 0;
            list.forEach(function (s) {
                var v = s.data[i];
                if (v === null || v === undefined) { return; }
                if (v % 1) { integer = false; }
                if (opts.stacked) { if (v >= 0) { pos += v; } else { neg += v; } } else { hi = Math.max(hi, v); lo = Math.min(lo, v); }
            });
            if (opts.stacked) { hi = Math.max(hi, pos); lo = Math.min(lo, neg); }
        }
        if (typeof cfg.max === 'number') { hi = Math.max(hi, cfg.max); }
        if (typeof cfg.min === 'number') { lo = Math.min(lo, cfg.min); }
        // Counts start at zero; only a rate or an average zooms in on its range.
        if (opts.line && !integer && typeof cfg.min !== 'number' && lo >= 0) {
            var dataMin = Infinity;
            list.forEach(function (s) { s.data.forEach(function (v) { if (v !== null && v !== undefined) { dataMin = Math.min(dataMin, v); } }); });
            if (dataMin > hi * 0.6 && dataMin !== Infinity) { lo = dataMin - (hi - dataMin); }
        }
        var yAxis = !compact && cfg.yAxis !== false && !ctx.empty;
        var xAxis = !compact && cfg.xAxis !== false && cfg.labels.length > 0;
        var top = compact ? 2 : 10;
        var bottom = xAxis ? 22 : (compact ? 1 : 2);
        /** @type {FluteVizScale} */
        var sc = compact
            ? { lo: lo, hi: hi > lo ? hi : lo + 1, ticks: [] }
            : u.scale(lo, hi, Math.max(2, Math.floor((H - top - bottom) / 44)), integer);
        if (typeof cfg.max === 'number' && !compact) { sc.hi = Math.max(sc.hi, cfg.max); }
        var left = 0;
        if (yAxis) {
            sc.ticks.forEach(function (t) { left = Math.max(left, u.textWidth(u.fmtTick(inst, t))); });
            left = Math.ceil(left) + 10;
        }
        var right = compact ? 0 : 2;
        var plot = /** @type {FluteVizFrame} */ ({ left: left, top: top, width: Math.max(10, W - left - right), height: Math.max(10, H - top - bottom) });
        // `reverse`: smaller is better (a place in a ranking), so it is drawn higher.
        plot.y = cfg.reverse
            ? function (v) { return plot.top + ((v - sc.lo) / ((sc.hi - sc.lo) || 1)) * plot.height; }
            : function (v) { return plot.top + plot.height - ((v - sc.lo) / ((sc.hi - sc.lo) || 1)) * plot.height; };

        if (yAxis) {
            var g = u.el('g', { class: 'flute-viz__axis' }, ctx.svg);
            sc.ticks.forEach(function (t) {
                var y = r1(plot.y(t)) + 0.5;
                u.el('line', { class: t === 0 ? 'flute-viz__grid is-zero' : 'flute-viz__grid', x1: left, x2: W - right, y1: y, y2: y }, g);
                var text = u.el('text', { class: 'flute-viz__tick', x: left - 8, y: y, 'text-anchor': 'end', 'dominant-baseline': 'middle' }, g);
                text.textContent = u.fmtTick(inst, t);
            });
        }
        plot.xLabels = function (xAt) {
            if (!xAxis || !n) { return; }
            var shown = cfg.labels.map(function (l) { return u.fmtLabel(inst, l, false); });
            var widest = 0;
            shown.forEach(function (s) { widest = Math.max(widest, u.textWidth(s)); });
            var step = u.labelStep(n, plot.width / Math.max(1, n), widest, plot.width);
            var g2 = u.el('g', { class: 'flute-viz__axis' }, ctx.svg);
            var lastRight = -Infinity;
            for (var k = 0; k < n; k += step) {
                if (shown[k] === undefined) { continue; }
                var x = xAt(k);
                var tw = u.textWidth(shown[k]);
                var anchor = x - tw / 2 < 0 ? 'start' : (x + tw / 2 > W ? 'end' : 'middle');
                var leftEdge = anchor === 'start' ? x : (anchor === 'end' ? x - tw : x - tw / 2);
                if (leftEdge < lastRight + 8) { continue; }
                lastRight = leftEdge + tw;
                var text = u.el('text', { class: 'flute-viz__tick', x: r1(x), y: H - 6, 'text-anchor': anchor }, g2);
                text.textContent = shown[k];
            }
        };
        return plot;
    }

    /** @param {FluteVizInst} inst @param {FluteVizCtx} ctx @returns {FluteVizGeo} */
    function drawBar(inst, ctx) {
        var cfg = inst.cfg;
        var list = series(inst, ctx);
        var n = countOf(inst);
        var compact = cfg.type === 'sparkline';
        var stacked = !!cfg.stacked && list.length > 1;
        var plot = frame(inst, ctx, list, n, { compact: compact, stacked: stacked });
        var slot = plot.width / Math.max(1, n);
        var gap = compact ? Math.min(2, slot * 0.3) : Math.max(2, Math.min(12, slot * 0.14));
        var groupW = Math.min(slot - gap, compact ? slot : 44 * (stacked ? 1 : list.length));
        var barW = stacked || !list.length ? groupW : Math.max(1, (groupW - (list.length - 1) * 2) / list.length);
        var radius = compact ? 1.5 : Math.min(4, barW / 3);
        var y0 = plot.y(0);
        var band = compact ? null : u.el('rect', { class: 'flute-viz__band', x: 0, y: plot.top, width: 0, height: plot.height, rx: 4 }, ctx.svg);
        if (!ctx.empty) {
            // Sparklines too: one hairline baseline instead of a stub per empty bucket (a row of stubs reads as a dotted line).
            u.el('line', { class: 'flute-viz__grid is-zero', x1: plot.left, x2: plot.left + plot.width, y1: r1(y0) + 0.5, y2: r1(y0) + 0.5 }, ctx.svg);
        }
        var g = u.el('g', { class: 'flute-viz__bars' + (cfg.highlight === 'max' ? ' is-hl' : '') }, ctx.svg);
        var max = -Infinity;
        /** @type {number[]} */
        var tops = [];
        /** @type {SVGElement[][]} */
        var marks = [];

        if (cfg.highlight === 'max' && list[0]) {
            list[0].data.forEach(function (v) { if (v !== null && v > max) { max = v; } });
        }

        for (var i = 0; i < n; i++) {
            var x0 = plot.left + i * slot + (slot - groupW) / 2;
            var all = list.every(function (s) { return s.data[i] === null || s.data[i] === undefined; });
            marks[i] = [];
            tops[i] = plot.top + plot.height;
            if (all || ctx.empty) {
                if (compact || (cfg.gaps === 'baseline' && !ctx.empty)) { marks[i] = []; tops[i] = y0; continue; }
                var ghost = u.el('path', {
                    class: 'flute-viz__gap', d: barPath(r1(x0), plot.top, r1(groupW), plot.height, radius), fill: ctx.hatch,
                }, g);
                ghost.style.setProperty('--i', String(i));
                marks[i].push(ghost);
                tops[i] = plot.top + plot.height / 2;
                continue;
            }
            var posAcc = 0;
            var negAcc = 0;
            // Set inside the forEach below; the cast keeps the type from narrowing to null.
            var lastPos = /** @type {{node: SVGElement, x: number, y: number, h: number}|null} */ (null);
            list.forEach(function (s, k) {
                var v = s.data[i];
                if (v === null || v === undefined) { return; }
                var from = stacked ? (v >= 0 ? posAcc : negAcc) : 0;
                var to = from + v;
                if (stacked) { if (v >= 0) { posAcc = to; } else { negAcc = to; } }
                var yA = plot.y(Math.max(from, to));
                var yB = plot.y(Math.min(from, to));
                var h = yB - yA;
                var x = stacked ? x0 : x0 + k * (barW + 2);
                if (v === 0) { tops[i] = Math.min(tops[i], y0); return; }
                if (h < 2) { h = 2; if (v > 0) { yA = yB - 2; } }
                var node = u.el('path', {
                    class: 'flute-viz__bar' + (v < 0 ? ' is-neg' : '')
                        + (cfg.highlight === 'max' && k === 0 && v === max ? ' is-max' : '')
                        + (cfg.openLast && i === n - 1 ? ' is-open' : ''),
                    d: barPath(r1(x), r1(yA), r1(barW), r1(h), stacked ? 0 : radius, v < 0 ? 'down' : 'up'),
                    'data-s': Math.min(s.s, 3),
                    'data-tone': s.tone,
                }, g);
                node.style.setProperty('--i', String(i));
                marks[i].push(node);
                if (v > 0) { lastPos = { node: node, x: x, y: yA, h: h }; }
                tops[i] = Math.min(tops[i], yA);
            });
            if (stacked && lastPos) {
                lastPos.node.setAttribute('d', barPath(r1(lastPos.x), r1(lastPos.y), r1(barW), r1(lastPos.h), radius));
            }
        }

        plot.xLabels(function (k) { return plot.left + k * slot + slot / 2; });

        ctx.legendItems = cfg.series.map(function (s, si) { return { s: si, name: s.name, tone: s.tone }; })
            .filter(function (item) { return item.name; });

        return {
            count: n,
            hit: function (x) {
                if (x < plot.left - 4 || x > plot.left + plot.width + 4) { return null; }
                return Math.max(0, Math.min(n - 1, Math.floor((x - plot.left) / slot)));
            },
            anchor: function (i) { return { x: plot.left + i * slot + slot / 2, y: Math.max(plot.top, tops[i]) }; },
            highlight: function (i) {
                if (band) {
                    band.classList.toggle('is-on', i >= 0);
                    if (i >= 0) { band.setAttribute('x', String(r1(plot.left + i * slot + gap / 4))); band.setAttribute('width', String(r1(slot - gap / 2))); }
                }
                marks.forEach(function (list2, k) {
                    list2.forEach(function (node) { node.classList.toggle('is-active', k === i); });
                });
            },
        };
    }

    /** @param {FluteVizInst} inst @param {FluteVizCtx} ctx @returns {FluteVizGeo} */
    function drawLine(inst, ctx) {
        var cfg = inst.cfg;
        var list = series(inst, ctx);
        var n = countOf(inst);
        var compact = cfg.type === 'sparkline';
        var area = cfg.type === 'area' || (compact && cfg.fill !== false);
        var plot = frame(inst, ctx, list, n, { compact: compact, line: true });
        var inset = compact ? 1 : 4;
        var step = n > 1 ? (plot.width - inset * 2) / (n - 1) : 0;
        var xAt = function (/** @type {number} */ i) { return plot.left + inset + (n > 1 ? i * step : (plot.width - inset * 2) / 2); };
        var g = u.el('g', { class: 'flute-viz__lines' }, ctx.svg);
        var base = Math.min(plot.top + plot.height, plot.y(0));

        if (compact || (cfg.gaps === 'baseline' && !ctx.empty)) {
            // ponytail: sparklines and gaps:'baseline' skip the hatched "no data" bands; the break in the line says it.
        } else if (ctx.empty) {
            u.el('rect', { class: 'flute-viz__gap', x: plot.left, y: plot.top, width: plot.width, height: plot.height, rx: 6, fill: ctx.hatch }, g);
        } else {
            /** @type {number[]} */
            var nulls = [];
            for (var i = 0; i < n; i++) {
                if (list.every(function (s) { return s.data[i] === null || s.data[i] === undefined; })) { nulls.push(i); }
            }
            /** @type {number|null} */
            var runStart = null;
            nulls.concat([Infinity]).forEach(function (idx, k, arr) {
                if (runStart === null) { runStart = idx; }
                if (arr[k + 1] !== idx + 1) {
                    if (idx !== Infinity) {
                        var xa = runStart === 0 ? plot.left : (xAt(runStart - 1) + xAt(runStart)) / 2;
                        var xb = idx === n - 1 ? plot.left + plot.width : (xAt(idx) + xAt(idx + 1)) / 2;
                        u.el('rect', { class: 'flute-viz__gap is-band', x: r1(xa), y: plot.top, width: r1(Math.max(2, xb - xa)), height: plot.height, rx: 3, fill: ctx.hatch }, g);
                    }
                    runStart = null;
                }
            });
        }

        /** @type {FluteVizAttrs[]} */
        var ends = [];
        list.slice().reverse().forEach(function (s) {
            /** @type {number[][][]} */
            var segs = [];
            /** @type {number[][]} */
            var cur = [];
            s.data.forEach(function (v, i) {
                if (v === null || v === undefined) { if (cur.length) { segs.push(cur); } cur = []; return; }
                cur.push([r1(xAt(i)), r1(plot.y(v))]);
            });
            if (cur.length) { segs.push(cur); }
            var tone = { 'data-s': Math.min(s.s, 3), 'data-tone': s.tone };
            segs.forEach(function (pts) {
                var d = cfg.curve === 'straight' ? straight(pts) : smooth(pts);
                if (area && pts.length > 1) {
                    u.el('path', Object.assign({
                        class: 'flute-viz__area',
                        d: d + 'L' + pts[pts.length - 1][0] + ',' + r1(base) + 'L' + pts[0][0] + ',' + r1(base) + 'Z',
                    }, tone), g);
                }
                if (pts.length === 1) {
                    u.el('circle', Object.assign({ class: 'flute-viz__point', cx: pts[0][0], cy: pts[0][1], r: 2.5 }, tone), g);
                } else {
                    u.el('path', Object.assign({ class: 'flute-viz__line', d: d, pathLength: 1 }, tone), g);
                }
            });
            if (!compact && s === list[0] && segs.length) {
                var last = segs[segs.length - 1];
                ends.push(Object.assign({ cx: last[last.length - 1][0], cy: last[last.length - 1][1] }, tone));
            }
        });
        ends.forEach(function (e) { u.el('circle', Object.assign({ class: 'flute-viz__end', r: 3 }, e), g); });

        plot.xLabels(function (k) { return xAt(k); });

        var cross = u.el('line', { class: 'flute-viz__cross', x1: 0, x2: 0, y1: plot.top, y2: plot.top + plot.height }, ctx.svg);
        var dots = list.map(function (s) {
            return u.el('circle', { class: 'flute-viz__dot', r: 4, cx: -10, cy: -10, 'data-s': Math.min(s.s, 3), 'data-tone': s.tone }, ctx.svg);
        });

        ctx.legendItems = cfg.series.map(function (s, si) { return { s: si, name: s.name, tone: s.tone }; })
            .filter(function (item) { return item.name; });

        return {
            count: n,
            hit: function (x) {
                if (x < plot.left - 8 || x > plot.left + plot.width + 8 || !n) { return null; }
                return Math.max(0, Math.min(n - 1, Math.round((x - plot.left - inset) / (step || 1))));
            },
            anchor: function (i) {
                var y = plot.top + plot.height;
                list.forEach(function (s) { var v = s.data[i]; if (v !== null && v !== undefined) { y = Math.min(y, plot.y(v)); } });
                return { x: xAt(i), y: y };
            },
            highlight: function (i) {
                var on = i >= 0;
                cross.classList.toggle('is-on', on);
                if (on) { cross.setAttribute('x1', String(r1(xAt(i)))); cross.setAttribute('x2', String(r1(xAt(i)))); }
                dots.forEach(function (dot, k) {
                    var v = list[k].data[i];
                    var show = on && v !== null && v !== undefined;
                    dot.classList.toggle('is-on', show);
                    if (show) { dot.setAttribute('cx', String(r1(xAt(i)))); dot.setAttribute('cy', String(r1(plot.y(/** @type {number} */ (v))))); }
                });
            },
        };
    }

    /** @param {FluteVizInst} inst @param {FluteVizCtx} ctx @returns {FluteVizGeo} */
    function drawHbar(inst, ctx) {
        var cfg = inst.cfg;
        var s = /** @type {FluteVizShownSeries} */ (series(inst, ctx)[0] || { s: 0, data: [] });
        var n = countOf(inst);
        var W = inst.w;
        var row = inst.h / Math.max(1, n);
        var bar = Math.min(row - 8, 20);
        var hi = 0;
        s.data.forEach(function (v) { if (v !== null && v > hi) { hi = v; } });
        if (typeof cfg.max === 'number') { hi = Math.max(hi, cfg.max); }
        var values = s.data.map(function (v) { return v === null || v === undefined ? '—' : u.fmtValue(inst, v); });
        var valueW = 0;
        values.forEach(function (t) { valueW = Math.max(valueW, u.textWidth(t, 12)); });
        var labelW = Math.min(W * 0.38, 160);
        var x0 = labelW + 12;
        var trackW = Math.max(10, W - x0 - valueW - 12);
        var g = u.el('g', { class: 'flute-viz__bars' }, ctx.svg);
        /** @type {SVGElement[]} */
        var marks = [];
        for (var i = 0; i < n; i++) {
            var cy = i * row + row / 2;
            var label = u.el('text', { class: 'flute-viz__label', x: 0, y: r1(cy), 'dominant-baseline': 'middle' }, g);
            var text = u.fmtLabel(inst, cfg.labels[i] === undefined ? '' : cfg.labels[i], false);
            var maxChars = Math.floor(labelW / 6.6);
            label.textContent = text.length > maxChars ? text.slice(0, maxChars - 1) + '…' : text;
            u.el('rect', { class: 'flute-viz__track', x: x0, y: r1(cy - bar / 2), width: trackW, height: bar, rx: 4 }, g);
            var v = s.data[i];
            var w = v === null || v === undefined || !hi ? 0 : Math.max(2, (v / hi) * trackW);
            var node = u.el('path', {
                class: 'flute-viz__bar is-h' + (v === null || v === undefined ? ' is-null' : ''),
                d: barPath(x0, r1(cy - bar / 2), r1(w), bar, 4, 'right'),
                'data-s': Math.min(s.s, 3), 'data-tone': s.tone,
            }, g);
            node.style.setProperty('--i', String(i));
            var val = u.el('text', { class: 'flute-viz__value', x: r1(W), y: r1(cy), 'text-anchor': 'end', 'dominant-baseline': 'middle' }, g);
            val.textContent = values[i];
            marks.push(node);
        }
        return {
            count: n,
            hit: function (x, y) { return y < 0 || y > inst.h ? null : Math.max(0, Math.min(n - 1, Math.floor(y / row))); },
            anchor: function (i) {
                var v = s.data[i];
                return { x: x0 + (v && hi ? (v / hi) * trackW : 0), y: i * row + row / 2 - bar / 2 };
            },
            highlight: function (i) { marks.forEach(function (m, k) { m.classList.toggle('is-active', k === i); }); },
        };
    }

    FC.define('bar', drawBar);
    FC.define('line', drawLine);
    FC.define('area', drawLine);
    FC.define('hbar', drawHbar);
    FC.define('sparkline', function (/** @type {FluteVizInst} */ inst, /** @type {FluteVizCtx} */ ctx) {
        return inst.cfg.mode === 'bars' ? drawBar(inst, ctx) : drawLine(inst, ctx);
    });
})(window);
