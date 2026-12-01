// @ts-check
(function () {
    'use strict';

    var P = /** @type {FlutePaymentRuntime|undefined} */ (window.FlutePayment);
    if (!P) return;

    /**
     * Promo code, terms and the two-step mode of the top-up form.
     *
     * @param {FluteLkContext} ctx
     */
    P.formPromo = function (ctx) {
        const root = ctx.root, cfg = ctx.cfg, state = ctx.state, P = ctx.P, recipient = ctx.recipient;
        const el = ctx.el, amountInput = el.amountInput, promoForm = el.promoForm, promoOpen = el.promoOpen, promoInput = el.promoInput;
        const promoMsgEl = el.promoMsgEl, promoChip = el.promoChip, promoChipText = el.promoChipText, stepLabel = el.stepLabel;
        const agreeWrap = el.agreeWrap, agreeMsg = el.agreeMsg, agreeCheckbox = el.agreeCheckbox;
        const recalculate = ctx.recalculate, updateHint = ctx.updateHint;

        /** @param {string|null|undefined} message */
        function setPromoError(message) {
            if (promoInput) promoInput.setAttribute('aria-invalid', message ? 'true' : 'false');
            if (promoMsgEl) promoMsgEl.textContent = message || '';
        }

        function renderPromo() {
            var applied = !!(state.promoValid && state.promoDetails);
            if (promoChip) promoChip.hidden = !applied;
            if (promoForm && applied) promoForm.hidden = true;
            if (promoOpen) promoOpen.hidden = applied || (promoForm ? !promoForm.hidden : false);
            if (applied && promoChipText) {
                var p = /** @type {NonNullable<FluteLkState['promoDetails']>} */ (state.promoDetails);
                promoChipText.textContent = state.promoCode + ' · +' + p.value + (p.type === 'percentage' ? '%' : ' ' + cfg.currencyView);
            }
        }

        /**
         * @param {{ valid?: boolean, type: string, value: number|string } | null | undefined} promo
         * @param {string|null|undefined} fallbackMessage
         */
        function applyPromoResult(promo, fallbackMessage) {
            if (promo && promo.valid) {
                state.promoValid = true;
                state.promoDetails = { type: promo.type, value: promo.value };
                setPromoError('');
            } else {
                state.promoValid = false;
                state.promoDetails = null;
                setPromoError(fallbackMessage || cfg.i18n.promo_invalid || 'Invalid promo code');
            }
            renderPromo();
            recalculate();
        }

        // Security: the purchase re-validates the promo server-side; this client value is not trusted.
        function validatePromo() {
            if (!promoInput) return;
            var code = (promoInput.value || '').trim();
            state.promoCode = code;

            if (!code) {
                clearPromo();
                return;
            }

            var data = { promoCode: code, amount: state.amount, currency: state.currency, gateway: state.gateway };
            if (recipient) Object.assign(data, recipient.data());

            P.wireDispatch(cfg, 'promo', data)
                .then(function (response) {
                    var trigger = P.parseTriggerHeader(response);
                    var errors = trigger['flute:form.errors'];
                    var msg = errors && errors.errors ? errors.errors.promoCode : null;
                    if (Array.isArray(msg)) msg = msg[0];
                    applyPromoResult(trigger['flute:lk.promo'], msg);
                })
                .catch(function () { applyPromoResult(null, ''); });
        }

        function clearPromo() {
            if (promoInput) promoInput.value = '';
            state.promoCode = '';
            state.promoValid = false;
            state.promoDetails = null;
            setPromoError('');
            if (promoForm) promoForm.hidden = true;
            renderPromo();
            recalculate();
        }

        // Terms are checked on click, not by disabling the button, so the user sees what is missing.
        /** @param {boolean} on */
        function flagAgree(on) {
            if (!agreeWrap) return;
            agreeWrap.classList.toggle('is-invalid', on);
            if (agreeMsg) agreeMsg.hidden = !on;
            if (agreeCheckbox) agreeCheckbox.setAttribute('aria-invalid', on ? 'true' : 'false');
        }

        // Progressive mode (lk.step_mode): on phones, who/amount/method first, then summary and pay; CSS splits below 640px.
        /** @param {number} stage */
        function setStage(stage) {
            root.setAttribute('data-stage', String(stage));
            if (stepLabel) stepLabel.textContent = String(cfg.i18n.step_of || '').replace(':n', String(stage));
            var sheet = root.closest('.modal__body');
            if (sheet) sheet.scrollTop = 0;
        }

        // The press that cannot go on says why at the field that needs it, never on a dead button.
        /** @param {string} reason */
        function reveal(reason) {
            if (!reason) return;
            if (reason === cfg.i18n.reason_recipient) {
                setStage(1);
                var who = document.getElementById('lk-recipient');
                if (who) who.focus();
                return;
            }
            if (reason === cfg.i18n.reason_method) {
                setStage(1);
                var first = /** @type {HTMLElement|null} */ (root.querySelector('[data-lk-gateways="' + state.currency + '"] input[name="gateway"]'));
                if (first) first.focus();
                return;
            }
            if (reason === cfg.i18n.reason_promo) {
                if (promoForm) promoForm.hidden = false;
                renderPromo();
                setPromoError(reason);
                if (promoInput) promoInput.focus();
                return;
            }
            state.touched = true;
            setStage(1);
            updateHint();
            if (amountInput) {
                amountInput.focus({ preventScroll: true });
                amountInput.classList.remove('is-error');
                void amountInput.offsetWidth;
                amountInput.classList.add('is-error');
            }
        }

        Object.assign(ctx, {
            setPromoError: setPromoError,
            renderPromo: renderPromo,
            validatePromo: validatePromo,
            clearPromo: clearPromo,
            flagAgree: flagAgree,
            setStage: setStage,
            reveal: reveal,
        });
    };
})();
