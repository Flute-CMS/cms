// @ts-check
/* Admin onboarding: announcement modal, Get started dock and home tutorial cards. Seen-state goes through POST /admin/onboarding/seen; nothing here decides what to show. */
(function () {
    'use strict';

    var doc = document;
    /** @type {any} */
    var win = window;

    function token() {
        var meta = doc.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    /** @param {string} url @param {Record<string, string>} data */
    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': token(), 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(data).toString(),
        }).then(function (res) {
            var next = res.headers.get('X-CSRF-Token');
            var meta = doc.querySelector('meta[name="csrf-token"]');
            if (next && meta) meta.setAttribute('content', next);
            return res.ok;
        }).catch(function () { return false; });
    }

    /** @param {string} key @param {string} [url] */
    function markSeen(key, url) {
        return post(url || (window.Flute ? window.Flute.url('/admin/onboarding/seen') : '/admin/onboarding/seen'), { key: key });
    }

    /** @param {string} message @param {string} type */
    function toast(message, type) {
        doc.body.dispatchEvent(new CustomEvent('flute:ui.toast', { detail: { message: message, type: type } }));
    }

    function calm() {
        return matchMedia('(prefers-reduced-motion: reduce)').matches
            || doc.documentElement.getAttribute('data-reduced-motion') === 'true';
    }

    /**
     * @type {Record<string, {frag: string, speed: number, noise?: boolean, uniforms: (c: Record<string, number[]>) => Record<string, any>}>}
     */
    var PRESETS = {
        meshGradient: {
            frag: 'meshGradientFragmentShader', speed: 0.12,
            uniforms: function (c) {
                return { u_colors: [c.back, c.soft, c.accent, c.ink], u_colorsCount: 4, u_distortion: 0.7, u_swirl: 0.3, u_grainMixer: 0, u_grainOverlay: 0 };
            },
        },
        swirl: {
            frag: 'swirlFragmentShader', speed: 0.05,
            uniforms: function (c) {
                return { u_colorBack: c.back, u_colors: [c.soft, c.accent, c.ink], u_colorsCount: 3, u_bandCount: 3, u_twist: 0.25,
                    u_center: 0.2, u_proportion: 0.5, u_softness: 1, u_noise: 0.2, u_noiseFrequency: 0.4 };
            },
        },
        neuroNoise: {
            frag: 'neuroNoiseFragmentShader', speed: 0.08,
            uniforms: function (c) {
                return { u_colorFront: c.accent, u_colorMid: c.soft, u_colorBack: c.back, u_brightness: 0.02, u_contrast: 0.25, u_scale: 0.8 };
            },
        },
        waves: {
            frag: 'wavesFragmentShader', speed: 0.04,
            uniforms: function (c) {
                return { u_colorFront: c.accent, u_colorBack: c.back, u_shape: 1, u_frequency: 0.35, u_amplitude: 0.35, u_spacing: 1.4, u_proportion: 0.25, u_softness: 1, u_rotation: 25 };
            },
        },
        grainGradient: {
            frag: 'grainGradientFragmentShader', speed: 0.1, noise: true,
            uniforms: function (c) {
                return { u_colorBack: c.back, u_colors: [c.accent, c.soft, c.ink], u_colorsCount: 3, u_softness: 0.9, u_intensity: 0.2, u_noise: 0.1, u_shape: 1, u_scale: 1.2 };
            },
        },
    };

    /** @param {HTMLElement} el */
    function mountShader(el) {
        if (!win.FluteShader || el.classList.contains('is-mounted')) return null;
        el.classList.add('is-mounted');
        var name = el.getAttribute('data-onb-shader') || 'warp';
        var opts = PRESETS[name] ? Object.assign({}, PRESETS[name]) : { preset: name, speed: 0.03 };
        return win.FluteShader.mount(el, Object.assign(opts, { vars: '--onb' }));
    }

    /** @param {Element} root */
    function mountShaders(root) {
        return Array.prototype.map.call(root.querySelectorAll('[data-onb-shader]'), mountShader).filter(Boolean);
    }

    /** Another dialog, an open surface/menu or unsaved changes: wait for a later page. */
    function busy() {
        var dirty = win.FluteAdminUI && win.FluteAdminUI.dirty;
        return !!doc.querySelector('dialog[open], .flute-admin-overlay.is-open, [data-flute-surface]:not([hidden]):not([data-mode="fixed"]), .flute-confirm.is-open')
            || !!(dirty && typeof dirty.anyDirty === 'function' && dirty.anyDirty());
    }

    var shown = false;
    var INTRO_GUARD = 'flute.announce.page-intro';
    var INTRO_GAP = 3 * 60 * 1000;

    function introTooSoon() {
        try { return Date.now() - Number(sessionStorage.getItem(INTRO_GUARD) || 0) < INTRO_GAP; } catch (e) { return false; }
    }

    /** @param {string} key */
    function sessionSeen(key) {
        try { return sessionStorage.getItem(key) === '1'; } catch (e) { return false; }
    }

    /**
     * @param {boolean} [force] reopened from the menu: no once-per-page or busy check
     * @param {HTMLTemplateElement | null} [given]
     */
    function showAnnouncement(force, given) {
        var tpl = given || /** @type {HTMLTemplateElement | null} */ (doc.querySelector('#screen-container template[data-flute-announce]'));
        if (!tpl || (!force && (shown || busy()))) return;
        var id = tpl.getAttribute('data-flute-announce') || '';
        var guard = 'flute.announce.' + id;
        if (!force && sessionSeen(guard)) { tpl.remove(); return; }
        // Page intros keep a gap, so walking through the menu is not a row of modals; a skipped one stays unseen.
        var intro = tpl.hasAttribute('data-page-intro');
        if (!force && intro && introTooSoon()) { tpl.remove(); return; }
        var node = /** @type {HTMLDialogElement | null} */ (tpl.content.firstElementChild && tpl.content.firstElementChild.cloneNode(true));
        // Stays inside #screen-container: the kit button styles are scoped to the page.
        var host = tpl.parentElement || doc.body;
        tpl.remove();
        if (!node || typeof node.showModal !== 'function') return;
        shown = true;

        host.appendChild(node);
        var dialog = node;
        // Seen the moment it shows: leaving without closing must not bring it back on every
        // navigation; the session flag covers a failed POST.
        markSeen(id, dialog.getAttribute('data-seen-url') || undefined);
        try {
            sessionStorage.setItem(guard, '1');
            if (intro) sessionStorage.setItem(INTRO_GUARD, String(Date.now()));
        } catch (e) { /* storage off: the server flag still holds */ }
        var slides = dialog.querySelectorAll('[data-announce-slide]');
        var layers = dialog.querySelectorAll('[data-announce-layer]');
        var dots = dialog.querySelectorAll('.flute-announce__dot');
        var back = /** @type {HTMLElement | null} */ (dialog.querySelector('[data-announce-back]'));
        var next = /** @type {HTMLElement | null} */ (dialog.querySelector('[data-announce-next]'));
        var skip = /** @type {HTMLElement | null} */ (dialog.querySelector('[data-announce-skip]'));
        var last = /** @type {HTMLElement | null} */ (dialog.querySelector('[data-announce-last]'));
        var index = 0;
        /** @type {Array<{destroy(): void} | null>} */
        var shaders = [];
        /** @param {number} i */
        var paint = function (i) {
            var bg = layers[i] && /** @type {HTMLElement | null} */ (layers[i].querySelector('[data-onb-shader]'));
            if (bg) shaders.push(mountShader(bg));
        };
        paint(0);
        var closed = false;

        /** @param {number} to */
        function go(to) {
            if (to < 0 || to >= slides.length || to === index) return;
            slides[index].setAttribute('hidden', '');
            slides[to].removeAttribute('hidden');
            slides[to].classList.remove('is-entering');
            if (!calm()) {
                void (/** @type {HTMLElement} */ (slides[to])).offsetWidth;
                slides[to].classList.add('is-entering');
            }
            if (dots[index]) dots[index].classList.remove('is-active');
            if (dots[to]) dots[to].classList.add('is-active');
            // Crossfade: the next layer (its own shader + screenshot) fades in over the current one.
            if (layers[index]) layers[index].classList.remove('is-active');
            if (layers[to]) layers[to].classList.add('is-active');
            paint(to);
            index = to;
            var end = index === slides.length - 1;
            if (back) back.hidden = index === 0;
            if (next) next.hidden = end;
            if (skip) skip.hidden = end;
            if (last) last.hidden = !end;
            dialog.setAttribute('aria-labelledby', 'flute-announce-title-' + index);
            var focus = /** @type {HTMLElement | null} */ (end && last ? last.querySelector('a, button') : next);
            if (focus) focus.focus();
        }

        function finish() {
            if (closed) return;
            closed = true;
            markSeen(id, dialog.getAttribute('data-seen-url') || undefined);
            shaders.forEach(function (h) { if (h) h.destroy(); });
            var remove = function () { dialog.close(); dialog.remove(); };
            if (calm()) { remove(); return; }
            dialog.classList.add('is-closing');
            dialog.addEventListener('animationend', remove, { once: true });
            setTimeout(remove, 400);
        }

        dialog.addEventListener('click', function (e) {
            var t = /** @type {Element} */ (e.target);
            if (t === dialog) { finish(); return; }
            if (t.closest('[data-announce-next]')) go(index + 1);
            else if (t.closest('[data-announce-back]')) go(index - 1);
            else if (t.closest('[data-announce-skip], [data-announce-close]')) {
                // A link that closes keeps its navigation (new tab or in-admin page).
                finish();
            }
        });
        dialog.addEventListener('cancel', function (e) { e.preventDefault(); finish(); });
        dialog.addEventListener('keydown', function (e) {
            if (slides.length < 2 || (/** @type {Element} */ (e.target)).closest('a, input, textarea')) return;
            if (e.key === 'ArrowRight') go(index + 1);
            if (e.key === 'ArrowLeft') go(index - 1);
        });

        dialog.showModal();
        // The dialog itself takes focus: no ring on a button nobody reached with the keyboard; Tab walks on.
        dialog.focus();
    }

    function scheduleAnnouncement() {
        shown = !!doc.querySelector('dialog.flute-announce');
        var idle = win.requestIdleCallback || function (/** @type {() => void} */ fn) { return setTimeout(fn, 600); };
        setTimeout(function () { idle(function () { showAnnouncement(); }, { timeout: 2000 }); }, 700);
    }

    function dock() {
        return /** @type {HTMLElement | null} */ (doc.querySelector('.flute-shell__nav [data-setup-dock]'));
    }

    function panelOf(/** @type {HTMLElement} */ root) {
        return /** @type {HTMLElement | null} */ (root.querySelector('.flute-setup__panel'));
    }

    /** The panel sits over the pill (same left and bottom edge) and grows up and right from it. */
    function place(/** @type {HTMLElement} */ root) {
        var panel = panelOf(root);
        var pill = root.querySelector('.flute-setup__pill');
        if (!panel || !pill) return;
        var r = pill.getBoundingClientRect();
        panel.style.left = Math.max(8, Math.min(r.left, innerWidth - panel.offsetWidth - 8)) + 'px';
        panel.style.bottom = Math.max(8, innerHeight - r.bottom) + 'px';
    }

    /** @param {string} name */
    function cssVar(name) {
        return getComputedStyle(doc.documentElement).getPropertyValue(name).trim();
    }

    /** @type {Animation[]} */
    var running = [];

    function stopMorph() {
        running.forEach(function (a) { a.cancel(); });
        running = [];
    }

    /**
     * Shared-element morph: the pill's box opens into the panel (clip-path from the pill's rect and
     * radius to the panel's), the content fades in a beat later; closing plays it back into the pill.
     * Reduced motion: --dur-4 is 0, so it just swaps.
     * @param {HTMLElement} root @param {HTMLElement} panel @param {boolean} opening @param {() => void} done
     */
    function morph(root, panel, opening, done) {
        stopMorph();
        var pill = /** @type {HTMLElement | null} */ (root.querySelector('.flute-setup__pill'));
        var dur = parseFloat(cssVar('--dur-4')) || 0;
        if (!pill || !dur || typeof panel.animate !== 'function') { done(); return; }
        var r = pill.getBoundingClientRect();
        var p = panel.getBoundingClientRect();
        var from = 'inset(' + Math.max(0, r.top - p.top) + 'px ' + Math.max(0, p.right - r.right) + 'px '
            + Math.max(0, p.bottom - r.bottom) + 'px ' + Math.max(0, r.left - p.left) + 'px round ' + getComputedStyle(pill).borderTopLeftRadius + ')';
        var to = 'inset(0px 0px 0px 0px round ' + getComputedStyle(panel).borderTopLeftRadius + ')';
        var box = panel.animate({ clipPath: opening ? [from, to] : [to, from] },
            { duration: opening ? dur : dur * 0.8, easing: cssVar('--ease-drawer') || 'ease-out', fill: 'forwards' });
        running = [box].concat(/** @type {Animation[]} */ (Array.prototype.map.call(panel.children, function (/** @type {HTMLElement} */ el) {
            return el.animate({ opacity: opening ? [0, 1] : [1, 0] }, opening
                ? { duration: dur * 0.6, delay: 80, easing: 'ease-out', fill: 'backwards' }
                : { duration: dur * 0.35, easing: 'ease-in', fill: 'forwards' });
        })));
        box.finished.then(function () { stopMorph(); done(); }, function () { /* cancelled by the next morph */ });
    }

    /** @param {boolean} open */
    function toggle(open) {
        var root = dock();
        var panel = root && panelOf(root);
        if (!root || !panel || open === root.classList.contains('is-open')) return;
        var shell = root;
        var box = panel;
        shell.classList.toggle('is-open', open);
        shell.querySelectorAll('.flute-setup__pill').forEach(function (b) { b.setAttribute('aria-expanded', String(open)); });
        if (open) {
            if (!box.matches(':popover-open')) box.showPopover();
            place(shell);
            morph(shell, box, true, function () {});
            var first = /** @type {HTMLElement | null} */ (box.querySelector('details[open] summary, .flute-setup__btn'));
            if (first) first.focus({ preventScroll: true });
            return;
        }
        morph(shell, box, false, function () {
            if (!shell.classList.contains('is-open') && box.matches(':popover-open')) box.hidePopover();
        });
    }

    /** Drops one part of the dock; the dock goes when nothing is left in it. */
    function drop(/** @type {HTMLElement} */ root, /** @type {Element | null} */ part) {
        if (part) part.remove();
        if (!root.querySelector('.flute-setup, .flute-navupdate')) root.hidden = true;
    }

    function swapDock() {
        var tpl = /** @type {HTMLTemplateElement | null} */ (doc.querySelector('#screen-container template[data-setup-dock-next]'));
        var current = dock();
        if (!tpl || !current) return;
        var fresh = tpl.content.firstElementChild;
        tpl.remove();
        if (!fresh) return;
        fresh.classList.add('is-swapped');
        // The same update card stays mounted: no shader restart, no replayed entrance.
        var card = current.querySelector('[data-update-card]');
        var next = card && fresh.querySelector('[data-update-card="' + card.getAttribute('data-update-card') + '"]');
        if (card && next) next.replaceWith(card);
        var panel = panelOf(current);
        var wasOpen = current.classList.contains('is-open');
        stopMorph();
        if (panel && panel.matches(':popover-open')) panel.hidePopover();
        current.replaceWith(fresh);
        mountShaders(fresh);
        if (wasOpen) toggle(true);
    }

    doc.addEventListener('click', function (e) {
        var t = /** @type {Element} */ (e.target);
        const root = dock();
        if (!root) return;

        if (t.closest('[data-setup-toggle]')) {
            toggle(!root.classList.contains('is-open'));
            return;
        }

        if (t.closest('[data-setup-done]')) {
            toggle(false);
            markSeen('setup.done', root.getAttribute('data-seen-url') || undefined);
            drop(root, root.querySelector('.flute-setup'));
            return;
        }

        var update = t.closest('[data-update-dismiss]') && t.closest('[data-update-card]');
        if (update && root.contains(update)) {
            markSeen(update.getAttribute('data-update-card') || '', root.getAttribute('data-seen-url') || undefined);
            drop(root, update);
            return;
        }

        if (t.closest('[data-setup-hide]')) {
            toggle(false);
            var ask = win.FluteAdminTables && win.FluteAdminTables.confirm
                ? win.FluteAdminTables.confirm(root.getAttribute('data-hide-confirm'))
                : Promise.resolve(win.confirm(root.getAttribute('data-hide-confirm') || ''));
            ask.then(function (/** @type {boolean} */ ok) {
                var hideUrl = root.getAttribute('data-hide-url');
                if (!ok || !hideUrl) return;
                post(hideUrl, {}).then(function (done) {
                    if (!done) return;
                    drop(root, root.querySelector('.flute-setup'));
                    toast(root.getAttribute('data-hidden-toast') || '', 'success');
                });
            });
            return;
        }

        var skip = t.closest('[data-setup-skip]');
        if (skip && root.contains(skip)) {
            markSeen('setup.skip.' + (skip.getAttribute('data-setup-skip') || ''), root.getAttribute('data-seen-url') || undefined).then(function (ok) {
                if (ok) doc.body.dispatchEvent(new CustomEvent('flute:setup.changed'));
            });
            return;
        }

        // A step's own link or surface button: the panel steps aside for it.
        if (t.closest('.flute-setup__step-actions a, .flute-setup__step-actions button')) {
            toggle(false);
            return;
        }

        if (root.classList.contains('is-open') && !root.contains(t)) toggle(false);
    });

    doc.addEventListener('keydown', function (e) {
        var root = dock();
        if (e.key !== 'Escape' || !root || !root.classList.contains('is-open')) return;
        toggle(false);
        var pill = /** @type {HTMLElement | null} */ (root.querySelector('.flute-setup__pill'));
        if (pill) pill.focus();
    });

    addEventListener('resize', function () {
        var root = dock();
        if (root && root.classList.contains('is-open')) place(root);
    });

    doc.addEventListener('click', function (e) {
        var replay = (/** @type {Element} */ (e.target)).closest('[data-onboarding-replay]');
        if (!replay) return;
        post(replay.getAttribute('data-onboarding-replay') || '', {}).then(function (ok) {
            if (!ok) return;
            try {
                Object.keys(sessionStorage).forEach(function (key) {
                    if (key.indexOf('flute.announce.') === 0) sessionStorage.removeItem(key);
                });
            } catch (err) { /* storage off: nothing to forget */ }
            location.reload();
        });
    });

    doc.addEventListener('click', function (e) {
        var btn = (/** @type {Element} */ (e.target)).closest('[data-announce-open]');
        if (!btn) return;
        var toggleBtn = /** @type {HTMLElement | null} */ (doc.querySelector('[data-shell-pop-toggle="account"][aria-expanded="true"]'));
        if (toggleBtn) toggleBtn.click();
        var url = (btn.getAttribute('data-announce-url') || '') + '?id=' + encodeURIComponent(btn.getAttribute('data-announce-open') || '');
        fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (res) { return res.ok ? res.text() : ''; })
            .then(function (html) {
                if (!html || doc.querySelector('dialog.flute-announce')) return;
                var host = doc.getElementById('screen-container') || doc.body;
                var box = doc.createElement('div');
                box.innerHTML = html;
                var tpl = /** @type {HTMLTemplateElement | null} */ (box.querySelector('template[data-flute-announce]'));
                if (!tpl) return;
                host.appendChild(tpl);
                showAnnouncement(true, tpl);
            });
    });

    doc.addEventListener('click', function (e) {
        var btn = (/** @type {Element} */ (e.target)).closest('[data-tutorials-hide]');
        var section = btn && /** @type {HTMLElement | null} */ (btn.closest('[data-tutorials]'));
        if (!section) return;
        markSeen('home.tutorials', section.getAttribute('data-seen-url') || undefined);
        section.hidden = true;
    });

    doc.addEventListener('click', function (e) {
        var btn = (/** @type {Element} */ (e.target)).closest('[data-hint-hide]');
        var hint = btn && /** @type {HTMLElement | null} */ (btn.closest('[data-hint]'));
        if (!hint) return;
        markSeen(hint.getAttribute('data-hint') || '');
        hint.remove();
    });

    function boot() {
        var tutorials = doc.querySelector('[data-tutorials]');
        if (tutorials) mountShaders(tutorials);
        var root = dock();
        if (root) mountShaders(root);
        scheduleAnnouncement();
    }

    doc.body.addEventListener('flute:setup.changed', function () {
        var root = dock();
        if (!root || !root.querySelector('.flute-setup')) return;
        var url = window.Flute ? window.Flute.url('/admin/onboarding/dock') : '/admin/onboarding/dock';
        fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (res) { return res.ok ? res.text() : ''; })
            .then(function (html) {
                var screen = doc.getElementById('screen-container');
                if (!html || !screen) return;
                var tpl = doc.createElement('template');
                tpl.setAttribute('data-setup-dock-next', '');
                tpl.innerHTML = html.trim();
                screen.appendChild(tpl);
                swapDock();
                var fresh = dock();
                if (fresh) mountShaders(fresh);
            })
            .catch(function () {});
    });

    doc.body.addEventListener('htmx:afterSettle', function (e) {
        var target = /** @type {any} */ (e).detail && /** @type {any} */ (e).detail.target;
        if (!target || !(target.id === 'screen-container' || target.querySelector && target.querySelector('#screen-container'))) return;
        swapDock();
        boot();
    });

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', boot, { once: true });
    else boot();
})();
