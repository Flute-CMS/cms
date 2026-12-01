// @ts-check
/** Flute AI chart body of a widget card, drawn by the admin chart kit (window.FluteCharts). */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAICharts) {
        return;
    }

    /** @typedef {{ chart?: string, title?: string, labels?: string[], series?: Array<{ name?: string, data: Array<number | null> }> }} FluteAIChartSpec */

    /** @type {Record<string, string>} */
    var TYPES = { bar: 'bar', line: 'line', area: 'area', donut: 'donut' };

    /** @param {{ T: FluteAIL10nTable, clear: (el: Node) => void }} deps */
    function create(deps) {
        var T = deps.T;

        /** @param {FluteAIChartSpec} w */
        function config(w) {
            var type = TYPES[w.chart || ''] || 'bar';
            return {
                type: type,
                labels: w.labels || [],
                series: (w.series || []).map(function (s) { return { name: s.name || '', data: s.data || [] }; }),
                label: w.title || '',
            };
        }

        /** Chart body; with enough categories a filter box narrows them and the chart crossfades to the subset. @param {FluteAIChartSpec} w @param {Element} [card] */
        function chartHolder(w, card) {
            var holder = doc.createElement('div');
            holder.className = 'flute-ai-widget-charthold';
            var host = doc.createElement('div');
            host.className = 'flute-ai-widget-chart';
            var viz = doc.createElement('div');
            viz.style.setProperty('--viz-h', w.chart === 'donut' ? '200px' : '220px');
            host.appendChild(viz);
            holder.appendChild(host);

            const FC = global.FluteCharts;
            if (!FC) {
                host.classList.add('is-fallback');
                host.textContent = (w.labels || []).map(function (l, i) {
                    return l + ': ' + ((w.series && w.series[0] && w.series[0].data[i]) || 0);
                }).join(' · ');
                return holder;
            }
            FC.render(viz, config(w));
            if (w.chart !== 'donut' && (w.labels || []).length > 1) { holder.appendChild(dataFold(w)); }

            var head = card && card.querySelector('.flute-ai-widget-head');
            if (head && (w.labels || []).length > 6) {
                var filter = doc.createElement('input');
                filter.type = 'search';
                filter.className = 'flute-ai-widget-filter';
                filter.placeholder = T.widgetFilter || '';
                filter.addEventListener('input', function () {
                    FC.update(viz, config(chartSubset(w, filter.value.trim().toLowerCase())));
                });
                head.appendChild(filter);
            }

            return holder;
        }

        /** The numbers behind the chart, folded under it: a report is read both ways. @param {FluteAIChartSpec} w */
        function dataFold(w) {
            var fold = doc.createElement('details');
            fold.className = 'flute-ai-widget-data';
            var sum = doc.createElement('summary');
            sum.textContent = (T.refs && T.refs.table) || 'Table';
            fold.appendChild(sum);
            var wrap = doc.createElement('div');
            wrap.className = 'flute-ai-widget-scroll';
            var table = doc.createElement('table');
            var series = w.series || [];
            var head = doc.createElement('tr');
            [''].concat(series.map(function (s) { return s.name || ''; })).forEach(function (text, i) {
                var th = doc.createElement('th');
                th.textContent = text;
                if (i) { th.className = 'is-right'; }
                head.appendChild(th);
            });
            var thead = doc.createElement('thead');
            thead.appendChild(head);
            var tbody = doc.createElement('tbody');
            (w.labels || []).forEach(function (label, r) {
                var tr = doc.createElement('tr');
                var th = doc.createElement('td');
                th.textContent = label;
                tr.appendChild(th);
                series.forEach(function (s) {
                    var td = doc.createElement('td');
                    td.className = 'is-right';
                    var v = s.data ? s.data[r] : null;
                    td.textContent = v == null ? '—' : Number(v).toLocaleString();
                    tr.appendChild(td);
                });
                tbody.appendChild(tr);
            });
            table.appendChild(thead);
            table.appendChild(tbody);
            wrap.appendChild(table);
            fold.appendChild(wrap);
            return fold;
        }

        /** Categories whose label matches; no match keeps the whole chart. @param {FluteAIChartSpec} w @param {string} needle @returns {FluteAIChartSpec} */
        function chartSubset(w, needle) {
            if (!needle) { return w; }
            /** @type {number[]} */
            var keep = [];
            var labels = w.labels || [];
            labels.forEach(function (label, i) {
                if (String(label).toLowerCase().indexOf(needle) >= 0) { keep.push(i); }
            });
            if (!keep.length || keep.length === labels.length) { return w; }
            return {
                chart: w.chart,
                title: w.title,
                labels: keep.map(function (i) { return labels[i]; }),
                series: (w.series || []).map(function (s) {
                    return { name: s.name, data: keep.map(function (i) { return s.data[i]; }) };
                }),
            };
        }

        return {
            chartHolder: chartHolder,
        };
    }

    global.FluteAICharts = { create: create };
})(window);
