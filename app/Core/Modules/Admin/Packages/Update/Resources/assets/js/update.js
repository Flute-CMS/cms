// @ts-check
/**
 * Update center, delegated so one load survives htmx swaps. While an update runs, the hero is polled and the panel reloads once it ends.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var root = doc.documentElement;
    if (root.hasAttribute('data-update-js')) {
        return;
    }
    root.setAttribute('data-update-js', '');

    var HERO = 'update-hero';
    var PANEL = 'update-panel';
    /** @type {Map<Element, {destroy: () => void}>} */
    var shaders = new Map();
    var timer = 0;
    var tries = 0;
    var lost = 0;

    function hero() {
        return doc.querySelector('[data-update-hero]');
    }

    function mountShaders() {
        shaders.forEach(function (handle, el) {
            if (!el.isConnected) {
                handle.destroy();
                shaders.delete(el);
            }
        });
        var FS = /** @type {any} */ (global).FluteShader;
        if (!FS) {
            // shell-aura.js may load after this script on a full page load.
            if (doc.querySelector('[data-update-shade]') && tries++ < 20) {
                global.setTimeout(mountShaders, 250);
            }
            return;
        }
        doc.querySelectorAll('[data-update-shade]').forEach(function (el) {
            if (!shaders.has(el)) {
                shaders.set(el, FS.mount(el, { preset: 'warp', vars: '--uph', speed: 0.04 }));
            }
        });
    }

    /** @param {Element} node */
    function progressOf(node) {
        var fill = node.querySelector('.up-bar__fill');
        return fill ? /** @type {HTMLElement} */ (fill).style.getPropertyValue('--up-progress') : '';
    }

    function schedule() {
        global.clearTimeout(timer);
        var node = hero();
        var every = node ? parseInt(node.getAttribute('data-update-poll') || '', 10) : NaN;
        if (!node || isNaN(every)) {
            return;
        }
        timer = global.setTimeout(poll, Math.max(1000, every));
    }

    function poll() {
        var node = hero();
        if (!node) {
            return;
        }
        // Each poll brings the next part of a download, so that one goes on in a background tab too.
        if (doc.hidden && node.getAttribute('data-state') !== 'download') {
            schedule();
            return;
        }
        var url = new global.URL(global.location.href);
        url.hash = '';
        url.searchParams.set('_fragment', HERO);
        global
            .fetch(url.toString(), {
                credentials: 'same-origin',
                // A server that puts a lifetime on every answer (`expires max`) would have each poll read from the browser's cache.
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout(90000),
            })
            .then(function (r) {
                return r.ok ? r.text() : Promise.reject(r.status);
            })
            .then(function (html) {
                lost = 0;
                var live = hero();
                if (!live) {
                    return;
                }
                var tpl = doc.createElement('template');
                tpl.innerHTML = String(html).trim();
                var next = tpl.content.querySelector('[data-update-hero]');
                var body = next && next.querySelector('.up-hero__body');
                var oldBody = live.querySelector('.up-hero__body');
                if (!next || !body || !oldBody || live.getAttribute('data-state') !== next.getAttribute('data-state')
                    || live.getAttribute('data-update-package-status') !== next.getAttribute('data-update-package-status')) {
                    reloadPanel();
                    return;
                }
                var from = progressOf(live);
                oldBody.replaceWith(body);
                var fill = /** @type {HTMLElement | null} */ (body.querySelector('.up-bar__fill'));
                if (fill && from) {
                    var to = fill.style.getPropertyValue('--up-progress');
                    fill.style.setProperty('--up-progress', from);
                    void fill.offsetWidth;
                    fill.style.setProperty('--up-progress', to);
                }
                if (next.hasAttribute('data-update-poll')) {
                    live.setAttribute('data-update-poll', next.getAttribute('data-update-poll') || '');
                    schedule();
                } else {
                    reloadPanel();
                }
            })
            .catch(function (reason) {
                lost++;
                var note = /** @type {HTMLElement | null} */ (doc.querySelector('[data-update-lost]'));
                if (note && lost > 2) {
                    note.textContent = String(note.textContent).replace(/ \(\d+\)$/, '')
                        + (typeof reason === 'number' ? ' (' + reason + ')' : '');
                    note.hidden = false;
                }
                schedule();
            });
    }

    function reloadPanel() {
        var tables = /** @type {FlutePkgAdminTables|undefined} */ (global.FluteAdminTables);
        if (tables && typeof tables.reloadComponent === 'function') {
            tables.reloadComponent(PANEL);
        } else {
            global.location.reload();
        }
    }

    // "Check again": flip to "checking" only if the check is still running
    // after --delay-busy; flip back when the button settles without a reload.
    doc.addEventListener('click', function (e) {
        const btn = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('[data-update-check]');
        const node = btn && btn.closest('[data-update-hero]');
        if (!btn || !node) {
            return;
        }
        const idle = /** @type {HTMLElement | null} */ (node.querySelector('.up-hero__idle'));
        const busy = /** @type {HTMLElement | null} */ (node.querySelector('.up-hero__busy'));
        if (!idle || !busy) {
            return;
        }
        var delay = parseFloat(global.getComputedStyle(root).getPropertyValue('--delay-busy')) || 300;
        var shown = false;
        var wait = global.setTimeout(function () {
            if (node.isConnected) {
                shown = true;
                idle.hidden = true;
                busy.hidden = false;
            }
        }, delay);
        var watch = new MutationObserver(function () {
            if (btn.getAttribute('aria-busy') === 'true') {
                return;
            }
            watch.disconnect();
            global.clearTimeout(wait);
            if (shown && node.isConnected) {
                idle.hidden = false;
                busy.hidden = true;
            }
        });
        watch.observe(btn, { attributes: true, attributeFilter: ['aria-busy'] });
    });

    var STUCK_POLL = 30000;
    var turnTimer = 0;
    var driving = false;
    var misses = 0;

    /** @param {Element} node */
    function runnerLabels(node) {
        var el = node.querySelector('[data-update-labels]');
        try {
            return el ? JSON.parse(el.textContent || '{}') : {};
        } catch (e) {
            return {};
        }
    }

    /** @param {string} text @param {Record<string, string|number>} values */
    function fill(text, values) {
        return String(text || '').replace(/:(\w+)/g, function (m, key) {
            return key in values ? String(values[key]) : m;
        });
    }

    /** @param {Element} node @param {string} key @param {string} text */
    function setText(node, key, text) {
        var el = node.querySelector('[data-r="' + key + '"]');
        if (el) {
            el.textContent = text;
        }
    }

    /** @param {Element} node @param {any} s FluteUpdateRunner::status() */
    function renderRunner(node, s) {
        var l = runnerLabels(node);
        var total = Number(s.total) || 0;
        var done = Number(s.done) || 0;
        var rollback = s.phase === 'rollback';
        var stuck = s.phase === 'stuck';
        // Rollback and stuck sit outside the step list: the runner reports no position for them.
        var counted = s.done !== null && s.done !== undefined && total > 0;
        node.setAttribute('data-phase', String(s.phase));
        setText(node, 'route', s.from ? s.from + ' → ' + (s.to || '') : s.to || '');
        setText(node, 'title', stuck ? l.stuck : rollback ? l.rollback : fill(l.title, { version: s.to || '' }));
        setText(node, 'step', stuck ? l.stuck_text : rollback ? '' : (l.steps || {})[s.step] || '');
        setText(node, 'count', counted ? fill(l.step_of, { n: Math.min(done + 1, total), total: total }) : '');
        var eta = Number(s.eta) || 0;
        setText(
            node,
            'eta',
            eta > 0 ? fill(l.eta, { time: eta < 60 ? fill(l.seconds, { n: eta }) : fill(l.minutes, { n: Math.ceil(eta / 60) }) }) : ''
        );
        var bar = node.querySelector('.up-bar');
        var barFill = /** @type {HTMLElement | null} */ (node.querySelector('.up-bar__fill'));
        var percent = total > 0 ? Math.round((done / total) * 100) : 0;
        if (stuck) {
            setText(node, 'note', '');
        }
        var retry = /** @type {HTMLElement | null} */ (node.querySelector('[data-r="retry"]'));
        if (retry) {
            retry.hidden = !stuck;
            /** @type {HTMLButtonElement} */ (retry.querySelector('button')).disabled = !stuck;
        }
        if (bar && barFill) {
            /** @type {HTMLElement} */ (bar).hidden = !counted;
            bar.setAttribute('aria-valuenow', String(percent));
            barFill.style.setProperty('--up-progress', String(percent / 100));
        }
        var cancel = /** @type {HTMLElement | null} */ (node.querySelector('[data-r="cancel"]'));
        if (cancel) {
            cancel.hidden = s.phase !== 'prepare' && s.phase !== 'backup';
        }
    }

    // Steps before the switch run as an admin action under the site's own PHP; from the switch on the site answers
    // 503, so the page drives public/update.php, which needs neither the app nor the session.
    function driveRunner() {
        var node = runnerNode();
        // Without the token (another admin, a lost session) update.php answers 404: nothing to drive.
        if (!node || driving || !node.getAttribute('data-token')) {
            return;
        }
        driving = true;
        turn();
    }

    function runnerNode() {
        return doc.querySelector('[data-update-runner]');
    }

    /** @param {number} ms */
    function again(ms) {
        global.clearTimeout(turnTimer);
        turnTimer = global.setTimeout(turn, ms);
    }

    function turn() {
        const node = runnerNode();
        if (!node) {
            driving = false;
            return;
        }
        var phase = node.getAttribute('data-phase');
        var early = phase === 'prepare' || phase === 'backup';
        // A stuck rollback is only watched: the site retries it on its own, and a POST here would retry it at once.
        var watch = early || phase === 'stuck';
        var tables = /** @type {FlutePkgAdminTables|undefined} */ (global.FluteAdminTables);
        var step = early && tables ? Promise.resolve(tables.postAction('stepCoreUpdate', {})) : Promise.resolve();
        step.then(function () {
            return global.fetch(node.getAttribute('data-endpoint') || '/update.php', {
                method: watch ? 'GET' : 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Flute-Update-Token': node.getAttribute('data-token') || '' },
            });
        })
            .then(function (r) {
                return r.ok || r.status === 409 ? r.json() : Promise.reject(r.status);
            })
            .then(function (s) {
                misses = 0;
                if (s.phase === 'done' || s.phase === 'failed') {
                    global.location.reload();
                    return;
                }
                renderRunner(node, s);
                again(s.phase === 'stuck' ? STUCK_POLL : s.phase === 'prepare' || s.phase === 'backup' ? 300 : 1000);
            })
            .catch(function () {
                misses++;
                if (misses > 5) {
                    setText(node, 'note', runnerLabels(node).lost || '');
                }
                again(Math.min(10000, 1000 * misses));
            });
    }

    doc.addEventListener('click', function (e) {
        var button = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('[data-update-retry]');
        var node = button && runnerNode();
        if (!node || node.getAttribute('data-phase') !== 'stuck') {
            return;
        }
        global.clearTimeout(turnTimer);
        node.setAttribute('data-phase', 'rollback');
        /** @type {HTMLButtonElement} */ (button).disabled = true;
        turn();
    });

    doc.body.addEventListener('flute:update.runner', function (e) {
        var detail = /** @type {CustomEvent} */ (e).detail || {};
        var tpl = /** @type {HTMLTemplateElement | null} */ (doc.querySelector('template[data-update-frame]'));
        var body = doc.querySelector('[data-update-hero] .up-hero__body');
        if (!tpl || !body) {
            return;
        }
        body.replaceChildren(tpl.content.cloneNode(true));
        doc.querySelectorAll('[data-flute-action="restoreCoreVersion"]').forEach(function (button) {
            button.setAttribute('disabled', '');
        });
        var shell = hero();
        if (shell) {
            shell.className = 'up-hero up-hero--runner';
            shell.setAttribute('data-state', 'runner');
        }
        var node = runnerNode();
        if (node) {
            node.setAttribute('data-token', String(detail.token || ''));
            node.setAttribute('data-endpoint', String(detail.endpoint || '/update.php'));
            driveRunner();
        }
    });

    function init() {
        mountShaders();
        schedule();
        driveRunner();
        if (global.location.hash === '#whats-new') {
            var notes = doc.getElementById('whats-new');
            if (notes && !notes.hasAttribute('data-update-scrolled')) {
                notes.setAttribute('data-update-scrolled', '');
                notes.scrollIntoView({ block: 'start' });
            }
        }
    }

    doc.body.addEventListener('htmx:afterSettle', init);
    doc.body.addEventListener('flute:admin.component.reloaded', init);
    init();
})(window);
