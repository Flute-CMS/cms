// @ts-check
// Shadow-DOM host on <html>, outside <body>, so body swaps keep the dock.
// Drag the mark to any corner (remembered); Alt+Shift+D toggles the menu.
(function () {
    /** @type {any} */
    var NS = window.__fluteDevbar;
    var CORNER = 'flute-devbar-corner';
    var HIDDEN = 'flute-devbar-hidden';

    /** @param {any} boot */
    NS.mount = function (boot) {
        NS.base = boot.base;
        NS.strings = boot.strings || {};
        NS.locale = boot.locale || 'en';
        NS.markSvg = boot.mark || '';
        if (!NS.host || !NS.host.isConnected) {
            var host = document.getElementById('flute-devbar') || document.createElement('flute-devbar');
            host.id = 'flute-devbar';
            document.documentElement.appendChild(host);
            NS.host = host;
            NS.root = host.shadowRoot || host.attachShadow({ mode: 'open' });
            NS.root.replaceChildren();
            var style = NS.el('style');
            style.textContent = boot.css;
            NS.dock = NS.el('div', 'dock');
            NS.pill = NS.el('button', 'mark');
            NS.pill.type = 'button';
            NS.pill.setAttribute('aria-haspopup', 'menu');
            NS.pill.setAttribute('aria-expanded', 'false');
            NS.issuesPill = NS.el('div', 'issues-pill');
            NS.dock.append(NS.pill, NS.issuesPill);
            NS.root.append(style, NS.dock);
            wire(NS.pill);
            NS.listeners.push(NS.renderPill);
        }
        NS.pill.title = boot.title + ' · Alt+Shift+D';
        NS.corner(NS.read(localStorage, CORNER) || 'br');
        NS.dock.hidden = NS.read(sessionStorage, HIDDEN) === '1';
        if (window.__fluteHr && !NS.hr) NS.hr = { paused: window.__fluteHr.isPaused() };
        NS.renderPill();
    };

    NS.renderPill = function () {
        var p = NS.page;
        if (!p || !NS.pill) return;
        var totals = NS.totals();
        var hr = NS.hr || {};
        var logo = NS.el('span', 'logo');
        logo.innerHTML = NS.markSvg; // trusted: the server's own icon set
        var dot = NS.el('span', 'dot');
        dot.setAttribute('data-level', totals.count ? totals.level : p.l === 'error' ? 'error' : p.l === 'warn' ? 'warn' : 'ok');
        // Soft pulse only while live reload is rebuilding the page.
        if (hr.msg && hr.kind && hr.kind !== 'err') dot.classList.add('pulse');
        logo.append(dot);
        var text = NS.el('span', 'ms', hr.msg || NS.ms(p.ms));
        if (hr.msg && hr.kind === 'err') text.classList.add('error');
        NS.pill.replaceChildren(logo, text);
        if (hr.paused && !hr.msg) {
            var pause = NS.el('span', 'hr');
            pause.append(NS.el('i'), NS.el('i'));
            pause.title = NS.t('hr_paused');
            NS.pill.append(pause);
        }
        NS.pill.setAttribute('aria-label', NS.t('open_menu') + ': ' + p.m + ' ' + p.u + ', ' + NS.ms(p.ms)
            + (hr.paused ? ', ' + NS.t('hr_paused') : ''));

        var show = totals.count > 0 && NS.dismissed !== p.t + ':' + totals.count;
        var wasShown = !NS.issuesPill.hidden;
        var before = NS.lastCount;
        NS.lastCount = show ? totals.count : 0;
        NS.issuesPill.hidden = !show;
        if (!show) return;
        if (!wasShown) NS.replay(NS.issuesPill, 'enter');
        NS.issuesPill.setAttribute('data-level', totals.level);
        var open = NS.el('button', 'issues-open');
        open.type = 'button';
        open.setAttribute('aria-haspopup', 'dialog');
        // The count ticks up in place when a background request adds issues.
        var label = NS.plural('issues', totals.count);
        var at = label.indexOf(String(totals.count));
        var n = NS.el('span', 'n' + (wasShown && before !== totals.count ? ' tick' : ''), String(totals.count));
        var words = NS.el('span');
        if (at < 0) words.append(label);
        else words.append(label.slice(0, at), n, label.slice(at + String(totals.count).length));
        open.append(NS.el('span', 'dot'), words);
        open.addEventListener('click', function () { NS.openIssues(0); });
        var x = NS.el('button', 'issues-x', '×');
        x.type = 'button';
        x.title = NS.t('dismiss');
        x.setAttribute('aria-label', NS.t('dismiss'));
        x.addEventListener('click', function () {
            NS.dismissed = p.t + ':' + totals.count;
            NS.renderPill();
            NS.pill.focus();
        });
        NS.issuesPill.replaceChildren(open, x);
    };

    /** @param {string} corner */
    NS.corner = function (corner) {
        if (!/^[tb][lr]$/.test(corner)) corner = 'br';
        NS.cornerName = corner;
        NS.dock.setAttribute('data-corner', corner);
        if (NS.menu) NS.menu.setAttribute('data-corner', corner);
    };

    /** @param {boolean} hidden */
    NS.hide = function (hidden) {
        NS.write(sessionStorage, HIDDEN, hidden ? '1' : null);
        NS.dock.hidden = hidden;
        if (hidden && NS.closeMenu) NS.closeMenu(false);
    };

    /** @param {DOMRect} from */
    function snap(from) {
        if (NS.reduced()) return;
        var to = NS.dock.getBoundingClientRect();
        var d = NS.dock;
        d.style.transform = 'translate(' + (from.left - to.left) + 'px,' + (from.top - to.top) + 'px)';
        void d.offsetWidth;
        d.classList.add('snap');
        d.style.transform = '';
        d.addEventListener('transitionend', function done() {
            d.classList.remove('snap');
            d.removeAttribute('style');
            d.removeEventListener('transitionend', done);
        });
    }

    /** @param {HTMLButtonElement} pill */
    function wire(pill) {
        /** @type {{x:number,y:number,dx:number,dy:number,moved:boolean}|null} */
        var drag = null;
        var justDragged = false;
        pill.addEventListener('pointerdown', function (e) {
            if (e.button !== 0) return;
            var r = NS.dock.getBoundingClientRect();
            drag = { x: e.clientX, y: e.clientY, dx: e.clientX - r.left, dy: e.clientY - r.top, moved: false };
            pill.setPointerCapture(e.pointerId);
        });
        pill.addEventListener('pointermove', function (e) {
            if (!drag) return;
            if (!drag.moved && Math.hypot(e.clientX - drag.x, e.clientY - drag.y) < 5) return;
            drag.moved = true;
            NS.dock.classList.add('is-dragging');
            var s = NS.dock.style;
            s.left = Math.max(0, Math.min(innerWidth - NS.dock.offsetWidth, e.clientX - drag.dx)) + 'px';
            s.top = Math.max(0, Math.min(innerHeight - NS.dock.offsetHeight, e.clientY - drag.dy)) + 'px';
            s.right = s.bottom = 'auto';
        });
        pill.addEventListener('pointerup', function (e) {
            if (!drag) return;
            var moved = drag.moved;
            drag = null;
            if (!moved) return;
            justDragged = true;
            NS.dock.classList.remove('is-dragging');
            var from = NS.dock.getBoundingClientRect();
            NS.dock.removeAttribute('style');
            var corner = (e.clientY < innerHeight / 2 ? 't' : 'b') + (e.clientX < innerWidth / 2 ? 'l' : 'r');
            NS.write(localStorage, CORNER, corner);
            NS.corner(corner);
            snap(from);
        });
        pill.addEventListener('click', function () {
            if (justDragged) {
                justDragged = false;
                return;
            }
            NS.toggleMenu();
        });
    }

    // Live reload reports through `flute:hr`; progress and errors replace the time briefly.
    if (!NS.hrWired) {
        NS.hrWired = true;
        /** @type {number|undefined} */
        var hrTimer;
        document.addEventListener('flute:hr', function (ev) {
            var d = /** @type {CustomEvent} */ (ev).detail || {};
            clearTimeout(hrTimer);
            var known = { 'rebuilding…': 'hr_rebuilding', replaced: 'hr_replaced', 'styles updated': 'hr_styles', 'compiling styles…': 'hr_compiling', 'reloading…': 'hr_reloading' };
            var key = /** @type {any} */ (known)[d.msg];
            NS.hr = { paused: !!d.paused, kind: d.kind, msg: d.kind ? (key ? NS.t(key) : d.msg) : '' };
            if (d.kind && !d.sticky) {
                hrTimer = window.setTimeout(function () { NS.hr.msg = ''; NS.changed(); }, 1700);
            }
            NS.changed();
        });
        document.addEventListener('keydown', function (e) {
            if (!NS.pill) return;
            if (e.altKey && e.shiftKey && e.code === 'KeyD') {
                e.preventDefault();
                if (NS.dock.hidden) NS.hide(false);
                NS.toggleMenu();
            } else if (e.key === 'Escape') {
                if (NS.overlayOpen && NS.overlayOpen()) NS.closeIssues();
                else if (NS.menuOpen && NS.menuOpen()) NS.closeMenu(true);
            }
        });
    }
})();
