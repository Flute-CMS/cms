// @ts-check
/** Chart kit: lazy sparklines and stat strips. Sparks load near the viewport, batched into one GET; stat strips open their full chart in a dialog. */
(function (global) {
    'use strict';

    var doc = global.document;
    var FC = /** @type {NonNullable<Window['FluteCharts']>} */ (global.FluteCharts);
    if (!doc || !FC || global.FluteSparks) {
        return;
    }

    /** @type {Array<{el: HTMLElement, spec: FluteSparkSpec}>} */
    var queue = [];
    var timer = 0;

    function flush() {
        timer = 0;
        var batch = queue.splice(0, 100);
        if (!batch.length) { return; }
        var items = batch.map(function (b) { return { s: b.spec.s, p: b.spec.p, per: b.spec.per }; });
        fetch((batch[0].el.getAttribute('data-spark-url') || (global.Flute ? global.Flute.url('/admin/ui/sparks') : '/admin/ui/sparks')) + '?b=' + encodeURIComponent(JSON.stringify(items)), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        }).then(function (r) {
            if (!r.ok) { throw new Error('HTTP ' + r.status); }
            return r.json();
        }).then(function (/** @type {any} */ data) {
            batch.forEach(function (b, i) { paint(b.el, b.spec, (data.items || [])[i]); });
        }).catch(function () {
            batch.forEach(function (b) { b.el.classList.add('is-flat'); });
        });
        if (queue.length) { timer = global.setTimeout(flush, 0); }
    }

    /** @param {HTMLElement} el @param {FluteSparkSpec} spec @param {any} data one item of the sparks JSON */
    function paint(el, spec, data) {
        if (!data) { el.hidden = true; return; }
        var series = (data.series || []).slice(0, 1);
        var known = series.length && series[0].data.some(function (/** @type {unknown} */ v) { return v !== null && v !== undefined && v !== 0; });
        if (!known) { el.classList.add('is-flat'); return; }
        series[0].name = spec.label || series[0].name || '';
        FC.render(el, {
            type: 'sparkline',
            mode: spec.mode === 'bars' ? 'bars' : 'line',
            labels: data.labels || [],
            x: data.x || 'category',
            series: series,
            format: data.format,
            suffix: data.suffix,
            label: spec.label || '',
        });
    }

    var io = typeof IntersectionObserver === 'function' ? new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting || !io) { return; }
            io.unobserve(entry.target);
            enqueue(/** @type {HTMLElement} */ (entry.target));
        });
    }, { rootMargin: '200px 0px' }) : null;

    /** @param {HTMLElement} el */
    function enqueue(el) {
        var spec;
        try { spec = JSON.parse(el.getAttribute('data-spark') || '{}'); } catch (e) { return; }
        queue.push({ el: el, spec: spec });
        if (!timer) { timer = global.setTimeout(flush, 40); }
    }

    /** @param {ParentNode} root */
    function formatNumbers(root) {
        root.querySelectorAll('[data-viz-num]:not([data-viz-formatted])').forEach(function (node) {
            node.setAttribute('data-viz-formatted', '');
            var opts = {};
            try { opts = JSON.parse(node.getAttribute('data-viz-format') || '{}') || {}; } catch (e) { opts = {}; }
            try {
                node.textContent = new Intl.NumberFormat(doc.documentElement.lang || undefined, Object.assign({ maximumFractionDigits: 1 }, opts))
                    .format(Number(node.getAttribute('data-viz-num')));
            } catch (e) { /* keep the server text */ }
        });
    }

    FC.onMount(function (root) {
        if (!root.querySelectorAll) { return; }
        root.querySelectorAll('[data-spark]:not([data-spark-seen])').forEach(function (el) {
            el.setAttribute('data-spark-seen', '');
            if (!io) { enqueue(/** @type {HTMLElement} */ (el)); return; }
            io.observe(el);
            if (global.Flute) { global.Flute.lifetime(el).addEventListener('abort', function () { io && io.unobserve(el); }); }
        });
        formatNumbers(root);
    });

    doc.addEventListener('click', function (e) {
        var target = /** @type {Element} */ (e.target);
        if (!target.closest) { return; }
        var opener = target.closest('[data-viz-open]');
        if (opener) {
            var dialog = /** @type {HTMLDialogElement|null} */ (doc.getElementById(opener.getAttribute('data-viz-open') || ''));
            if (!dialog || typeof dialog.showModal !== 'function') { return; }
            dialog.showModal();
            var card = dialog.querySelector('[data-viz-card]');
            if (card && !card.hasAttribute('data-viz-loaded') && global.FluteChartCards) {
                card.setAttribute('data-viz-loaded', '');
                global.FluteChartCards.load(card);
            }
            return;
        }
        var dlg = target.closest('dialog.flute-viz-dialog');
        if (dlg && (target === dlg || target.closest('[data-viz-close]'))) {
            /** @type {HTMLDialogElement} */ (dlg).close();
        }
    });

    global.FluteSparks = { flush: flush };
})(window);
