// @ts-check
/* Entry point: lk-payment/core.js, recipient.js, widget.js, methods.js and form-*.js load before it. */
(function () {
    'use strict';

    var root = /** @type {HTMLElement} */ (document.getElementById('lk-app'));
    if (!root) return;

    var configRaw = root.getAttribute('data-config');
    if (!configRaw) return;

    /** @type {FluteLkConfig} */
    var cfg;
    try { cfg = JSON.parse(configRaw); } catch (e) { return; }

    var form = document.getElementById('lk-form');
    if (!form) return;

    var P = /** @type {FlutePaymentRuntime|undefined} */ (window.FlutePayment);
    if (!P || !P.wireDispatch || !P.formAmount || !P.formPromo || !P.formSubmit) {
        console.error('lk-payment: FlutePayment runtime (lk-payment/*.js) is missing.');
        return;
    }

    /** @type {FluteLkState} */
    var state = {
        currency: '',
        gateway: '',
        method: '',
        amount: 0,
        promoCode: '',
        promoValid: false,
        promoDetails: null,
        agree: !cfg.ofertaView,
        // Set by a press that could not go on: from then on an empty amount is said at the field.
        touched: false
    };

    const amountInput = /** @type {HTMLInputElement|null} */ (document.getElementById('lk-amount'));
    var hintEl = root.querySelector('[data-lk-hint]');
    var presetsWrap = root.querySelector('[data-lk-presets]');
    /** @type {HTMLElement|null} */
    var promoForm = root.querySelector('[data-lk-promo-form]');
    var promoOpen = root.querySelector('[data-lk-promo-open]');
    const promoInput = /** @type {HTMLInputElement|null} */ (document.getElementById('lk-promo'));
    var promoBtn = root.querySelector('[data-lk-promo-btn]');
    var promoMsgEl = root.querySelector('[data-lk-promo-msg]');
    var promoChip = root.querySelector('[data-lk-promo-chip]');
    var promoChipText = root.querySelector('[data-lk-promo-chip-text]');
    var promoClear = root.querySelector('[data-lk-promo-clear]');
    var submitBtn = document.getElementById('lk-submit');
    var submitText = root.querySelector('[data-lk-btn-text]');
    var reasonEl = root.querySelector('[data-lk-reason]');
    var nextBtn = root.querySelector('[data-lk-next]');
    var backBtn = root.querySelector('[data-lk-back]');
    var stepLabel = root.querySelector('[data-lk-step-label]');
    var agreeWrap = root.querySelector('[data-lk-agree]');
    var agreeMsg = root.querySelector('[data-lk-agree-msg]');
    var agreeCheckbox = /** @type {HTMLInputElement|null} */ (document.getElementById('lk-agree'));

    var ctx = /** @type {FluteLkContext} */ ({
        root: root,
        cfg: cfg,
        state: state,
        P: P,
        el: {
            amountInput: amountInput, hintEl: hintEl, presetsWrap: presetsWrap, promoForm: promoForm, promoOpen: promoOpen,
            promoInput: promoInput, promoBtn: promoBtn, promoMsgEl: promoMsgEl, promoChip: promoChip, promoChipText: promoChipText,
            promoClear: promoClear, submitBtn: submitBtn, submitText: submitText, reasonEl: reasonEl, nextBtn: nextBtn,
            backBtn: backBtn, stepLabel: stepLabel, agreeWrap: agreeWrap, agreeMsg: agreeMsg, agreeCheckbox: agreeCheckbox,
        },
        recipient: null,
    });
    ctx.recipient = cfg.guest && P.initRecipient
        ? P.initRecipient(root, cfg, function () { ctx.recalculate(); })
        : null;
    P.formAmount(ctx);
    P.formPromo(ctx);
    P.formSubmit(ctx);

    var setAmount = ctx.setAmount, parseAmount = ctx.parseAmount, formatAmountDisplay = ctx.formatAmountDisplay;
    var renderPresets = ctx.renderPresets, recalculate = ctx.recalculate, pickRadio = ctx.pickRadio;
    var updateGatewayFields = ctx.updateGatewayFields, onGatewayChange = ctx.onGatewayChange, onCurrencyChange = ctx.onCurrencyChange;
    var firstStageReason = ctx.firstStageReason, blockingReason = ctx.blockingReason;
    var setPromoError = ctx.setPromoError, renderPromo = ctx.renderPromo, validatePromo = ctx.validatePromo, clearPromo = ctx.clearPromo;
    var flagAgree = ctx.flagAgree, setStage = ctx.setStage, reveal = ctx.reveal, onSubmit = ctx.onSubmit;

    if (presetsWrap) {
        presetsWrap.addEventListener('click', function (e) {
            var btn = /** @type {Element} */ (e.target).closest('[data-amount]');
            if (btn) setAmount(Number(btn.getAttribute('data-amount')));
        });
    }

    if (promoOpen) {
        promoOpen.addEventListener('click', function () {
            if (promoForm) promoForm.hidden = false;
            renderPromo();
            if (promoInput) promoInput.focus();
        });
    }

    if (promoInput) {
        promoInput.addEventListener('input', function () {
            state.promoCode = promoInput.value.trim();
            setPromoError('');
            recalculate();
        });
        promoInput.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            validatePromo();
        });
    }

    if (promoBtn) promoBtn.addEventListener('click', validatePromo);
    if (promoClear) promoClear.addEventListener('click', clearPromo);

    if (agreeCheckbox) {
        agreeCheckbox.addEventListener('change', function () {
            state.agree = this.checked;
            if (state.agree) flagAgree(false);
            recalculate();
        });
    }

    // Stop at the click: a submit not detached from the wire component gets re-posted and re-renders the form.
    if (submitBtn) {
        submitBtn.addEventListener('click', function (e) {
            var reason = blockingReason();
            if (reason) {
                e.preventDefault();
                reveal(reason);
                return;
            }
            if (state.agree) return;
            e.preventDefault();
            flagAgree(true);
            if (agreeCheckbox) agreeCheckbox.focus({ preventScroll: true });
            if (agreeWrap) agreeWrap.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', function () {
            recalculate();
            var reason = firstStageReason();
            if (reason) reveal(reason); else setStage(2);
        });
    }

    if (backBtn) backBtn.addEventListener('click', function () { setStage(1); });

    root.addEventListener('change', function (e) {
        var target = /** @type {HTMLInputElement} */ (e.target);
        if (target.matches('input[name="gateway"]') && !target.disabled) onGatewayChange(target);
        if (target.matches('[name="currency"]')) onCurrencyChange(target.value);
    });

    if (amountInput) {
        var onAmountCalc = P.debounce(function () {
            state.amount = parseAmount(amountInput.value);
            renderPresets();
            recalculate();
        }, 200);

        amountInput.addEventListener('input', function () {
            var pos = amountInput.selectionStart;
            var before = amountInput.value;
            var formatted = formatAmountDisplay(before);

            if (formatted !== before) {
                amountInput.value = formatted;
                if (pos !== null) {
                    var spacesBefore = (before.slice(0, pos).match(/\s/g) || []).length;
                    var spacesAfter = (formatted.slice(0, pos).match(/\s/g) || []).length;
                    var newPos = Math.max(0, Math.min(formatted.length, pos + (spacesAfter - spacesBefore)));
                    amountInput.setSelectionRange(newPos, newPos);
                }
            }

            onAmountCalc();
        });
    }

    form.addEventListener('submit', onSubmit);

    function init() {
        var cur = /** @type {HTMLInputElement|null} */ (root.querySelector('[name="currency"]:checked') || root.querySelector('[name="currency"]'));
        state.currency = cur ? cur.value : (cfg.currencies[0] || '');

        var group = root.querySelector('[data-lk-gateways="' + state.currency + '"]');
        pickRadio(group ? group.querySelector('input[type="radio"]:checked') : null);

        if (agreeCheckbox) state.agree = agreeCheckbox.checked;

        setStage(1);
        updateGatewayFields(state.gateway);
        renderPresets();
        renderPromo();
        recalculate();
        takeAskedAmount();
    }

    // A sum chosen before the window opened: data-modal-value on the button that opened it, or ?amount= on the page.
    function takeAskedAmount() {
        var dialog = root.closest('dialog');
        var asked = dialog && dialog.dataset.modalValue ? dialog.dataset.modalValue : new URLSearchParams(window.location.search).get('amount');
        if (dialog) delete dialog.dataset.modalValue;
        if (parseAmount(asked) > 0) setAmount(parseAmount(asked));
    }

    // The window stays loaded between openings, so a later opening hands its sum over here.
    var dialogHost = root.closest('dialog');
    if (dialogHost) {
        document.body.addEventListener('modalOpened', function (e) {
            var detail = /** @type {CustomEvent} */ (e).detail || {};
            if (detail.modalElement === dialogHost) takeAskedAmount();
        }, window.Flute && window.Flute.lifetime ? { signal: window.Flute.lifetime(root) } : undefined);
    }

    init();
})();
