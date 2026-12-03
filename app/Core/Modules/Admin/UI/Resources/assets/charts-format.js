// @ts-check
/** Chart kit formatting: numbers, dates and labels (Intl, page locale), nice y scales and x label density. Load before charts-core.js. */
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || global.FluteChartsFormat) {
        return;
    }

    var LABEL_STEPS = [1, 2, 3, 4, 5, 6, 7, 10, 12, 14, 15, 20, 24, 30, 50, 60, 100];

    /** @param {string} key @param {string} fallback @returns {string} */
    function l10n(key, fallback) {
        var src = /** @type {any} */ (global).FluteAdminL10n || {};
        return src[key] || fallback;
    }

    /** @param {FluteVizCfg} cfg @returns {string|undefined} */
    function localeOf(cfg) {
        return cfg.locale || doc.documentElement.lang || undefined;
    }

    /** Intl formatter from cfg.format (NumberFormat options), cached on the instance. @param {FluteVizInst} inst @param {boolean} compact @returns {Intl.NumberFormat} */
    function formatter(inst, compact) {
        /** @type {'fmt'|'fmtCompact'} */
        var key = compact ? 'fmtCompact' : 'fmt';
        if (!inst[key]) {
            var opts = Object.assign({ maximumFractionDigits: 1 }, inst.cfg.format || {});
            if (compact) { opts.notation = 'compact'; opts.maximumFractionDigits = 1; delete opts.minimumFractionDigits; }
            try {
                inst[key] = new Intl.NumberFormat(localeOf(inst.cfg), opts);
            } catch (e) {
                inst[key] = new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 });
            }
        }
        return /** @type {Intl.NumberFormat} */ (inst[key]);
    }

    /** @param {FluteVizInst} inst @param {FluteVizValue} v */
    function fmtValue(inst, v) {
        if (v === null) { return inst.cfg.noData || l10n('chart_no_data', '—'); }
        return formatter(inst, false).format(v) + (inst.cfg.suffix ? ' ' + inst.cfg.suffix : '');
    }

    /** @param {FluteVizInst} inst @param {number} v */
    function fmtTick(inst, v) {
        return Math.abs(v) >= 10000 ? formatter(inst, true).format(v) : formatter(inst, false).format(v);
    }

    /** Category label by cfg.x: category, date / week (YYYY-MM-DD), month (YYYY-MM), hour (0..23 or "YYYY-MM-DDTHH:MM"). Labels are wall-clock values already in the app timezone: formatted as UTC so they never shift with the viewer's clock. */
    /** @param {FluteVizInst} inst @param {string|number} label @param {boolean} long */
    function fmtLabel(inst, label, long) {
        var cfg = inst.cfg;
        var x = cfg.x || 'category';
        var loc = localeOf(cfg);
        var s = String(label);
        try {
            if (x === 'date' || x === 'week' || x === 'month') {
                if (/^\d{4}-\d{2}$/.test(s)) { s += '-01'; }
                var d = new Date(s.slice(0, 10) + 'T00:00:00Z');
                if (isNaN(d.getTime())) { return s; }
                var short = new Intl.DateTimeFormat(loc, { day: 'numeric', month: 'short', timeZone: 'UTC' });
                if (x === 'month') {
                    return new Intl.DateTimeFormat(loc, long ? { month: 'long', year: 'numeric', timeZone: 'UTC' } : { month: 'short', timeZone: 'UTC' }).format(d);
                }
                if (x === 'week') {
                    return long ? short.format(d) + ' – ' + short.format(new Date(d.getTime() + 6 * 864e5)) : short.format(d);
                }
                return long
                    ? new Intl.DateTimeFormat(loc, { weekday: 'short', day: 'numeric', month: 'long', timeZone: 'UTC' }).format(d)
                    : short.format(d);
            }
            if (x === 'hour') {
                var at = /^\d{4}-\d{2}-\d{2}T\d{2}/.test(s)
                    ? new Date(s.slice(0, 13) + ':00:00Z')
                    : new Date(Date.UTC(2000, 0, 1, parseInt(s, 10)));
                if (isNaN(at.getTime())) { return s; }
                var f = new Intl.DateTimeFormat(loc, { hour: '2-digit', minute: '2-digit', timeZone: 'UTC' });
                if (!long) { return f.format(at); }
                var range = f.format(at) + '–' + f.format(new Date(at.getTime() + 36e5));
                return s.length > 5
                    ? new Intl.DateTimeFormat(loc, { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(at) + ', ' + range
                    : range;
            }
        } catch (e) { /* malformed label: shown raw */ }
        return s;
    }

    /** "Nice" linear scale: ticks on 1/2/2.5/5 x 10^n, integer steps for integer data. */
    /** @param {number} min @param {number} max @param {number} count @param {boolean} integer @returns {FluteVizScale} */
    function scale(min, max, count, integer) {
        if (max <= min) { max = min + 1; }
        var raw = (max - min) / Math.max(1, count);
        var p = Math.pow(10, Math.floor(Math.log10(raw)));
        var r = raw / p;
        var step = (r <= 1 ? 1 : r <= 2 ? 2 : r <= 2.5 ? 2.5 : r <= 5 ? 5 : 10) * p;
        if (integer) { step = Math.max(1, Math.ceil(step)); }
        var lo = Math.floor(min / step) * step;
        var hi = Math.ceil(max / step) * step;
        /** @type {number[]} */
        var ticks = [];
        for (var t = lo; t <= hi + step / 2; t += step) { ticks.push(Math.round(t * 1e6) / 1e6); }
        return { lo: lo, hi: hi, ticks: ticks };
    }

    /** Show every k-th category label so labels never collide (max ~7). */
    /** @param {number} n @param {number} slot @param {number} widest @param {number} plotW */
    function labelStep(n, slot, widest, plotW) {
        var need = Math.max(widest + 12, plotW / 7);
        for (var i = 0; i < LABEL_STEPS.length; i++) {
            if (LABEL_STEPS[i] * slot >= need) { return LABEL_STEPS[i]; }
        }
        return Math.max(1, Math.ceil(need / slot));
    }

    /** Approximate px width of 11px UI text (the SVG is built detached, so no measuring). */
    /** @param {string|number} text @param {number} [size] */
    function textWidth(text, size) {
        return String(text).length * (size || 11) * 0.62;
    }

    global.FluteChartsFormat = {
        l10n: l10n, localeOf: localeOf, fmtValue: fmtValue, fmtTick: fmtTick, fmtLabel: fmtLabel,
        scale: scale, labelStep: labelStep, textWidth: textWidth,
    };
})(window);
