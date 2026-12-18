// @ts-check
/**
 * Flute AI modes with consequences: the confirmation before acting on its own, the owner's no-step-limit switch,
 * and the answer speed (fast while the plan offers it, or the usual route; remembered per browser).
 * "Don't ask again" for full access is kept per browser (localStorage). The
 * unlimited switch lasts for this tab only (sessionStorage): a long job is a
 * decision about now, not a new default that quietly spends the quota later.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIModes) {
        return;
    }

    var REMEMBER_FULL = 'flute-ai-full-ok';
    var UNLIMITED = 'flute-ai-unlimited';
    var SPEED = 'flute-ai-speed';

    /** @param {Storage} store @param {string} key */
    function read(store, key) {
        try { return store.getItem(key) === '1'; } catch (e) { return false; }
    }
    /** @param {Storage} store @param {string} key @param {boolean} on */
    function write(store, key, on) {
        try { if (on) { store.setItem(key, '1'); } else { store.removeItem(key); } } catch (e) { /* storage blocked: lasts this page only */ }
    }

    /** @param {{ app: HTMLElement, on: Function, store?: FluteAIStoreApi }} deps */
    function create(deps) {
        var app = deps.app;
        var on = deps.on;

        /** @param {string} name @returns {Promise<boolean>} */
        function confirm(name) {
            if (name === 'full' && read(global.localStorage, REMEMBER_FULL)) { return Promise.resolve(true); }
            var tpl = /** @type {HTMLTemplateElement|null} */ (app.querySelector('template[data-ai-modal="' + name + '"]'));
            if (!tpl) { return Promise.resolve(true); }
            var el = /** @type {HTMLElement} */ (/** @type {Element} */ (tpl.content.firstElementChild).cloneNode(true));
            // Inside the shell (its tokens and field styles), above the panel.
            (doc.querySelector('.flute-shell') || doc.body).appendChild(el);
            var back = /** @type {HTMLElement|null} */ (doc.activeElement instanceof HTMLElement ? doc.activeElement : null);
            var ok = /** @type {HTMLElement} */ (el.querySelector('[data-ai-modal-ok]'));
            global.requestAnimationFrame(function () { el.classList.add('is-open'); ok.focus(); });

            return new Promise(function (resolve) {
                var done = false;
                function settle(/** @type {boolean} */ yes) {
                    if (done) { return; }
                    done = true;
                    var remember = /** @type {HTMLInputElement|null} */ (el.querySelector('[data-ai-modal-remember]'));
                    if (yes && remember && remember.checked) { write(global.localStorage, REMEMBER_FULL, true); }
                    el.classList.remove('is-open');
                    doc.removeEventListener('keydown', key, true);
                    global.setTimeout(function () { el.remove(); }, 300);
                    if (back && doc.contains(back)) { back.focus(); }
                    resolve(yes);
                }
                // Esc cancels, Enter confirms — unless focus sits on another control.
                function key(/** @type {KeyboardEvent} */ e) {
                    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); settle(false); return; }
                    var t = /** @type {Element|null} */ (e.target instanceof Element ? e.target : null);
                    if (e.key === 'Enter' && !(t && t.closest('[data-ai-modal-cancel], input'))) {
                        e.preventDefault();
                        settle(true);
                    }
                }
                doc.addEventListener('keydown', key, true);
                el.addEventListener('click', function (e) {
                    var t = /** @type {Element} */ (e.target);
                    if (t.closest('[data-ai-modal-ok]')) { settle(true); } else if (t.closest('[data-ai-modal-cancel]')) { settle(false); }
                });
            });
        }

        var toggle = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-unlimited]'));
        var unlimitedOn = !!toggle && read(global.sessionStorage, UNLIMITED);
        function paint() {
            app.classList.toggle('is-unlimited', unlimitedOn);
            if (toggle) { toggle.setAttribute('aria-pressed', unlimitedOn ? 'true' : 'false'); }
        }
        paint();
        if (toggle) {
            on(toggle, 'click', function () {
                if (unlimitedOn) {
                    unlimitedOn = false;
                    write(global.sessionStorage, UNLIMITED, false);
                    paint();
                    return;
                }
                closePop(/** @type {HTMLElement} */ (toggle));
                confirm('unlimited').then(function (yes) {
                    if (!yes) { return; }
                    unlimitedOn = true;
                    write(global.sessionStorage, UNLIMITED, true);
                    paint();
                });
            });
        }

        /* Answer speed: the plan answer shows the choice ([data-ai-speed]) only while fast answers are on offer. */
        var speedGroup = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-speed]'));
        var speedMark = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-speed-mark]'));
        var usual = false;
        try { usual = global.localStorage.getItem(SPEED) === 'normal'; } catch (e) { /* storage blocked: fast by default */ }
        function offered() { return !!speedGroup && !speedGroup.hidden; }
        function paintSpeed() {
            app.querySelectorAll('[data-ai-speed-pick]').forEach(function (row) {
                row.setAttribute('aria-checked', (row.getAttribute('data-ai-speed-pick') === 'normal') === usual ? 'true' : 'false');
            });
            if (speedMark) { speedMark.hidden = !offered() || usual; }
        }
        app.querySelectorAll('[data-ai-speed-pick]').forEach(function (row) {
            on(row, 'click', function () {
                closePop(row);
                usual = row.getAttribute('data-ai-speed-pick') === 'normal';
                try { if (usual) { global.localStorage.setItem(SPEED, 'normal'); } else { global.localStorage.removeItem(SPEED); } } catch (e) { /* lasts this page only */ }
                paintSpeed();
            });
        });
        on(app, 'flute-ai-plan', paintSpeed);
        paintSpeed();

        /* Composer menus: Auto writes the hidden behaviour select, so acting on its own still goes through confirm(). */

        var select = /** @type {HTMLSelectElement|null} */ (app.querySelector('[data-ai-behavior-select]'));
        function closePop(/** @type {Element} */ from) {
            var pop = /** @type {HTMLElement|null} */ (from.closest('[data-ai-pop]'));
            if (!pop) { return; }
            pop.hidden = true;
            var t = app.querySelector('[data-ai-pop-toggle="' + pop.getAttribute('data-ai-pop') + '"]');
            if (t) { t.setAttribute('aria-expanded', 'false'); }
        }
        function paintAccess() {
            app.querySelectorAll('[data-ai-behavior]').forEach(function (row) {
                row.setAttribute('aria-checked', select && row.getAttribute('data-ai-behavior') === select.value ? 'true' : 'false');
            });
        }
        if (select) {
            on(select, 'change', paintAccess);
            paintAccess();
        }
        app.querySelectorAll('[data-ai-behavior]').forEach(function (row) {
            on(row, 'click', function () {
                closePop(row);
                if (!select) { return; }
                select.value = row.getAttribute('data-ai-behavior') || 'approve';
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
        app.querySelectorAll('[data-ai-attach], [data-ai-attach-library]').forEach(function (row) {
            on(row, 'click', function () { closePop(row); });
        });

        const store = deps.store;
        var recent = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-recent]'));
        var plus = app.querySelector('[data-ai-pop-toggle="ai-plus"]');
        if (plus && recent && store) {
            on(plus, 'click', function () {
                var host = /** @type {HTMLElement} */ (recent);
                host.replaceChildren();
                store.all()
                    .filter(function (/** @type {any} */ d) { return ((d.msgs && d.msgs.length) || d.lazy) && d.id !== store.activeId(); })
                    .slice(0, 4)
                    .forEach(function (/** @type {any} */ d) {
                        var row = doc.createElement('button');
                        row.type = 'button';
                        row.className = 'flute-aimenu__row';
                        var span = doc.createElement('span');
                        span.textContent = store.title(d) || '';
                        row.appendChild(span);
                        row.addEventListener('click', function () {
                            closePop(row);
                            // The rail owns switching dialogs: open it through its row.
                            var item = /** @type {HTMLElement|null} */ (app.querySelector('.flute-aip__item[data-id="' + d.id + '"]'));
                            if (item) { item.click(); }
                        });
                        host.appendChild(row);
                    });
            });
        }

        return {
            confirm: confirm,
            unlimited: function () { return unlimitedOn; },
            /** @returns {'fast'|'normal'} */
            speed: function () { return offered() && usual ? 'normal' : 'fast'; },
        };
    }

    global.FluteAIModes = { create: create };
})(window);
