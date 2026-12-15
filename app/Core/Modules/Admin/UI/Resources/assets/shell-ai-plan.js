// @ts-check
/**
 * Flute AI — plan, quota and context usage: /usage sync, paywall, limit bar.
 *
 * window.FluteAIPlan.create({ app, input, T, store, on }) -> api with:
 *   fetch(fresh) / usage() / limitOver()
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIPlan) {
        return;
    }

    /**
     * @param {FluteAIPlanDeps} deps
     * @returns {FluteAIPlanApi}
     */
    function create(deps) {
        var app = deps.app;
        var input = deps.input;
        var T = deps.T;
        var store = deps.store;
        var on = deps.on;

        function updateUsage() {
            var d = store.active();
            var sumBase = d && d.sum ? Math.min(d.sum.upto || 0, d.msgs.length) : 0;
            var chars = d && d.sum && d.sum.text ? d.sum.text.length : 0;
            var mine = 0;
            (d ? d.msgs : []).forEach(function (m, i) {
                if (i >= sumBase) {
                    chars += (m.parts ? store.msgText(m) : (m.text || '')).length + 40;
                }
                mine++;
            });
            var all = 0;
            store.all().forEach(function (x) { all += x.msgs.length || x.n || 0; });
            var ctxPct = Math.min(98, Math.round(chars / 14000 * 100));
            var sessionPct = Math.min(96, mine * 4);
            var weekPct = Math.min(96, Math.round(all * 1.5));
            /**
             * @param {string} sel
             * @param {number} r
             * @param {number} pct
             */
            function ring(sel, r, pct) {
                var c = /** @type {SVGElement|null} */ (app.querySelector(sel));
                if (!c) { return; }
                var len = 2 * Math.PI * r;
                c.style.strokeDasharray = len.toFixed(1);
                c.style.strokeDashoffset = (len * (1 - pct / 100)).toFixed(1);
                c.classList.toggle('is-warm', pct >= 60 && pct < 85);
                c.classList.toggle('is-hot', pct >= 85);
            }
            ring('[data-ai-ring]', 7.5, ctxPct);
            ring('[data-ai-ring-big]', 18, ctxPct);
            /** @type {HTMLElement|null} */
            var el;
            if ((el = app.querySelector('[data-ai-ctx-pct]'))) { el.textContent = ctxPct + '%'; }
            if ((el = app.querySelector('[data-ai-session-pct]'))) { el.textContent = sessionPct + '%'; }
            if ((el = app.querySelector('[data-ai-week-pct]'))) { el.textContent = weekPct + '%'; }
            if ((el = app.querySelector('[data-ai-bar-session]'))) { el.style.width = sessionPct + '%'; }
            if ((el = app.querySelector('[data-ai-bar-week]'))) { el.style.width = weekPct + '%'; }
            var ringBtn = /** @type {HTMLElement|null} */ (app.querySelector('.flute-shell__ai-ring'));
            if (ringBtn) {
                ringBtn.setAttribute('data-tooltip', T.usage + ' · ' + ctxPct + '%');
                // An empty ring says nothing: it appears once the dialog uses context.
                ringBtn.hidden = ctxPct === 0;
            }
            var ctxNote = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-ctx-note]'));
            if (ctxNote) {
                var total = d ? d.msgs.length : 0;
                ctxNote.textContent = !d || !total
                    ? ''
                    : d.sum
                        ? T.ctxSum.replace('{n}', String(total - sumBase))
                        : total > 12
                            ? T.ctxCapped.replace('{n}', String(total))
                            : T.ctxAll.replace('{n}', String(total));
                ctxNote.hidden = !total;
            }
        }

        /** @param {string|undefined} value */
        function fmtPlanDate(value) {
            if (!value) { return ''; }
            var d = new Date(value);
            if (isNaN(d.getTime())) { return String(value); }
            try {
                /** @type {Intl.DateTimeFormatOptions} */
                var format = { day: 'numeric', month: 'long' };
                // A near date reads without its year: «2027 г.» would also end the sentence with a second dot.
                if (d.getTime() - Date.now() > 300 * 86400000) { format.year = 'numeric'; format.month = 'short'; }
                return d.toLocaleDateString(doc.documentElement.lang || undefined, format);
            } catch (e) {
                return d.toLocaleDateString();
            }
        }
        /* The platform's monthly budget: what the plan line, the note and the bar above the composer say. */
        /** @param {FluteAIPlanInfo} info */
        function limitText(info) {
            switch (info.limit) {
                case 'warn': return T.planWarn.replace('{pct}', String(info.usagePct));
                case 'exhausted':
                    return info.renews ? T.planPaused.replace('{date}', fmtPlanDate(info.renews)) : T.planLimitOver;
                case 'unavailable': return T.errUnavailable;
                case 'frozen': return T.errFrozen;
                case 'subscription_required': return T.errPlan;
                default: return '';
            }
        }
        /** Cabinet links arrive from the platform: only a web URL or a same-origin path becomes an href. */
        /** @param {unknown} href */
        function web(href) {
            return typeof href === 'string' && /^(https?:\/\/|\/(?![\/\\]))/i.test(href) ? href : '';
        }
        /**
         * @param {HTMLElement|null} el
         * @param {string|undefined} raw
         * @param {string} text
         */
        function setLink(el, raw, text) {
            if (!el) { return; }
            var href = web(raw);
            el.hidden = !href;
            if (href) { el.setAttribute('href', href); }
            if (text) { el.textContent = text; }
        }
        /** @param {FluteAIPlanInfo|null} info */
        function syncLock(info) {
            var locked = info
                ? (info.state === 'off' || info.state === 'no_key' || info.state === 'invalid')
                : !(global.FluteAIBackend && global.FluteAIBackend.enabled);
            app.classList.toggle('is-locked', locked);
            // The composer stays on screen but inert: a text box that silently
            // does nothing is worse than one that says why.
            input.disabled = locked;
            Array.prototype.forEach.call(app.querySelectorAll('[data-ai-behavior-wrap] :is([data-ai-pop-toggle], [data-ai-mic])'), function (/** @type {HTMLButtonElement} */ control) {
                control.disabled = locked;
            });
            input.placeholder = (locked ? input.dataset.placeholderLocked : input.dataset.placeholderOpen) || input.placeholder;
            var notice = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-paywall]'));
            if (notice) { notice.hidden = !locked; }
            var lead = app.querySelector('[data-ai-paywall-lead]');
            if (lead && locked) {
                lead.textContent = info && info.state === 'invalid' ? T.planPromoInvalid : T.paywallLead;
            }
        }
        /** @param {FluteAIPlanInfo} info */
        function applyTopPlan(info) {
            var wrap = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-plan-wrap]'));
            if (!wrap || !info) { return; }
            wrap.hidden = false;
            var ok = info.state === 'ok';
            var invalid = info.state === 'invalid';
            var warn = ok && (info.status === 'past_due' || info.status === 'canceled' || info.exhausted === true
                || info.limit === 'warn');
            var title = ok ? (info.plan || 'Flute AI') : invalid ? T.planInvalid : T.planNone;
            var label = wrap.querySelector('[data-ai-top-plan]');
            if (label) { label.textContent = title; }
            var chip = wrap.querySelector('.flute-aip__plan');
            if (chip) {
                chip.classList.toggle('is-off', !ok);
                chip.classList.toggle('is-warn', warn);
            }
            var badge = wrap.querySelector('[data-ai-top-badge]');
            if (badge) {
                badge.textContent = title;
                badge.classList.toggle('is-demo', !ok);
                badge.classList.toggle('is-invalid', invalid || warn);
            }
            var usage = /** @type {HTMLElement|null} */ (wrap.querySelector('[data-ai-top-usage]'));
            var pct = info.usagePct;
            var hasUsage = ok && typeof pct === 'number';
            if (usage) { usage.hidden = !hasUsage; }
            if (hasUsage && typeof pct === 'number') {
                var used = wrap.querySelector('[data-ai-top-used]');
                if (used) { used.textContent = info.usagePct + '%'; }
                var bar = /** @type {HTMLElement|null} */ (wrap.querySelector('[data-ai-top-bar]'));
                if (bar) {
                    bar.style.setProperty('--fill', info.usagePct + '%');
                    bar.classList.toggle('is-hot', pct >= 90 || !!info.exhausted);
                }
            }
            var date = /** @type {HTMLElement|null} */ (wrap.querySelector('[data-ai-top-date]'));
            if (date) {
                var line = '';
                if (ok && info.limit && info.renews) {
                    line = T.planResets.replace('{date}', fmtPlanDate(info.renews));
                    if (info.estimate && !info.exhausted) {
                        var plural = global.FluteAIPrimitives.plural;
                        line += ' · ' + T.planEstimate.replace('{pages}', plural(Number(info.estimate.page_builds) || 0, T.planPages))
                            .replace('{tasks}', plural(Number(info.estimate.short_tasks) || 0, T.planTasks));
                    }
                } else if (ok && info.status === 'canceled' && (info.expires || info.renews)) {
                    line = T.planExpires + ' ' + fmtPlanDate(info.expires || info.renews);
                } else if (ok && (info.renews || info.expires)) {
                    line = info.renews
                        ? T.planRenews + ' ' + fmtPlanDate(info.renews)
                        : T.planExpires + ' ' + fmtPlanDate(info.expires);
                }
                date.textContent = line;
                date.hidden = !line;
            }
            var note = /** @type {HTMLElement|null} */ (wrap.querySelector('[data-ai-top-note]'));
            if (note) {
                var text = '';
                if (invalid) { text = T.planPromoInvalid; }
                else if (!ok) { text = T.planPromo; }
                else if (info.status === 'past_due') { text = T.planPastDue; }
                else if (info.status === 'canceled') { text = T.planCanceled; }
                else if (info.limit) { text = limitText(info); }
                else if (info.exhausted === true) { text = T.planLimitOver; }
                note.textContent = text;
                note.hidden = !text;
            }
            var manage = /** @type {HTMLElement|null} */ (wrap.querySelector('[data-ai-top-manage]'));
            if (manage) {
                // There is no subscription to manage behind an own key.
                manage.hidden = !!info.byok;
                manage.textContent = ok ? (info.change ? T.planChange : T.planManage) : T.planSubscribe;
                var href = web(ok ? (info.change || info.manage || info.subscribe) : info.subscribe);
                if (href) { manage.setAttribute('href', href); }
            }
            setLink(/** @type {HTMLElement|null} */ (wrap.querySelector('[data-ai-top-topup]')), ok ? info.topup : '', '');
            if (manage) { manage.classList.toggle('is-ghost', !!(ok && info.topup)); }
        }
        var limitOver = false;
        /** @param {FluteAIPlanInfo} info */
        function syncLimit(info) {
            limitOver = !!(info && info.state === 'ok' && info.exhausted);
            app.classList.toggle('is-exhausted', limitOver);
            // Plain-text globals: run errors need the cabinet links too.
            global.FluteAIBackend = global.FluteAIBackend || /** @type {NonNullable<Window['FluteAIBackend']>} */ ({});
            global.FluteAIBackend.topup = web(info && info.topup);
            global.FluteAIBackend.change = web(info && info.change);
            var bar = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-limitbar]'));
            if (!bar) { return; }
            var calm = !!(info && info.state === 'ok' && info.limit === 'warn');
            bar.hidden = !limitOver && !calm;
            bar.classList.toggle('is-calm', calm);
            if (!limitOver && !calm) { return; }
            var text = bar.querySelector('[data-ai-limitbar-text]');
            if (text) {
                text.textContent = info.limit
                    ? limitText(info)
                    : T.planLimitOver + (info.renews ? ' ' + T.planRenews + ' ' + fmtPlanDate(info.renews) : '');
            }
            var buys = !info.limit || info.limit === 'warn' || info.limit === 'exhausted';
            setLink(/** @type {HTMLElement|null} */ (bar.querySelector('[data-ai-limit-topup]')), buys ? info.topup : '', '');
            if (info.limit) {
                setLink(/** @type {HTMLElement|null} */ (bar.querySelector('[data-ai-limit-change]')), buys ? info.change : '', T.planChange);
            }
        }
        /** @param {FluteAIPlanInfo} info */
        function applyPlan(info) {
            // Own key, own billing: nothing here meters a plan, so the panel
            // drops the plan quotas and keeps session + context only.
            app.classList.toggle('is-byok', !!(info && info.byok));
            applyTopPlan(info);
            syncLock(info);
            syncLimit(info);
            var ok = info && info.state === 'ok';
            var invalid = info && info.state === 'invalid';
            var name = app.querySelector('[data-ai-plan-name]');
            if (name) { name.textContent = ok ? (info.plan || 'API') : invalid ? T.planInvalid : T.planDemo; }
            var badge = app.querySelector('.flute-shell__ai-usage-pop .flute-shell__ai-plan-badge');
            if (badge) {
                badge.classList.toggle('is-demo', !ok);
                badge.classList.toggle('is-invalid', invalid);
            }
            var detail = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-plan-detail]'));
            if (detail) {
                detail.textContent = ok && info.detail ? info.detail : '';
                detail.hidden = !(ok && info.detail);
            }
            var promo = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-plan-promo]'));
            if (promo) {
                promo.hidden = ok;
                var text = promo.querySelector('[data-ai-promo-text]');
                if (text) { text.textContent = invalid ? T.planPromoInvalid : T.planPromo; }
            }
            var modelLabel = app.querySelector('[data-ai-model-label]');
            var modelName = ok ? (info.detail || info.plan || '') : '';
            if (modelLabel && modelName) { modelLabel.textContent = store.trim40(modelName); }
            if (info && web(info.subscribe)) {
                var subscribe = /** @type {string} */ (info.subscribe);
                app.querySelectorAll('[data-ai-subscribe]').forEach(function (a) { a.setAttribute('href', subscribe); });
            }
        }
        // First paint follows the server flag; /usage refines it a tick later.
        syncLock(null);

        var planSyncedAt = 0;
        /** @param {boolean} [fresh] */
        function fetchPlan(fresh) {
            var backend = global.FluteAIBackend;
            // Without a working assistant there is no plan to ask about.
            if (!backend || !backend.base || !backend.enabled) { return; }
            planSyncedAt = Date.now();
            global.fetch(backend.base + '/usage' + (fresh === true ? '?fresh=1' : ''), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            }).then(function (response) {
                return response.ok ? response.json() : null;
            }).then(function (info) {
                if (info) { applyPlan(info); }
            }).catch(function () {});
        }
        fetchPlan();
        // A long-lived tab would keep a stale plan badge forever.
        on(doc, 'visibilitychange', function () {
            if (doc.visibilityState !== 'visible') { return; }
            if (Date.now() - planSyncedAt < 60000) { return; }
            fetchPlan();
        });

        return {
            fetch: fetchPlan,
            usage: updateUsage,
            limitOver: function () { return limitOver; },
        };
    }

    global.FluteAIPlan = { create: create };
})(window);
