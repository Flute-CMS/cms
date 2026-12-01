// @ts-check
(function () {
    'use strict';

    var P = /** @type {FlutePaymentRuntime|undefined} */ (window.FlutePayment);
    if (!P) return;

    /**
     * Amount, limits, method choice and the summary of the top-up form.
     *
     * @param {FluteLkContext} ctx
     */
    P.formAmount = function (ctx) {
        const root = ctx.root, cfg = ctx.cfg, state = ctx.state, P = ctx.P, recipient = ctx.recipient;
        const amountInput = ctx.el.amountInput, hintEl = ctx.el.hintEl, presetsWrap = ctx.el.presetsWrap;
        const submitText = ctx.el.submitText, reasonEl = ctx.el.reasonEl;
        const formatNumber = P.formatNumber, percentOf = P.percentOf, round2 = P.round2, show = P.show, hide = P.hide;
        const MAX_PRESETS = 6;

        /** @param {number} value @param {string} code */
        function money(value, code) {
            return P.formatMoney(value, code, cfg.locale);
        }

        /** @param {number} value */
        function fc(value) {
            return formatNumber(value, Math.round(value * 100) % 100 === 0 ? 0 : 2) + ' ' + cfg.currencyView;
        }

        /** @param {string|undefined} template @param {string} value */
        function fmt(template, value) {
            return String(template || '').replace(':value', value).replace(':amount', value);
        }

        function getGatewayData() {
            var gws = cfg.gateways[state.currency];
            if (!gws || !state.gateway || !gws[state.gateway]) return null;
            var gw = gws[state.gateway];
            var m = state.method && gw.methods ? gw.methods[state.method] : null;
            return m ? Object.assign({}, gw, { name: m.name + ' · ' + gw.name, method_min: m.min, method_max: m.max }) : gw;
        }

        /** @param {HTMLInputElement|null} radio */
        function pickRadio(radio) {
            state.gateway = radio ? radio.value : '';
            state.method = radio ? radio.getAttribute('data-lk-method') || '' : '';
        }

        // A code gateway names the sum itself: no amount, the button leads to its code page.
        function codePage() {
            var gwData = getGatewayData();
            return gwData && gwData.code ? String(gwData.code) : '';
        }

        function getEffectiveMin() {
            var gwData = getGatewayData();
            var min = gwData && gwData.minimum_amount
                ? Number(gwData.minimum_amount)
                : Number(cfg.minimumAmounts[state.currency]) || 0;
            return Math.max(min, gwData ? Number(gwData.method_min) || 0 : 0);
        }

        function getEffectiveMax() {
            var gwData = getGatewayData();
            var max = gwData ? Number(gwData.method_max) || 0 : 0;
            return max > 0 ? Math.min(max, cfg.maxAmount) : cfg.maxAmount;
        }

        /** @param {string} str */
        function formatAmountDisplay(str) {
            var clean = str.replace(/[\s\u00A0]/g, '').replace(',', '.');
            var parts = clean.split('.');
            var formatted = parts[0].replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
            if (parts.length > 1) formatted += '.' + parts[1].replace(/[^\d]/g, '').slice(0, 2);
            return formatted;
        }

        /** @param {unknown} value */
        function parseAmount(value) {
            return parseFloat(String(value == null ? '' : value).replace(/[\s\u00A0]/g, '').replace(',', '.')) || 0;
        }

        /** @param {number} value */
        function setAmount(value) {
            state.amount = value > 0 ? round2(value) : 0;
            if (amountInput) amountInput.value = state.amount ? formatAmountDisplay(String(state.amount)) : '';
            renderPresets();
            recalculate();
        }

        function renderPresets() {
            if (!presetsWrap) return;
            var min = getEffectiveMin();
            var presets = (cfg.presets[state.currency] || []).filter(function (v) {
                return !(min > 0 && v < min) && v <= getEffectiveMax();
            }).slice(0, MAX_PRESETS);

            var bonus = rates().bonus;
            presetsWrap.innerHTML = '';
            presets.forEach(function (val) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'lk-preset' + (state.amount === val ? ' is-active' : '');
                btn.setAttribute('data-amount', String(val));
                btn.setAttribute('aria-pressed', state.amount === val ? 'true' : 'false');
                btn.textContent = formatNumber(val, 0);
                if (bonus > 0) {
                    var badge = document.createElement('span');
                    badge.className = 'lk-badge';
                    badge.textContent = '+' + bonus + '%';
                    btn.appendChild(badge);
                }
                presetsWrap.appendChild(btn);
            });
        }

        function amountProblem() {
            var min = getEffectiveMin();
            if (state.amount > 0 && min > 0 && state.amount < min) return fmt(cfg.i18n.min_error, money(min, state.currency));
            var max = getEffectiveMax();
            if (state.amount > max) return fmt(cfg.i18n.max_error, money(max, state.currency));
            return '';
        }

        function limitsText() {
            var min = getEffectiveMin();
            var max = getEffectiveMax();
            if (min > 0 && max < cfg.maxAmount) {
                return String(cfg.i18n.amount_range || '').replace(':min', money(min, state.currency)).replace(':max', money(max, state.currency));
            }
            return min > 0 ? fmt(cfg.i18n.amount_from, money(min, state.currency)) : '';
        }

        function updateHint() {
            var problem = amountProblem() || (state.touched && !(state.amount > 0) && !codePage() ? cfg.i18n.reason_amount : '');
            if (hintEl) {
                hintEl.textContent = problem || limitsText();
                hintEl.classList.toggle('is-error', problem !== '');
            }
            if (amountInput) amountInput.setAttribute('aria-invalid', problem ? 'true' : 'false');
        }

        /** @param {string|undefined} message */
        function showError(message) {
            if (reasonEl) reasonEl.textContent = message || '';
        }

        /** @param {string} gw */
        function updateGatewayFields(gw) {
            /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[data-lk-gw-fields]')).forEach(function (el) {
                var isMatch = el.getAttribute('data-lk-gw-fields') === gw;
                if (isMatch) show(el); else hide(el);
                /** @type {NodeListOf<HTMLInputElement>} */ (el.querySelectorAll('input, select, textarea')).forEach(function (i) { i.disabled = !isMatch; });
            });
            var amountSection = /** @type {HTMLElement|null} */ (amountInput ? amountInput.closest('.lk-section') : null);
            if (amountSection) amountSection.hidden = codePage() !== '';
        }

        /** @param {string} cur */
        function onCurrencyChange(cur) {
            if (cur === state.currency) return;
            state.currency = cur;
            state.touched = false;

            /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[data-lk-gateways]')).forEach(function (g) {
                var isCur = g.getAttribute('data-lk-gateways') === cur;
                if (isCur) show(g); else hide(g);
                /** @type {NodeListOf<HTMLInputElement>} */ (g.querySelectorAll('input[type="radio"]')).forEach(function (r) { r.disabled = !isCur; });
            });

            // Keep a method picked in every currency so the summary is never empty.
            var group = root.querySelector('[data-lk-gateways="' + cur + '"]');
            var checked = /** @type {HTMLInputElement|null} */ (group ? group.querySelector('input[type="radio"]:checked') || group.querySelector('input[type="radio"]') : null);
            if (checked) checked.checked = true;
            pickRadio(checked);

            /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[data-lk-currency-only]')).forEach(function (el) {
                el.hidden = el.getAttribute('data-lk-currency-only') !== cur;
            });
            root.querySelectorAll('[data-lk-currency-label]').forEach(function (el) { el.textContent = cur; });
            updateGatewayFields(state.gateway);
            setAmount(0);
        }

        /** @param {HTMLInputElement} radio */
        function onGatewayChange(radio) {
            pickRadio(radio);
            updateGatewayFields(state.gateway);
            renderPresets();
            recalculate();
        }

        /** @param {string} key @param {string} value */
        function setSlot(key, value) {
            root.querySelectorAll('[data-lk-d="' + key + '"]').forEach(function (el) { el.textContent = value; });
        }

        /** @param {string} key @param {boolean} visible */
        function toggleRow(key, visible) {
            /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[data-lk-row="' + key + '"]')).forEach(function (row) { row.hidden = !visible; });
        }

        function rates() {
            var gwData = getGatewayData();
            var own = gwData && state.method && gwData.methods && gwData.methods[state.method] ? gwData.methods[state.method] : gwData;
            return { fee: own ? Number(own.fee) || 0 : 0, bonus: own ? Number(own.bonus) || 0 : 0 };
        }

        // Mirrors PaymentComponent::validatePromo (bonus and promo add to credited, fee to paid); the server recomputes it all.
        function compute() {
            var gwData = getGatewayData();
            var amount = state.amount > 0 ? state.amount : 0;
            var fee = rates().fee;
            var bonus = rates().bonus;
            var rate = cfg.exchangeRates[state.currency] || 1;

            var base = amount * rate;
            var bonusAmount = percentOf(base, bonus);
            var receive = base + bonusAmount;
            var promoAmount = 0;

            if (state.promoValid && state.promoDetails) {
                var p = state.promoDetails;
                promoAmount = p.type === 'amount' ? Number(p.value) : (p.type === 'percentage' ? percentOf(receive, Number(p.value)) : 0);
                receive += promoAmount;
            }

            var feeAmount = percentOf(amount, fee);

            return {
                gateway: gwData,
                amount: amount,
                feeAmount: feeAmount,
                bonusPercent: bonus,
                bonusAmount: bonusAmount,
                promoAmount: promoAmount,
                receive: round2(receive),
                total: round2(amount + feeAmount)
            };
        }

        function firstStageReason() {
            if (recipient && !recipient.state().found) return cfg.i18n.reason_recipient;
            if (codePage()) return '';
            if (!(state.amount > 0)) return cfg.i18n.reason_amount;
            return amountProblem();
        }

        function blockingReason() {
            var first = firstStageReason();
            if (first) return first;
            if (!state.gateway) return cfg.i18n.reason_method;
            if (state.promoCode && !state.promoValid) return cfg.i18n.reason_promo;
            return '';
        }

        function recalculate() {
            var c = compute();
            var has = c.amount > 0;
            var dash = '';
            // A sum the method refuses has nothing honest to total: the summary waits, the field says why.
            var ready = has && !amountProblem();
            root.querySelectorAll('[data-lk-sum]').forEach(function (el) { el.setAttribute('data-lk-sum', ready ? 'ready' : 'idle'); });
            if (P.markMethods) {
                P.markMethods(root.querySelector('[data-lk-gateways="' + state.currency + '"]'), c.amount,
                    Number(cfg.minimumAmounts[state.currency]) || 0,
                    function (v) { return money(v, state.currency); },
                    { from: cfg.i18n.min_from, upTo: cfg.i18n.max_to });
            }
            showError('');

            setSlot('method', c.gateway ? c.gateway.name : '');
            setSlot('amount', has ? money(c.amount, state.currency) : dash);
            setSlot('fee', '+' + money(c.feeAmount, state.currency));
            setSlot('receive', has ? fc(c.receive) : dash);
            setSlot('balance_after', has ? fc((Number(cfg.balance) || 0) + c.receive) : dash);

            toggleRow('fee', has && c.feeAmount > 0);
            toggleRow('amount', has && c.feeAmount > 0);
            setSlot('bonus_pct', '+' + c.bonusPercent + '%');
            toggleRow('bonus_pct', c.bonusPercent > 0);
            setSlot('extra', fmt(cfg.i18n.receive_bonus, fc(c.bonusAmount + c.promoAmount)));
            toggleRow('extra', has && c.bonusAmount + c.promoAmount > 0);
            if (recipient) {
                var r = recipient.state();
                setSlot('recipient', r.found ? r.name : '');
                toggleRow('recipient', r.found);
            }

            if (submitText) {
                submitText.textContent = has && !amountProblem()
                    ? fmt(cfg.i18n.pay_cta, money(c.total, state.currency))
                    : cfg.i18n.top_up_button;
            }

            updateHint();
        }

        Object.assign(ctx, {
            money: money,
            fc: fc,
            fmt: fmt,
            getGatewayData: getGatewayData,
            pickRadio: pickRadio,
            codePage: codePage,
            formatAmountDisplay: formatAmountDisplay,
            parseAmount: parseAmount,
            setAmount: setAmount,
            renderPresets: renderPresets,
            amountProblem: amountProblem,
            updateHint: updateHint,
            showError: showError,
            updateGatewayFields: updateGatewayFields,
            onCurrencyChange: onCurrencyChange,
            onGatewayChange: onGatewayChange,
            compute: compute,
            firstStageReason: firstStageReason,
            blockingReason: blockingReason,
            recalculate: recalculate,
        });
    };
})();
