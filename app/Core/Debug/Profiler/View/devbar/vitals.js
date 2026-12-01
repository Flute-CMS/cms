// @ts-check
// Browser metrics of this document: TTFB, LCP, CLS and INP (the slowest
// interaction). Buffered observers, so starting at the end of <body> misses nothing.
(function () {
    /** @type {any} */
    var NS = window.__fluteDevbar;
    if (NS.vitals) return;
    var v = (NS.vitals = { ttfb: null, lcp: null, cls: 0, inp: null });

    try {
        var nav = /** @type {any} */ (performance.getEntriesByType('navigation')[0]);
        if (nav) v.ttfb = nav.responseStart;
    } catch (e) { /* no navigation timing */ }

    /** @param {string} type @param {(e: any) => void} fn @param {Object<string, any>} [extra] */
    function watch(type, fn, extra) {
        try {
            new PerformanceObserver(function (list) {
                list.getEntries().forEach(fn);
                NS.changed && NS.changed();
            }).observe(Object.assign({ type: type, buffered: true }, extra || {}));
        } catch (e) { /* unsupported entry type */ }
    }

    watch('largest-contentful-paint', function (e) { v.lcp = e.startTime; });
    watch('layout-shift', function (e) { if (!e.hadRecentInput) v.cls += e.value; });
    watch('event', function (e) {
        if (e.interactionId && (v.inp === null || e.duration > v.inp)) v.inp = e.duration;
    }, { durationThreshold: 16 });

    // Thresholds: [good up to, poor from].
    NS.THRESHOLDS = {
        server: [200, 600],
        ttfb: [800, 1800],
        lcp: [2500, 4000],
        inp: [200, 500],
        cls: [0.1, 0.25],
        sql: [20, 50],
        memory: [32, 96],
    };

    /** @param {string} key @param {number|null} value @returns {'good'|'needs_improvement'|'poor'|''} */
    NS.rate = function (key, value) {
        var th = NS.THRESHOLDS[key];
        if (value === null || value === undefined || !th) return '';
        return value <= th[0] ? 'good' : value < th[1] ? 'needs_improvement' : 'poor';
    };
})();
