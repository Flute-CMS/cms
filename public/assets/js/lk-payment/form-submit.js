// @ts-check
(function () {
    'use strict';

    var P = /** @type {FlutePaymentRuntime|undefined} */ (window.FlutePayment);
    if (!P) return;

    /**
     * Sends the top-up form and keeps the form out of a wire re-render while the gateway page loads.
     *
     * @param {FluteLkContext} ctx
     */
    P.formSubmit = function (ctx) {
        const root = ctx.root, cfg = ctx.cfg, state = ctx.state, P = ctx.P, recipient = ctx.recipient;
        const el = ctx.el, amountInput = el.amountInput, hintEl = el.hintEl, promoForm = el.promoForm, submitBtn = el.submitBtn;
        const notify = P.notify;
        const codePage = ctx.codePage, getGatewayData = ctx.getGatewayData, blockingReason = ctx.blockingReason, showError = ctx.showError;
        const setPromoError = ctx.setPromoError, renderPromo = ctx.renderPromo, setStage = ctx.setStage, flagAgree = ctx.flagAgree;

        var reservedFields = ['gateway', 'method', 'currency', 'amount', 'promoCode', 'agree', 'recipient', 'recipientType'];

        function collectFormData() {
            /** @type {Record<string, unknown>} */
            var data = {
                gateway: state.gateway,
                method: state.method,
                currency: state.currency,
                amount: state.amount,
                promoCode: state.promoValid ? state.promoCode : '',
                agree: state.agree
            };
            if (recipient) Object.assign(data, recipient.data());

            var activeContainer = root.querySelector('[data-lk-gw-fields="' + state.gateway + '"]');
            if (activeContainer) {
                /** @type {NodeListOf<HTMLInputElement>} */ (activeContainer.querySelectorAll('input:not([disabled]), select:not([disabled]), textarea:not([disabled])')).forEach(function (el) {
                    if (!el.name || reservedFields.indexOf(el.name) !== -1) return;
                    if (el.type === 'checkbox') data[el.name] = el.checked;
                    else if (el.type !== 'radio' || el.checked) data[el.name] = el.value;
                });
            }

            return data;
        }

        /** @param {Event} e */
        function onSubmit(e) {
            e.preventDefault();
            // The global flute-ui.js submit listener must not dispatch this form a second time.
            e.stopPropagation();
            if (!submitBtn || blockingReason() || !state.agree) return;
            if (codePage()) {
                window.location.href = codePage();
                return;
            }

            showRedirectOverlay();

            P.wireDispatch(cfg, 'purchase', collectFormData())
                .then(function (response) {
                    var redirect = response.headers.get('HX-Redirect');
                    var gwData = getGatewayData();
                    if (redirect && gwData && gwData.widget && P.openWidget) {
                        hideRedirectOverlay();
                        P.openWidget(redirect);
                        return;
                    }
                    if (redirect) {
                        window.location.href = redirect;
                        return;
                    }

                    hideRedirectOverlay();

                    var trigger = P.parseTriggerHeader(response);
                    var errors = trigger['flute:form.errors'];
                    if (errors && errors.errors) {
                        var firstField = Object.keys(errors.errors)[0];
                        var msg = firstField ? errors.errors[firstField] : null;
                        if (Array.isArray(msg)) msg = msg[0];
                        if (firstField === 'promoCode') {
                            state.promoValid = false;
                            if (promoForm) promoForm.hidden = false;
                            setPromoError(msg);
                            renderPromo();
                            return;
                        }
                        if (firstField === 'amount' && hintEl && msg) {
                            setStage(1);
                            hintEl.textContent = String(msg);
                            hintEl.classList.add('is-error');
                            if (amountInput) amountInput.focus();
                            return;
                        }
                        if (firstField === 'agree') {
                            flagAgree(true);
                            return;
                        }
                        showError(msg ? String(msg) : '');
                        return;
                    }

                    var toast = trigger['flute:toast'];
                    if (toast && toast.message) {
                        if ((toast.type || 'error') === 'error') showError(String(toast.message));
                        else notify(toast.type, String(toast.message));
                    } else if (!response.ok) {
                        showError(cfg.i18n.unavailable);
                    }
                })
                .catch(function () {
                    hideRedirectOverlay();
                    showError(cfg.i18n.network_error);
                });
        }

        // Detach the wrapper before redirecting; a wire re-render would swap the form back in.
        // Never fall back to <body>.
        var yoyoWrap = /** @type {Element} */ (root.closest('[id^="yoyo"]'));
        if (!yoyoWrap) {
            var wrapCandidate = root.parentElement;
            yoyoWrap = wrapCandidate && wrapCandidate !== document.body && wrapCandidate !== document.documentElement
                ? wrapCandidate
                : root;
        }
        /** @type {HTMLElement|null} */
        var redirectOverlay = null;
        /** @type {ParentNode|null} */
        var yoyoParent = null;
        /** @type {ChildNode|null} */
        var yoyoAnchor = null;
        var yoyoDetached = false;

        function showRedirectOverlay() {
            var t = /** @type {HTMLTemplateElement|null} */ (root.querySelector('[data-lk-tpl="redirect"]'));
            if (t) {
                redirectOverlay = /** @type {HTMLElement} */ (/** @type {DocumentFragment} */ (t.content.cloneNode(true)).firstElementChild);
            } else {
                redirectOverlay = document.createElement('div');
                redirectOverlay.className = 'lk-redirect';
                redirectOverlay.textContent = cfg.i18n.redirecting || 'Redirecting…';
            }

            yoyoParent = yoyoWrap.parentNode;
            yoyoAnchor = yoyoWrap.nextSibling;

            if (yoyoParent) {
                yoyoParent.insertBefore(redirectOverlay, yoyoWrap);
                yoyoParent.removeChild(yoyoWrap);
                yoyoDetached = true;
            } else {
                document.body.appendChild(redirectOverlay);
            }
        }

        function hideRedirectOverlay() {
            if (yoyoDetached && yoyoParent) {
                if (yoyoAnchor) yoyoParent.insertBefore(yoyoWrap, yoyoAnchor);
                else yoyoParent.appendChild(yoyoWrap);
                yoyoDetached = false;
            }
            if (redirectOverlay && redirectOverlay.parentNode) {
                redirectOverlay.parentNode.removeChild(redirectOverlay);
                redirectOverlay = null;
            }
        }

        Object.assign(ctx, {
            onSubmit: onSubmit,
        });
    };
})();
