// @ts-check

(function () {
    'use strict';

    class OtpInput {
        /**
         * @param {HTMLElement} wrapper
         */
        constructor(wrapper) {
            const container = wrapper.querySelector('.otp-input') || wrapper.querySelector('.input-otp__group');
            const hiddenInput = /** @type {HTMLInputElement|null} */ (wrapper.querySelector('input[type="hidden"]'));
            const legacyInputs = wrapper.querySelectorAll('.otp-input__field');
            const inputs = /** @type {NodeListOf<HTMLInputElement>} */ (legacyInputs.length ? legacyInputs : wrapper.querySelectorAll('.input-otp__slot'));

            if (!container || !hiddenInput || !inputs.length) return;

            this.wrapper = wrapper;
            this.container = container;
            /** @type {HTMLInputElement} */
            this.hiddenInput = hiddenInput;
            /** @type {NodeListOf<HTMLInputElement>} */
            this.inputs = inputs;
        
            this.init();
        }

        init() {
            this.inputs.forEach((input, index) => {
                input.addEventListener('input', (e) => this.handleInput(e, index));
                input.addEventListener('keydown', (e) => this.handleKeydown(e, index));
                input.addEventListener('paste', (e) => this.handlePaste(e));
                // Vendor CSS keys filled/caret on [data-filled] / [data-active] — mirror from native input.
                input.addEventListener('input', () => this.syncStates());
                input.addEventListener('focus', () => { input.select(); input.dataset.active = 'true'; });
                input.addEventListener('blur', () => { delete input.dataset.active; });
            });
            this.syncStates();
        }

        syncStates() {
            this.inputs.forEach((input) => {
                if (input.value !== '') input.dataset.filled = 'true';
                else delete input.dataset.filled;
            });
        }

        /**
         * @param {Event} e
         * @param {number} index
         */
        handleInput(e, index) {
            const target = /** @type {HTMLInputElement|null} */ (e.target);
            if (!target) return;

            const value = target.value.replace(/[^0-9]/g, '');
            target.value = value.slice(-1);
        
            if (value && index < this.inputs.length - 1) {
                this.inputs[index + 1].focus();
            }
        
            this.updateHiddenValue();
        }

        /**
         * @param {KeyboardEvent} e
         * @param {number} index
         */
        handleKeydown(e, index) {
            const target = /** @type {HTMLInputElement|null} */ (e.target);
            if (!target) return;

            if (e.key === 'Backspace' && !target.value && index > 0) {
                this.inputs[index - 1].focus();
            }
            if (e.key === 'ArrowLeft' && index > 0) {
                e.preventDefault();
                this.inputs[index - 1].focus();
            }
            if (e.key === 'ArrowRight' && index < this.inputs.length - 1) {
                e.preventDefault();
                this.inputs[index + 1].focus();
            }
        }

        /**
         * @param {ClipboardEvent} e
         */
        handlePaste(e) {
            e.preventDefault();
            const clipboard = e.clipboardData || /** @type {Window & { clipboardData?: DataTransfer }} */ (window).clipboardData;
            if (!clipboard) return;

            const paste = clipboard.getData('text');
            const digits = paste.replace(/[^0-9]/g, '').slice(0, this.inputs.length);
        
            digits.split('').forEach((digit, i) => {
                if (this.inputs[i]) {
                    this.inputs[i].value = digit;
                }
            });
        
            if (digits.length > 0) {
                const focusIndex = Math.min(digits.length, this.inputs.length - 1);
                this.inputs[focusIndex].focus();
            }
        
            this.updateHiddenValue();
        }

        updateHiddenValue() {
            let value = '';
            this.inputs.forEach(input => value += input.value);
            this.hiddenInput.value = value;
            this.hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    /**
     * @param {Document|Element} [container]
     */
    function initOtpInputs(container = document) {
        container.querySelectorAll('.otp-input-wrapper, .input-otp').forEach(wrapper => {
            if (!(wrapper instanceof HTMLElement)) return;

            if (!wrapper.dataset.otpInitialized) {
                new OtpInput(wrapper);
                wrapper.dataset.otpInitialized = 'true';
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => initOtpInputs());
    document.addEventListener('yoyo:load', (e) => {
        if (e.target instanceof Element) initOtpInputs(e.target);
    });
    document.addEventListener('htmx:load', (e) => {
        if (e.target instanceof Element) initOtpInputs(e.target);
    });
    document.addEventListener('htmx:afterSwap', (e) => {
        if (e.target instanceof Element) initOtpInputs(e.target);
    });

    window.OtpInput = OtpInput;
    window.initOtpInputs = initOtpInputs;
})();
