// @ts-check
/** Openers of an empty dialog: groups of ready requests under the composer. A row puts its text into the field and sends nothing. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIStarters) {
        return;
    }

    var ROWS = 5;

    /**
     * @param {FluteAIStartersDeps} deps
     * @returns {FluteAIStartersApi}
     */
    function create(deps) {
        var host = deps.host;
        var bank = deps.bank;
        var labels = deps.labels;
        var active = '';
        var hadPage = false;

        /** @param {string} text */
        function row(text) {
            var btn = doc.createElement('button');
            btn.type = 'button';
            btn.setAttribute('data-ai-suggest', text);
            var span = doc.createElement('span');
            span.textContent = text;
            btn.appendChild(span);
            return btn;
        }

        /** @returns {{ key: string, rows: HTMLElement[] }[]} */
        function groups() {
            /** @type {{ key: string, rows: HTMLElement[] }[]} */
            var out = [];
            var page = deps.pageIdeas();
            if (page.length) {
                out.push({ key: 'page', rows: page.slice(0, ROWS).map(row) });
            }
            Array.prototype.forEach.call(bank.content.children, function (/** @type {Element} */ node) {
                var key = node.getAttribute('data-group') || 'ask';
                var group = out.filter(function (g) { return g.key === key; })[0];
                if (!group) {
                    group = { key: key, rows: [] };
                    out.push(group);
                }
                if (group.rows.length < ROWS) {
                    group.rows.push(/** @type {HTMLElement} */ (node.cloneNode(true)));
                }
            });
            return out;
        }

        function render() {
            while (host.firstChild) { host.removeChild(host.firstChild); }
            var all = groups();
            if (!all.length) { return; }
            var hasPage = all[0].key === 'page';
            // The page the panel sits next to changed: what can be asked about it comes first.
            if ((hasPage && !hadPage) || !all.some(function (g) { return g.key === active; })) {
                active = all[0].key;
            }
            hadPage = hasPage;

            if (all.length > 1) {
                var tabs = doc.createElement('div');
                tabs.className = 'flute-aip__starter-tabs';
                tabs.setAttribute('role', 'tablist');
                all.forEach(function (g) {
                    var tab = doc.createElement('button');
                    tab.type = 'button';
                    tab.className = 'flute-aip__starter-tab';
                    tab.setAttribute('role', 'tab');
                    tab.setAttribute('aria-selected', g.key === active ? 'true' : 'false');
                    tab.textContent = labels[g.key] || g.key;
                    tab.addEventListener('click', function () {
                        active = g.key;
                        render();
                    });
                    tabs.appendChild(tab);
                });
                host.appendChild(tabs);
            }

            var list = doc.createElement('div');
            list.className = 'flute-aip__starter-list';
            all.filter(function (g) { return g.key === active; })[0].rows.forEach(function (btn) {
                btn.className = 'flute-aip__tip-go';
                list.appendChild(btn);
            });
            host.appendChild(list);

            if (labels.hint) {
                var hint = doc.createElement('p');
                hint.className = 'flute-aip__starter-hint';
                hint.textContent = labels.hint;
                host.appendChild(hint);
            }
        }

        return { render: render };
    }

    global.FluteAIStarters = { create: create };
})(window);
