// @ts-check
/* Step lookups and validation shared with steps.js, which loads after this one. */
(() => {
    'use strict';

    if (window.__fluteStepsKit) return;

    /** @param {FrameRequestCallback} cb */
    const raf = (cb) => requestAnimationFrame(cb);

    /** @param {Element | null | undefined} el */
    const getContainer = (el) => el?.closest('.steps-container');

    /** @param {Element | null | undefined} container */
    const getStepsId = (container) =>
        container?.getAttribute('data-steps-id') || 'default';

    /** @param {Element | null | undefined} container */
    const isLinear = (container) =>
        container?.getAttribute('data-steps-linear') === 'true';

    /**
     * @param {Element | null | undefined} container
     * @returns {Element[]}
     */
    const getStepItems = (container) => {
        if (!container) return [];
        return Array.from(container.querySelectorAll('.steps-list > .step-item'));
    };

    /** @param {Element[]} items */
    const getActiveIndex = (items) =>
        items.findIndex((item) => item.classList.contains('active'));

    /**
     * @param {Element | null | undefined} container
     * @param {string | null | undefined} stepId
     * @returns {Element | null}
     */
    const getStepPanel = (container, stepId) => {
        if (!container || !stepId) return null;
        const content = container.querySelector('.steps-content');
        if (!content) return null;
        try {
            return (
                content.querySelector(`:scope > #${CSS.escape(stepId)}`) ||
                content.querySelector(`#${CSS.escape(stepId)}`)
            );
        } catch (_) {
            return content.querySelector('#' + stepId);
        }
    };

    /** @param {Element | null | undefined} container */
    const updateProgress = (container) => {
        if (!container?.classList.contains('steps--progress')) return;
        const items = getStepItems(container);
        if (items.length < 2) return;

        const activeIdx = getActiveIndex(items);
        const completedCount = items.filter((i) =>
            i.classList.contains('completed'),
        ).length;

        const furthest = Math.max(activeIdx, completedCount);
        const pct = (furthest / (items.length - 1)) * 100;

        /** @type {HTMLElement | null} */ (container
            .querySelector('.steps-nav'))
            ?.style.setProperty('--steps-progress', pct + '%');
    };

    /** @param {Element | null | undefined} container */
    const updateLinearLocks = (container) => {
        if (!isLinear(container)) return;
        const items = getStepItems(container);
        const activeIdx = getActiveIndex(items);

        items.forEach((item, i) => {
            const trigger = item.querySelector('.step-item__trigger');
            if (!trigger) return;

            const isCompleted = item.classList.contains('completed');
            const isActive = item.classList.contains('active');
            const isNext = i === activeIdx + 1;

            if (isCompleted || isActive || isNext) {
                item.classList.remove('is-locked');
                trigger.removeAttribute('disabled');
                trigger.removeAttribute('aria-disabled');
            } else {
                item.classList.add('is-locked');
                trigger.setAttribute('disabled', '');
                trigger.setAttribute('aria-disabled', 'true');
            }
        });
    };

    /** @param {Element | null} el */
    const shakeEl = (el) => {
        if (!el) return;
        const wrapper = el.closest('[data-field], .input-wrapper, .form-field') || el.parentElement;
        if (!wrapper) return;
        wrapper.classList.add('steps-field--error');
        setTimeout(() => wrapper.classList.remove('steps-field--error'), 1500);
    };

    /** @param {string} message */
    const notifyError = (message) => {
        const notyf = /** @type {FluteNotyf | undefined} */ (window.notyf);
        if (notyf) notyf.error(message);
    };

    // data-steps-validate: empty/true = HTML5 required fields; value = window[fn](panel).
    /** @param {Element | null | undefined} panel */
    const validatePanel = (panel) => {
        if (!panel) return true;

        const attr = panel.getAttribute('data-steps-validate');
        if (attr === null) return true;

        if (attr && attr !== '' && attr !== 'true') {
            const fn = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window))[attr];
            if (typeof fn === 'function') {
                const result = fn(panel);
                if (result === true) return true;
                if (typeof result === 'string' && result) {
                    notifyError(result);
                }
                return false;
            }
        }

        const inputs = /** @type {NodeListOf<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>} */ (panel.querySelectorAll('input[required], textarea[required], select[required]'));
        /** @type {HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement | null} */
        let firstInvalid = null;

        for (let i = 0; i < inputs.length; i++) {
            const input = inputs[i];
            if (input.disabled || input.type === 'hidden') continue;
            if (input.closest('.step-panel') !== panel) continue;

            if (!input.checkValidity()) {
                shakeEl(input);
                if (!firstInvalid) firstInvalid = input;

                const msg = input.getAttribute('data-steps-error');
                if (msg) notifyError(msg);
            }
        }

        if (firstInvalid) {
            firstInvalid.focus();
            return false;
        }

        return true;
    };

    window.__fluteStepsKit = { raf, getContainer, getStepsId, isLinear, getStepItems, getActiveIndex, getStepPanel, updateProgress, updateLinearLocks, validatePanel };
})();
