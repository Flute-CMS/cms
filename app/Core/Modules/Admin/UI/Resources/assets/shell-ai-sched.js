// @ts-check
/**
 * Flute AI — scheduled tasks screen: the standing prompts cron turns into runs.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAISched) {
        return;
    }

    /**
     * @param {FluteAISchedDeps} deps
     * @returns {FluteAISchedApi}
     */
    function create(deps) {
        var app = deps.app;
        var T = deps.T;
        var parts = deps.parts;
        var on = deps.on;
        var selectDialog = deps.selectDialog;
        var attachRun = deps.attachRun;
        var ICONS = parts.ICONS;
        var clear = parts.clear;

        /* Scheduled tasks. A schedule is not a run: it is a standing prompt
           cron turns into one, so the sheet only edits rows — the transcript
           of every fire lands in the dialog `sch<id>` like any other thread. */

        var sched = {
            root: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-sched]')),
            list: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-sched-list]')),
            empty: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-sched-empty]')),
            form: /** @type {HTMLFormElement|null} */ (app.querySelector('[data-ai-sched-form]')),
            error: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-sched-error]')),
            count: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-sched-count]')),
            weekday: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-sched-weekday]')),
            at: /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-sched-at]')),
            search: /** @type {HTMLInputElement|null} */ (app.querySelector('[data-ai-sched-search]')),
            /** @type {FluteAISchedRow[]} */
            rows: [],
            loaded: false,
        };
        var SCHED_T = T.sched || {};

        function schedBase() {
            return ((global.FluteAIBackend && global.FluteAIBackend.base) || '/admin/ai') + '/schedules';
        }
        /**
         * @param {string} path
         * @param {string} [method]
         * @param {object} [body]
         */
        function schedFetch(path, method, body) {
            /** @type {{ method: string, credentials: RequestCredentials, headers: Record<string, string>, body?: string }} */
            var init = {
                method: method || 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            };
            if (body) {
                init.headers['Content-Type'] = 'application/json';
                init.headers['X-CSRF-Token'] = csrfToken();
                init.body = JSON.stringify(body);
            } else if (method && method !== 'GET') {
                init.headers['X-CSRF-Token'] = csrfToken();
            }
            // A refusal carries the server's reason, already in the admin's language.
            return global.fetch(schedBase() + (path || ''), init).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (/** @type {any} */ data) {
                    return r.ok ? data : { ok: false, error: String(data.error || data.message || '') };
                });
            }).catch(function () { return { ok: false, error: '' }; });
        }
        /** @param {{ error?: string }} result */
        function failed(result) {
            global.FluteAIPrimitives.toast(result.error || SCHED_T.error || '');
        }
        // Shared with the public runtime — see Core/Template/Resources/js/flute-bridge.js.
        function csrfToken() {
            return /** @type {FluteBridge} */ (global.Flute).csrf();
        }
        /** @param {FluteAISchedRow} row */
        function schedWhen(row) {
            var freq = SCHED_T[row.frequency] || row.frequency;
            // nextLabel comes pre-formatted in the SITE timezone — the admin
            // picked a wall-clock time there, not in this browser's zone.
            if (!row.nextLabel) { return freq + ' · ' + (SCHED_T.never || ''); }
            return freq + ' · ' + (SCHED_T.next || '') + ' ' + row.nextLabel;
        }
        function renderSched() {
            const list = sched.list;
            if (!list) { return; }
            clear(list);
            // The badge counts every live task; the list shows what the search
            // matches, so an empty search result never reads as "none exist".
            if (sched.count) {
                var live = sched.rows.filter(function (r) { return r.enabled; }).length;
                sched.count.hidden = live === 0;
                sched.count.textContent = String(live);
            }
            var query = sched.search ? sched.search.value.trim().toLowerCase() : '';
            var shown = query
                ? sched.rows.filter(function (r) {
                    return ((r.title || '') + ' ' + (r.prompt || '')).toLowerCase().indexOf(query) >= 0;
                })
                : sched.rows;
            if (sched.empty) {
                sched.empty.hidden = shown.length > 0;
                sched.empty.textContent = (query && sched.rows.length)
                    ? (T.dialogsNone || '')
                    : (SCHED_T.empty || '');
            }
            shown.forEach(function (row) {
                var item = doc.createElement('div');
                item.className = 'flute-aip__schedrow' + (row.enabled ? '' : ' is-off');

                var text = doc.createElement('span');
                text.className = 'flute-aip__schedrow-text';
                var title = doc.createElement('b');
                title.textContent = row.title;
                var when = doc.createElement('small');
                when.textContent = schedWhen(row);
                text.appendChild(title);
                text.appendChild(when);
                item.appendChild(text);

                if (row.lastRun) {
                    var open = parts.toolButton('flute-aip__sched-act', SCHED_T.open || '', ICONS.history);
                    open.addEventListener('click', function () {
                        selectDialog(row.dialog);
                        closeSched();
                    });
                    item.appendChild(open);
                }

                var now = parts.toolButton('flute-aip__sched-act', SCHED_T.runNow || '', ICONS.spark);
                now.addEventListener('click', function () {
                    now.disabled = true;
                    schedFetch('/' + row.id + '/run', 'POST', {}).then(function (data) {
                        now.disabled = false;
                        if (!data.ok) { failed(data); return; }
                        replaceSched(data.schedule);
                        closeSched();
                        // The run is already queued server-side; attach to it.
                        selectDialog(data.dialog, function () { attachRun(data.run, data.dialog); });
                    });
                });
                item.appendChild(now);

                // The icon is what a click does: pause a live task, start a paused one.
                var toggle = parts.iconButton(
                    'flute-aip__sched-act',
                    row.enabled ? (SCHED_T.disable || '') : (SCHED_T.enable || ''),
                    row.enabled ? 'pause' : 'play',
                    row.enabled ? ICONS.x : ICONS.retry,
                );
                toggle.addEventListener('click', function () {
                    schedFetch('/' + row.id, 'POST', { enabled: !row.enabled }).then(function (data) {
                        if (data.ok) { replaceSched(data.schedule); } else { failed(data); }
                    });
                });
                item.appendChild(toggle);

                var edit = parts.iconButton('flute-aip__sched-act', SCHED_T.edit || '', 'edit');
                edit.addEventListener('click', function () { startEdit(row); });
                item.appendChild(edit);

                var kill = parts.toolButton('flute-aip__sched-act is-danger', SCHED_T.remove || '', ICONS.x);
                kill.addEventListener('click', function () {
                    askRemove(row).then(function (yes) {
                        if (!yes) { return; }
                        schedFetch('/' + row.id, 'DELETE').then(function (data) {
                            if (!data.ok) { failed(data); return; }
                            if (editing === row.id) { stopEdit(); }
                            sched.rows = sched.rows.filter(function (r) { return r.id !== row.id; });
                            renderSched();
                        });
                    });
                });
                item.appendChild(kill);

                list.appendChild(item);
            });
        }
        /** @param {FluteAISchedRow} row @returns {Promise<boolean>} */
        function askRemove(row) {
            var message = (SCHED_T.removeAsk || '').replace('{title}', row.title);
            var tables = /** @type {FluteAdminTablesApi|undefined} */ (global.FluteAdminTables);
            return tables && tables.confirm ? tables.confirm(message, SCHED_T.remove || null) : Promise.resolve(global.confirm(message));
        }
        /** @param {FluteAISchedRow|null|undefined} row */
        function replaceSched(row) {
            if (!row) { return; }
            var at = -1;
            sched.rows.forEach(function (r, i) { if (r.id === row.id) { at = i; } });
            if (at >= 0) { sched.rows[at] = row; } else { sched.rows.unshift(row); }
            renderSched();
        }
        /** @param {boolean} force */
        function loadSched(force) {
            if (sched.loaded && !force) { return Promise.resolve(); }
            if (!(global.FluteAIBackend && global.FluteAIBackend.enabled)) {
                sched.loaded = true;
                renderSched();
                return Promise.resolve();
            }
            return schedFetch('').then(function (data) {
                sched.loaded = true;
                sched.rows = (data && data.schedules) || [];
                renderSched();
            });
        }
        /* The kit's own modal is server-driven (/admin/ui/surface fetches its
           body), and this sheet is filled from the schedules API instead — so
           it opens locally, while every control inside it is the kit field kit. */
        /* A view of the workspace, not a dialog over it: the class swaps the
           thread and composer out, so nothing is trapped behind a scrim. */
        function openSched() {
            if (!sched.root) { return; }
            sched.root.hidden = false;
            app.classList.add('is-sched');
            loadSched(true);
        }
        function closeSched() {
            if (sched.root) { sched.root.hidden = true; }
            app.classList.remove('is-sched');
        }

        app.querySelectorAll('[data-ai-sched-open]').forEach(function (btn) {
            on(btn, 'click', openSched);
        });
        if (sched.search) {
            on(sched.search, 'input', renderSched);
        }
        // Leaving the schedules view: any dialog switch is a return to the chat.
        app.querySelectorAll('[data-ai-new], [data-ai-sched-close]').forEach(function (btn) {
            on(btn, 'click', closeSched);
        });
        on(doc, 'keydown', /** @param {KeyboardEvent} e */ function (e) {
            if (e.key === 'Escape' && sched.root && !sched.root.hidden) { closeSched(); }
        });
        /** The row the form is rewriting; null while it creates a new one. @type {number|string|null} */
        var editing = null;
        var startEdit = /** @param {FluteAISchedRow} row */ function (row) {};
        var stopEdit = function () {};
        const form = sched.form;
        if (form) {
            var manual = /** @type {HTMLDetailsElement|null} */ (form.closest('details'));
            var summary = manual ? manual.querySelector('summary') : null;
            var summaryText = summary ? summary.textContent : '';
            var submitLabel = form.querySelector('[type="submit"] .flute-ui-button__label');
            var cancel = /** @type {HTMLElement|null} */ (form.querySelector('[data-ai-sched-cancel]'));
            /** @param {string} name @param {string} value */
            var setField = function (name, value) {
                var field = /** @type {HTMLInputElement|HTMLTextAreaElement|HTMLSelectElement|null} */ (form.querySelector('[name="' + name + '"]'));
                if (!field) { return; }
                // The kit widgets draw their own face: set them through it, not only the native control.
                var kitSelect = /** @type {FluteAdminSelectEl} */ (field)._fluteSel;
                if (kitSelect) { kitSelect.setValue(value, true); return; }
                field.value = value;
                var picker = /** @type {AdminDatepickerHost|null} */ (field.closest('[data-datepicker]'));
                var dp = picker && picker._fluteDp;
                if (dp) { dp._loadFromInput(); dp._syncUI(); }
            };
            /** @param {Partial<FluteAISchedRow>} row */
            var fill = function (row) {
                var at = typeof row.atMinute === 'number' ? row.atMinute : 540;
                setField('title', row.title || '');
                setField('prompt', row.prompt || '');
                setField('frequency', row.frequency || 'daily');
                setField('weekday', String(row.weekday || 1));
                setField('at', String(Math.floor(at / 60)).padStart(2, '0') + ':' + String(at % 60).padStart(2, '0'));
                setField('access', row.access || 'readonly');
                syncSchedFields();
                if (sched.error) { sched.error.hidden = true; }
            };
            startEdit = function (row) {
                editing = row.id;
                fill(row);
                if (summary) { summary.textContent = SCHED_T.edit || ''; }
                if (submitLabel) { submitLabel.textContent = SCHED_T.update || ''; }
                if (cancel) { cancel.hidden = false; }
                if (manual) {
                    manual.open = true;
                    manual.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                }
                var prompt = /** @type {HTMLElement|null} */ (form.querySelector('[name="prompt"]'));
                if (prompt) { prompt.focus({ preventScroll: true }); }
            };
            stopEdit = function () {
                editing = null;
                // reset() also clears the browser's "the user touched it" mark, so the emptied prompt is not drawn as an error.
                form.reset();
                fill({});
                if (summary) { summary.textContent = summaryText; }
                if (submitLabel) { submitLabel.textContent = SCHED_T.save || ''; }
                if (cancel) { cancel.hidden = true; }
            };
            if (cancel) {
                on(cancel, 'click', function () {
                    stopEdit();
                    if (manual) { manual.open = false; }
                });
            }
            var freqSelect = /** @type {HTMLSelectElement|null} */ (form.querySelector('[name="frequency"]'));
            function syncSchedFields() {
                var value = freqSelect ? freqSelect.value : 'daily';
                if (sched.weekday) { sched.weekday.hidden = value !== 'weekly'; }
                // An hourly task fires at the top of the hour — a time picker
                // would promise a precision the cadence does not have.
                if (sched.at) { sched.at.hidden = value === 'hourly'; }
            }
            if (freqSelect) { on(freqSelect, 'change', syncSchedFields); }
            syncSchedFields();

            on(form, 'submit', /** @param {Event} e */ function (e) {
                e.preventDefault();
                var data = new FormData(form);
                var prompt = String(data.get('prompt') || '').trim();
                if (sched.error) {
                    sched.error.hidden = !!prompt;
                    sched.error.textContent = SCHED_T.promptRequired || '';
                }
                if (!prompt) { return; }
                var at = String(data.get('at') || '09:00').split(':');
                var row = editing === null ? null : sched.rows.filter(function (r) { return r.id === editing; })[0];
                schedFetch(row ? '/' + row.id : '', 'POST', {
                    title: String(data.get('title') || '').trim(),
                    prompt: prompt,
                    frequency: String(data.get('frequency') || 'daily'),
                    weekday: parseInt(String(data.get('weekday') || '1'), 10) || 1,
                    atMinute: (parseInt(at[0], 10) || 0) * 60 + (parseInt(at[1], 10) || 0),
                    access: String(data.get('access') || 'readonly'),
                    enabled: row ? row.enabled : true,
                }).then(function (result) {
                    if (!result.ok) {
                        if (sched.error) {
                            sched.error.hidden = false;
                            sched.error.textContent = result.error || SCHED_T.error || '';
                        }
                        return;
                    }
                    stopEdit();
                    replaceSched(result.schedule);
                });
            });
        }
        loadSched(false);

        return {
            open: openSched,
            close: closeSched,
        };
    }

    global.FluteAISched = { create: create };
})(window);
