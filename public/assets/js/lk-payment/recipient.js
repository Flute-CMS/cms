// @ts-check
(function () {
    'use strict';

    /**
     * Guest recipient: resolved on the server into a masked preview; the purchase resolves it again.
     *
     * @param {HTMLElement} root
     * @param {any} cfg
     * @param {() => void} onChange
     */
    function initRecipient(root, cfg, onChange) {
        const P = window.FlutePayment;
        var section = root.querySelector('[data-lk-recipient]');
        /** @type {HTMLInputElement|null} */
        var input = root.querySelector('#lk-recipient');
        /** @type {HTMLInputElement|null} */
        var typeInput = root.querySelector('input[name="recipientType"]');
        /** @type {HTMLElement|null} */
        var editEl = root.querySelector('[data-lk-recipient-edit]');
        var hintEl = root.querySelector('[data-lk-recipient-hint]');
        /** @type {HTMLElement|null} */
        var foundEl = root.querySelector('[data-lk-recipient-found]');
        /** @type {HTMLImageElement|null} */
        var avatarEl = root.querySelector('[data-lk-recipient-avatar]');
        var nameEl = root.querySelector('[data-lk-recipient-name]');
        var typeEl = root.querySelector('[data-lk-recipient-type]');
        var changeBtn = root.querySelector('[data-lk-recipient-change]');

        var state = { type: '', value: '', found: false, name: '' };
        var seq = 0;

        if (!section || !input || !P) {
            return { state: function () { return state; }, data: function () { return {}; } };
        }

        /** @type {Record<string, {label?: string, placeholder?: string, hint?: string}>} */
        var targets = JSON.parse(section.getAttribute('data-lk-recipient-targets') || '{}');

        function currentTarget() {
            return targets[currentType()] || null;
        }

        function currentType() {
            return typeInput ? typeInput.value : '';
        }

        var initialHint = hintEl ? hintEl.textContent || '' : '';

        function defaultHint() {
            var target = currentTarget();
            return target ? (target.hint || '') : initialHint;
        }

        /**
         * @param {'idle'|'loading'|'found'|'missing'} mode
         * @param {string=} text
         */
        function render(mode, text) {
            if (!section) return;
            section.setAttribute('data-state', mode);
            if (foundEl) foundEl.hidden = mode !== 'found';
            if (editEl) editEl.hidden = mode === 'found';
            if (hintEl) hintEl.textContent = mode === 'idle' ? defaultHint() : (text || '');
        }

        function lookup() {
            var value = input ? input.value.trim() : '';
            state.type = currentType();
            state.value = value;
            state.found = false;
            state.name = '';

            if (!value) {
                render('idle');
                onChange();
                return;
            }

            if (!P) return;
            var ticket = ++seq;
            render('loading', cfg.i18n.recipient_searching || '…');
            onChange();

            P.wireDispatch(cfg, 'recipient', { recipientType: state.type, recipient: value })
                .then(function (response) {
                    if (ticket !== seq) return;
                    if (response.status === 429) {
                        render('missing', cfg.i18n.recipient_too_many || '');
                        return;
                    }
                    var payload = P.parseTriggerHeader(response)['flute:lk.recipient'] || {};
                    if (payload.found) {
                        state.found = true;
                        state.name = String(payload.name || '');
                        if (nameEl) nameEl.textContent = state.name;
                        var target = currentTarget();
                        if (typeEl) typeEl.textContent = target ? target.label || '' : '';
                        if (avatarEl) {
                            avatarEl.hidden = !payload.avatar;
                            if (payload.avatar) avatarEl.src = String(payload.avatar);
                        }
                        render('found');
                    } else {
                        render('missing', String(payload.message || ''));
                    }
                })
                .catch(function () {
                    if (ticket === seq) render('missing', '');
                })
                .then(function () {
                    if (ticket === seq) onChange();
                });
        }

        var debounced = P.debounce(lookup, 450);

        input.addEventListener('input', function () {
            state.found = false;
            debounced();
            onChange();
        });

        if (typeInput) {
            typeInput.addEventListener('change', function () {
                var target = currentTarget();
                if (input && target) input.placeholder = target.placeholder || '';
                lookup();
            });
        }

        if (changeBtn) {
            changeBtn.addEventListener('click', function () {
                state.found = false;
                render('idle');
                onChange();
                if (input) {
                    input.focus();
                    input.select();
                }
            });
        }

        state.type = currentType();
        render('idle');

        return {
            state: function () { return state; },
            data: function () { return { recipientType: state.type, recipient: state.value }; }
        };
    }

    window.FlutePayment = Object.assign(/** @type {NonNullable<Window['FlutePayment']>} */ (window.FlutePayment || {}), { initRecipient: initRecipient });
})();
