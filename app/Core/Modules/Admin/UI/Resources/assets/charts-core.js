// @ts-check
/**
 * Chart kit core: config, instances, pointer and keyboard, legend filters, motion, live updates, auto-mount. Load after charts-format.js and charts-tip.js.
 * Markup: <div class="flute-viz" data-flute-chart='{json}'>; JS: FluteCharts.render(el, cfg), .update(el, cfg), .mount(root), .define(type, draw).
 */
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || global.FluteCharts || !global.FluteChartsFormat || !global.FluteChartsTip) {
        return;
    }

    var NS = 'http://www.w3.org/2000/svg';
    /** @type {Record<string, FluteVizDraw>} */
    var types = {};
    /** @type {FluteVizInst[]} Charts mounted before the chunk of their type was loaded. */
    var waiting = [];
    /** @type {Map<string, {values: FluteVizValue[][], at: number, inst: FluteVizInst}>} Last values per data-chart-key: a swapped-in chart tweens from them. */
    var memory = new Map();
    var uid = 0;
    var F = global.FluteChartsFormat;
    var Tip = global.FluteChartsTip;
    var l10n = F.l10n;
    var fmtValue = F.fmtValue;
    var fmtLabel = F.fmtLabel;

    /** Token duration in ms; 0 under reduced motion (the tokens are zeroed). @param {string} token */
    function dur(token) {
        var raw = getComputedStyle(doc.documentElement).getPropertyValue(token).trim();
        var n = parseFloat(raw);
        if (!n) { return 0; }
        return /ms$/.test(raw) ? n : n * 1000;
    }

    /** @type {FluteVizSvgFn} */
    function el(name, attrs, parent) {
        var node = /** @type {SVGElement} */ (doc.createElementNS(NS, name));
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                if (attrs[k] !== null && attrs[k] !== undefined) { node.setAttribute(k, String(attrs[k])); }
            });
        }
        if (parent) { parent.appendChild(node); }
        return node;
    }

    /** @type {FluteVizHtmlFn} */
    function html(tag, cls, text) {
        var node = doc.createElement(tag);
        if (cls) { node.className = cls; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    /** @param {unknown} v @returns {FluteVizValue} */
    function num(v) {
        if (v === null || v === undefined || v === '') { return null; }
        var n = Number(v);
        return isFinite(n) ? n : null;
    }

    /** @param {any} cfg the chart JSON as the server wrote it @returns {FluteVizCfg} */
    function normalize(cfg) {
        var series = cfg.series || [];
        if (series.length && (typeof series[0] !== 'object' || series[0] === null)) {
            series = [{ name: cfg.name || '', data: series }];
        }
        cfg.series = series.slice(0, 4).map(function (/** @type {any} */ s) {
            if (Array.isArray(s)) { s = { data: s }; }
            return { name: s.name || '', tone: s.tone || null, data: (s.data || []).map(num) };
        });
        cfg.labels = (cfg.labels || []).map(function (/** @type {string|number|null} */ l) { return l === null ? '' : l; });
        return cfg;
    }

    function valuesOf(/** @type {FluteVizCfg} */ cfg) {
        return cfg.series.map(function (s) { return s.data.slice(); });
    }

    function hasData(/** @type {FluteVizValue[][]} */ values) {
        return values.some(function (d) { return d.some(function (v) { return v !== null; }); });
    }

    /** @param {FluteVizInst & {geo: FluteVizGeo}} inst @param {number} i @returns {FluteVizTipInfo} */
    function tooltipInfo(inst, i) {
        var cfg = inst.cfg;
        var geo = inst.geo;
        if (geo.tip) { return geo.tip(i); }
        var rows = /** @type {FluteVizTipRow[]} */ ([]);
        cfg.series.forEach(function (s, si) {
            if (inst.hidden.has(si)) { return; }
            var v = inst.values[si] ? inst.values[si][i] : null;
            rows.push({
                s: si,
                tone: s.tone,
                gap: v === null,
                name: cfg.series.length > 1 ? s.name : (s.name || ''),
                value: fmtValue(inst, v === undefined ? null : v),
            });
        });
        var label = cfg.labels[i];
        return { head: label !== undefined ? fmtLabel(inst, label, true) : '', rows: rows };
    }

    function activate(/** @type {FluteVizInst} */ inst, /** @type {number|null} */ i, /** @type {boolean} */ fromKeys) {
        var geo = inst.geo;
        if (!geo || i === null || i < 0 || i >= geo.count) { return; }
        inst.active = i;
        inst.root.classList.add('has-active');
        geo.highlight(i);
        var info = tooltipInfo(/** @type {FluteVizInst & {geo: FluteVizGeo}} */ (inst), i);
        var at = geo.anchor(i);
        Tip.show(inst, Object.assign(info, { x: at.x, y: at.y }));
        if (fromKeys) {
            inst.live.textContent = (info.head ? info.head + ': ' : '') + info.rows.map(function (r) {
                return (r.name ? r.name + ' ' : '') + r.value;
            }).join(', ');
        }
    }

    function deactivate(/** @type {FluteVizInst} */ inst) {
        inst.root.classList.remove('has-active');
        if (inst.geo) { inst.geo.highlight(-1); }
        Tip.hide(inst);
    }

    function localPoint(/** @type {FluteVizInst} */ inst, /** @type {PointerEvent} */ e) {
        var box = inst.plot.getBoundingClientRect();
        return { x: e.clientX - box.left, y: e.clientY - box.top };
    }

    function bind(/** @type {FluteVizInst} */ inst) {
        var plot = inst.plot;
        plot.addEventListener('pointermove', function (e) {
            if (!inst.geo) { return; }
            var p = localPoint(inst, e);
            var i = inst.geo.hit(p.x, p.y);
            if (i === null) { deactivate(inst); return; }
            if (i !== inst.active || !inst.root.classList.contains('has-active')) { activate(inst, i, false); }
        });
        plot.addEventListener('pointerdown', function (e) {
            if (!inst.geo || e.pointerType === 'mouse') { return; }
            var p = localPoint(inst, e);
            activate(inst, inst.geo.hit(p.x, p.y), false);
        });
        plot.addEventListener('pointerleave', function (e) {
            if (e.pointerType === 'mouse' && doc.activeElement !== plot) { deactivate(inst); }
        });
        plot.addEventListener('focus', function () {
            if (!inst.geo || !inst.geo.count) { return; }
            activate(inst, inst.active >= 0 ? inst.active : lastWithData(inst), true);
        });
        plot.addEventListener('blur', function () { deactivate(inst); });
        plot.addEventListener('keydown', function (e) {
            if (!inst.geo || !inst.geo.count) { return; }
            var n = inst.geo.count;
            /** @type {number|null} */
            var i = inst.active < 0 ? 0 : inst.active;
            var next = null;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { next = Math.min(n - 1, i + 1); }
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { next = Math.max(0, i - 1); }
            else if (e.key === 'Home') { next = 0; }
            else if (e.key === 'End') { next = n - 1; }
            else if (e.key === 'Escape') { deactivate(inst); return; }
            if (next === null) { return; }
            e.preventDefault();
            activate(inst, next, true);
        });
    }

    function lastWithData(/** @type {FluteVizInst} */ inst) {
        var n = inst.geo ? inst.geo.count : 0;
        for (var i = n - 1; i >= 0; i--) {
            if (inst.values.some(function (d) { return d[i] !== null && d[i] !== undefined; })) { return i; }
        }
        return n - 1;
    }

    /** @param {HTMLElement & FluteVizRoot} root @param {any} cfg @returns {FluteVizInst} */
    function setup(root, cfg) {
        /** @type {FluteVizInst} */
        var inst = {
            id: ++uid,
            root: root,
            cfg: normalize(cfg),
            values: [],
            active: -1,
            hidden: new Set(),
            geo: null,
            plot: html('div', 'flute-viz__plot'),
            live: html('div', 'flute-viz__live'),
            legend: null,
            w: 0,
            h: 0,
        };
        // Markup saved after a paint (htmx history, a preserved or copied node) comes back without its instance.
        Array.prototype.forEach.call(root.querySelectorAll(':scope > .flute-viz__plot, :scope > .flute-viz__live, :scope > .flute-viz__legend'), function (old) { old.remove(); });
        root.classList.add('flute-viz');
        root.setAttribute('data-type', inst.cfg.type || 'bar');
        if (inst.cfg.type !== "sparkline" || inst.cfg.focusable) { inst.plot.tabIndex = 0; }
        inst.plot.setAttribute('role', 'img');
        inst.plot.setAttribute('aria-label', inst.cfg.label || l10n('chart_label', 'Chart'));
        inst.live.setAttribute('aria-live', 'polite');
        root.insertBefore(inst.plot, root.firstChild);
        root.appendChild(inst.live);
        bind(inst);
        observeSize(inst);
        return inst;
    }

    function draw(/** @type {FluteVizInst} */ inst, /** @type {FluteVizValue[][]} */ values) {
        inst.values = values;
        inst.w = inst.plot.clientWidth;
        inst.h = inst.plot.clientHeight;
        if (!inst.w) { return; }
        inst.fmt = inst.fmtCompact = null;
        var svg = el('svg', { width: inst.w, height: inst.h, viewBox: '0 0 ' + inst.w + ' ' + inst.h, 'aria-hidden': 'true', focusable: 'false' });
        var defs = el('defs', null, svg);
        var hatch = el('pattern', {
            id: 'fv-hatch-' + inst.id, class: 'flute-viz__hatch', width: 6, height: 6,
            patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)',
        }, defs);
        el('rect', { width: 2.5, height: 6 }, hatch);
        var shown = values.filter(function (d, si) { return !inst.hidden.has(si); });
        /** @type {FluteVizCtx} */
        var ctx = {
            svg: svg, el: el, html: html, hatch: 'url(#fv-hatch-' + inst.id + ')',
            empty: !hasData(shown),
            visible: function (si) { return !inst.hidden.has(si); },
            legendItems: null,
            legend: null,
            overlay: null,
        };
        var type = types[inst.cfg.type || ''];
        if (!type) {
            // The chunk of this type has not run yet: drawn again when it defines itself.
            if (waiting.indexOf(inst) < 0) { waiting.push(inst); }
            type = types.bar;
            if (!type) { return; }
        }
        inst.geo = type(inst, ctx) || null;
        inst.plot.replaceChildren(svg);
        if (ctx.empty && inst.cfg.type !== 'sparkline') {
            var empty = html('div', 'flute-viz__empty', inst.cfg.empty || l10n('chart_empty', ''));
            var fix = inst.cfg.emptyLink;
            if (fix) {
                var link = /** @type {HTMLAnchorElement} */ (html('a', 'flute-viz__empty-link', fix.label));
                link.href = fix.href;
                empty.replaceChildren(html('span', '', empty.textContent || ''), link);
            }
            inst.plot.appendChild(empty);
        }
        if (ctx.overlay && !ctx.empty) { inst.plot.appendChild(ctx.overlay); }
        legend(inst, ctx.legendItems);
        if (inst.wantEnter) { inst.wantEnter = false; enter(inst); }
        if (inst.active >= 0 && Tip.owner() === inst) { activate(inst, Math.min(inst.active, inst.geo ? inst.geo.count - 1 : 0), false); }
    }

    /** Legend chips toggle their series (or donut segment); the last visible one cannot be switched off. @param {FluteVizInst} inst @param {FluteVizLegendItem[]|null} items */
    function legend(inst, items) {
        var show = items && items.length > 1 && inst.cfg.legend !== false;
        if (!items || !show) {
            if (inst.legend) { inst.legend.remove(); inst.legend = null; }
            return;
        }
        if (!inst.legend) {
            inst.legend = html('div', 'flute-viz__legend');
            inst.legend.setAttribute('role', 'group');
            var card = inst.root.closest("[data-viz-card]");
            var slot = card && card.querySelector("[data-viz-legend]");
            if (slot) { slot.appendChild(inst.legend); } else { inst.root.insertBefore(inst.legend, inst.plot); }
        }
        var box = inst.legend;
        box.replaceChildren();
        items.forEach(function (item) {
            var chip = /** @type {HTMLButtonElement} */ (html('button', 'flute-viz__chip'));
            chip.type = 'button';
            var key = item.key === undefined ? item.s : item.key;
            var off = inst.hidden.has(key);
            chip.setAttribute('aria-pressed', off ? 'false' : 'true');
            var sw = html('span', 'flute-viz__sw');
            sw.setAttribute("data-s", String(item.s));
            if (item.tone) { sw.setAttribute('data-tone', item.tone); }
            chip.appendChild(sw);
            chip.appendChild(html('span', 'flute-viz__chip-name', item.name));
            if (item.value !== undefined) { chip.appendChild(html('span', 'flute-viz__chip-val', item.value)); }
            chip.addEventListener('click', function () {
                if (!off && items.length - inst.hidden.size <= 1) { return; }
                if (off) { inst.hidden.delete(key); } else { inst.hidden.add(key); }
                draw(inst, inst.values);
                var again = inst.legend && inst.legend.children[items.indexOf(item)];
                if (again) { /** @type {HTMLElement} */ (again).focus(); }
            });
            box.appendChild(chip);
        });
    }

    function enter(/** @type {FluteVizInst} */ inst) {
        var total = dur('--dur-5');
        if (!total) { return; }
        var n = Math.max(1, inst.geo ? inst.geo.count : 1);
        var stagger = Math.min(dur('--stagger') || 30, 240 / n);
        inst.root.style.setProperty('--viz-stagger', stagger.toFixed(1) + 'ms');
        inst.root.setAttribute('data-state', 'pre');
        whenVisible(inst.root, function () {
            global.requestAnimationFrame(function () {
                global.requestAnimationFrame(function () {
                    inst.root.setAttribute('data-state', 'in');
                    global.setTimeout(function () { inst.root.removeAttribute('data-state'); }, total * 2 + 400);
                });
            });
        });
    }

    function ease(/** @type {number} */ t) { return 1 - Math.pow(1 - t, 3); }

    function tween(/** @type {FluteVizInst} */ inst, /** @type {FluteVizValue[][]} */ from, /** @type {FluteVizValue[][]} */ to) {
        var ms = dur('--dur-4');
        var same = from.length === to.length && from.every(function (d, i) { return d.length === to[i].length; });
        if (!same) { crossfade(inst, to); return; }
        if (!ms) { draw(inst, to); return; }
        if (inst.raf) { global.cancelAnimationFrame(inst.raf); }
        var start = 0;
        /** @param {number} now */
        function frame(now) {
            if (!start) { start = now; }
            var k = ease(Math.min(1, (now - start) / ms));
            draw(inst, to.map(function (d, si) {
                return d.map(function (v, i) {
                    var a = from[si][i];
                    return v === null || a === null ? v : a + (v - a) * k;
                });
            }));
            if (k < 1) { inst.raf = global.requestAnimationFrame(frame); } else { inst.raf = 0; draw(inst, to); }
        }
        inst.raf = global.requestAnimationFrame(frame);
    }

    /** A different shape (24 hours to 7 days) cannot tween: fade the new one in. @param {FluteVizInst} inst @param {FluteVizValue[][]} to */
    function crossfade(inst, to) {
        inst.root.classList.add('is-swap');
        draw(inst, to);
        global.requestAnimationFrame(function () {
            global.requestAnimationFrame(function () { inst.root.classList.remove('is-swap'); });
        });
    }

    function remember(/** @type {FluteVizInst} */ inst) {
        var key = inst.root.getAttribute('data-chart-key');
        var now = Date.now();
        memory.forEach(function (seen, k) { if (now - seen.at > 60000) { memory.delete(k); } });
        if (key) { memory.set(key, { values: inst.values, at: now, inst: inst }); }
    }

    /** First paint animates in; a data-chart-key seen in the last minute (an htmx swap, a poll) tweens from the old numbers. @param {HTMLElement & FluteVizRoot} root @param {any} cfg */
    function render(root, cfg) {
        var inst = root.__fluteViz || (root.__fluteViz = setup(root, cfg));
        inst.cfg = normalize(cfg);
        var key = root.getAttribute('data-chart-key');
        var prev = key ? memory.get(key) : null;
        var target = valuesOf(inst.cfg);
        if (prev && prev.inst !== inst && Date.now() - prev.at < 60000 && !prev.inst.root.isConnected) {
            draw(inst, prev.values);
            tween(inst, prev.values, target);
        } else {
            inst.wantEnter = hasData(target);
            draw(inst, target);
        }
        remember(inst);
        countUp(root.closest('.flute-viz-card') || root);
        return inst;
    }

    function update(/** @type {HTMLElement & FluteVizRoot} */ root, /** @type {any} */ cfg) {
        var inst = root.__fluteViz;
        if (!inst) { return render(root, cfg); }
        var from = inst.values;
        inst.cfg = normalize(cfg);
        tween(inst, from, valuesOf(inst.cfg));
        remember(inst);
        return inst;
    }

    var ro = typeof ResizeObserver === 'function' ? new ResizeObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.target.isConnected) { ro && ro.unobserve(entry.target); return; }
            var inst = /** @type {any} */ (entry.target).__fluteVizInst;
            if (inst && Math.round(entry.contentRect.width) !== inst.w) { draw(inst, inst.values); }
        });
    }) : null;

    function observeSize(/** @type {FluteVizInst} */ inst) {
        inst.plot.__fluteVizInst = inst;
        if (ro) { ro.observe(inst.plot); }
    }

    var io = typeof IntersectionObserver === 'function' ? new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) { return; }
            io && io.unobserve(entry.target);
            var fns = /** @type {any} */ (entry.target).__fluteVizVisible || [];
            /** @type {any} */ (entry.target).__fluteVizVisible = [];
            fns.forEach(function (/** @type {() => void} */ fn) { fn(); });
        });
    }, { threshold: 0.15 }) : null;

    /** @param {Element & {__fluteVizVisible?: Array<() => void>}} node @param {() => void} fn */
    function whenVisible(node, fn) {
        if (!io) { fn(); return; }
        (node.__fluteVizVisible = node.__fluteVizVisible || []).push(fn);
        io.observe(node);
        if (global.Flute) { global.Flute.lifetime(node).addEventListener('abort', function () { io && io.unobserve(node); }); }
    }

    /** Live change of [data-flute-count]: tweens from data-flute-count-from. With no previous value it must just show, or counting from 0 reads as a flicker. @param {ParentNode} scope */
    function countUp(scope) {
        var nodes = scope.querySelectorAll ? scope.querySelectorAll('[data-flute-count][data-flute-count-from]:not([data-counted])') : [];
        Array.prototype.forEach.call(nodes, function (/** @type {Element} */ node) {
            node.setAttribute('data-counted', '');
            var to = Number(node.getAttribute('data-flute-count'));
            var ms = dur('--dur-4');
            var from0 = Number(node.getAttribute("data-flute-count-from"));
            if (!isFinite(to) || !isFinite(from0) || !ms || to === from0) { return; }
            var decimals = (String(node.getAttribute('data-flute-count')).split('.')[1] || '').length;
            var f = new Intl.NumberFormat(doc.documentElement.lang || undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
            var final = node.textContent;
            whenVisible(node, function () {
                var start = 0;
                /** @param {number} now */
                function frame(now) {
                    if (!start) { start = now; }
                    var k = ease(Math.min(1, (now - start) / ms));
                    node.textContent = k < 1 ? f.format(from0 + (to - from0) * k) : final;
                    if (k < 1) { global.requestAnimationFrame(frame); }
                }
                global.requestAnimationFrame(frame);
            });
        });
    }

    /** @type {Array<(root: ParentNode) => void>} Extra mount hooks (charts-spark.js): called with every mounted scope. */
    var mounters = [];
    var WATCH = "[data-flute-chart],[data-flute-count],[data-spark],[data-viz-num]";

    /** @param {ParentNode} [scope] */
    function mount(scope) {
        var root = scope || doc;
        var nodes = root.querySelectorAll ? root.querySelectorAll('[data-flute-chart]') : [];
        Array.prototype.forEach.call(nodes, function (/** @type {HTMLElement & FluteVizRoot} */ node) {
            if (node.__fluteViz) { return; }
            var cfg;
            try { cfg = JSON.parse(node.getAttribute('data-flute-chart') || '{}'); } catch (e) { return; }
            render(node, cfg);
        });
        countUp(root);
        mounters.forEach(function (fn) { fn(root); });
    }

    doc.addEventListener('pointerdown', function (e) {
        var owner = Tip.owner();
        if (owner && !owner.plot.contains(/** @type {Node} */ (e.target))) { deactivate(owner); }
    }, true);
    global.addEventListener('scroll', function () { var owner = Tip.owner(); if (owner) { deactivate(owner); } }, true);

    function start() {
        mount(doc);
        new MutationObserver(function (records) {
            for (var r = 0; r < records.length; r++) {
                var added = records[r].addedNodes;
                for (var i = 0; i < added.length; i++) {
                    var node = /** @type {Element} */ (added[i]);
                    if (node.nodeType !== 1) { continue; }
                    if (node.matches(WATCH) || node.querySelector(WATCH)) {
                        mount(node.parentNode || node);
                    }
                }
            }
        }).observe(doc.body, { childList: true, subtree: true });
    }

    global.FluteCharts = {
        define: function (/** @type {string} */ name, /** @type {FluteVizDraw} */ fn) {
            types[name] = fn;
            var again = waiting;
            waiting = [];
            again.forEach(function (inst) { if (inst.plot.isConnected) { draw(inst, inst.values); } });
        },
        render: render,
        update: update,
        mount: mount,
        onMount: function (/** @type {(root: ParentNode) => void} */ fn) { mounters.push(fn); },
        util: Object.assign({ el: el, html: html }, F),
    };

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', start);
    } else {
        global.setTimeout(start, 0);
    }
})(window);
