// @ts-check
(function () {
    'use strict';

    /**
     * Gateway widget in a window over the top-up form; the balance counts as topped up only when the invoice says so.
     */
    var READY_MS = 20000;
    var POLL_MS = 3000;
    var POLL_LIMIT = 60;

    var P = window.FlutePayment;
    if (!P) return;

    /**
     * @param {string} payUrl the invoice's ordinary payment page
     * @param {{ onClosed?: () => void }} [hooks]
     */
    function openWidget(payUrl, hooks) {
        var dialog = /** @type {HTMLDialogElement | null} */ (
            document.querySelector('#lk-app #lk-widget') || document.getElementById('lk-widget')
        );
        // Out of the top-up window: its styles and a wire re-render of the form must not reach the frame.
        if (dialog && dialog.parentNode !== document.body) {
            document.querySelectorAll('body > #lk-widget').forEach(function (old) { old.remove(); });
            document.body.appendChild(dialog);
        }
        var found = dialog ? dialog.querySelector('[data-lk-widget]') : null;
        var holder = found ? found.querySelector('[data-lk-widget-frame]') : null;
        var open = window.openModal;
        var close = window.closeModal;
        if (!dialog || !found || !holder || !open || !close) {
            window.location.href = payUrl;
            return;
        }
        var box = found;
        var closeDialog = close;

        var base = payUrl.split('#')[0];
        var statusUrl = base.split('?')[0].replace(/\/$/, '') + '/status';
        var successUrl = box.getAttribute('data-success') || '';
        var transaction = base.split('?')[0].split('/').pop() || '';
        var finished = false;
        /** @type {number | undefined} */ var readyTimer;
        /** @type {number | undefined} */ var pollTimer;
        var polls = 0;

        var frame = document.createElement('iframe');
        frame.className = 'lk-widget__iframe';
        frame.title = box.getAttribute('data-title') || '';
        frame.setAttribute('allow', 'payment *');
        frame.src = base + (base.indexOf('?') === -1 ? '?' : '&') + 'widget=1';
        holder.textContent = '';
        holder.appendChild(frame);

        /** @param {string} state */
        function setState(state) {
            box.setAttribute('data-state', state);
            box.querySelectorAll('[data-lk-widget-state]').forEach(function (el) {
                /** @type {HTMLElement} */ (el).hidden = el.getAttribute('data-lk-widget-state') !== state;
            });
            /** @type {HTMLElement} */ (holder).hidden = state !== 'loading' && state !== 'open';
        }

        function cleanup() {
            finished = true;
            window.clearTimeout(readyTimer);
            window.clearTimeout(pollTimer);
            window.removeEventListener('message', onMessage);
            if (frame.parentNode) frame.parentNode.removeChild(frame);
        }

        function fallback() {
            if (finished) return;
            cleanup();
            window.location.href = payUrl;
        }

        function poll() {
            if (finished) return;
            polls++;
            fetch(statusUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (finished) return;
                    if (data && data.paid) {
                        window.clearTimeout(readyTimer);
                        if (frame.parentNode) frame.parentNode.removeChild(frame);
                        window.removeEventListener('message', onMessage);
                        setState('done');
                        return;
                    }
                    if (polls >= POLL_LIMIT) { setState('slow'); return; }
                    pollTimer = window.setTimeout(poll, POLL_MS);
                })
                .catch(function () {
                    if (!finished) pollTimer = window.setTimeout(poll, POLL_MS);
                });
        }

        /** @param {MessageEvent} e */
        function onMessage(e) {
            if (e.origin !== window.location.origin || e.source !== frame.contentWindow) return;
            var state = e.data && typeof e.data === 'object' ? e.data.fluteWidget : null;
            if (state === 'ready') {
                window.clearTimeout(readyTimer);
                setState('open');
            } else if (state === 'paid') {
                window.clearTimeout(readyTimer);
                setState('waiting');
                if (!pollTimer) poll();
            } else if (state === 'closed') {
                closeDialog('lk-widget');
            } else if (state === 'failed') {
                fallback();
            }
        }

        function onClose() {
            dialog && dialog.removeEventListener('close', onClose);
            var done = box && box.getAttribute('data-state') === 'done';
            cleanup();
            if (done) {
                window.location.reload();
                return;
            }
            if (hooks && hooks.onClosed) hooks.onClosed();
        }

        var link = box.querySelector('[data-lk-widget-status]');
        if (link) link.setAttribute('href', successUrl + (successUrl.indexOf('?') === -1 ? '?' : '&') + 'invoice=' + encodeURIComponent(transaction));

        // A widget that sends the payer back to our return page inside the frame has finished.
        frame.addEventListener('load', function () {
            var href = '';
            try { href = frame.contentWindow ? frame.contentWindow.location.href : ''; } catch (e) { return; }
            if (!finished && href && href !== 'about:blank' && href.indexOf('widget=1') === -1) {
                window.clearTimeout(readyTimer);
                setState('waiting');
                if (!pollTimer) poll();
            }
        });

        window.addEventListener('message', onMessage);
        dialog.addEventListener('close', onClose);
        // A blocked or unreachable library never says "ready": the ordinary page takes over.
        readyTimer = window.setTimeout(fallback, READY_MS);
        setState('loading');
        open('lk-widget');
    }

    P.openWidget = openWidget;
})();
