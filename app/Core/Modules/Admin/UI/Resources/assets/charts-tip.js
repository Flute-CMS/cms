// @ts-check
/** Chart kit tooltip: the one tooltip, on body so no card clips it. Load before charts-core.js. */
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc || global.FluteChartsTip) {
        return;
    }

    /** @type {HTMLElement|null} */
    var tip = null;
    /** @type {FluteVizInst|null} */
    var owner = null;

    /** @param {string} tag @param {string} cls @param {string} [text] */
    function part(tag, cls, text) {
        var node = doc.createElement(tag);
        node.className = cls;
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    /**
     * @param {FluteVizInst} inst chart instance (its .plot anchors the position)
     * @param {FluteVizTipInfo & FluteVizPoint} info
     */
    function show(inst, info) {
        if (!tip) {
            tip = part('div', 'flute-viz-tip');
            tip.setAttribute('aria-hidden', 'true');
            // Top layer, so a chart inside a modal <dialog> is not covered by it.
            if ('popover' in tip) { tip.setAttribute('popover', 'manual'); }
            doc.body.appendChild(tip);
        }
        var t = tip;
        var wasOpen = t.classList.contains('is-open') && owner === inst;
        if (!wasOpen && t.hasAttribute('popover')) {
            // Re-open to move above any dialog opened since it was last shown.
            if (t.matches(':popover-open')) { t.hidePopover(); }
            t.showPopover();
        }
        t.replaceChildren();
        if (info.head) { t.appendChild(part('div', 'flute-viz-tip__head', info.head)); }
        info.rows.forEach(function (row) {
            var line = part('div', 'flute-viz-tip__row');
            var sw = part('span', 'flute-viz-tip__sw');
            sw.setAttribute('data-s', String(row.s));
            if (row.tone) { sw.setAttribute('data-tone', row.tone); }
            if (row.gap) { sw.classList.add('is-gap'); }
            line.appendChild(sw);
            if (row.name) { line.appendChild(part('span', 'flute-viz-tip__name', row.name)); }
            line.appendChild(part('span', 'flute-viz-tip__val', row.value));
            t.appendChild(line);
        });
        var box = inst.plot.getBoundingClientRect();
        var ax = box.left + info.x;
        var ay = box.top + info.y;
        t.classList.toggle('is-instant', wasOpen);
        t.classList.add('is-open');
        var w = t.offsetWidth;
        var h = t.offsetHeight;
        var left = Math.min(Math.max(8, ax - w / 2), global.innerWidth - w - 8);
        var below = ay - h - 12 < 8;
        t.style.left = Math.round(left) + 'px';
        t.style.top = Math.round(below ? ay + 14 : ay - h - 12) + 'px';
        t.classList.toggle('is-below', below);
        owner = inst;
    }

    /** @param {FluteVizInst|null} [inst] */
    function hide(inst) {
        if (tip && (!inst || owner === inst)) {
            tip.classList.remove('is-open', 'is-instant');
            owner = null;
        }
    }

    global.FluteChartsTip = { show: show, hide: hide, owner: function () { return owner; } };
})(window);
