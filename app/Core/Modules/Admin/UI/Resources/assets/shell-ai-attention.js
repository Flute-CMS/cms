// @ts-check
/** Flute AI approval attention: tab title dot, favicon badge, chime, desktop notification and the pulsing topbar button. */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIAttention) {
        return;
    }

    /**
     * @param {NonNullable<Window['FluteAIL10n']>} T
     * @returns {Required<FluteAIAttentionApi>}
     */
    function create(T) {
        var on = false;
        /** @type {string|null} */
        var savedTitle = null;
        /** @type {string|null} */
        var savedFavicon = null;

        /** @param {boolean} active */
        function faviconDot(active) {
            const link = /** @type {HTMLLinkElement|null} */ (doc.querySelector('link[rel~="icon"]'));
            if (!link) { return; }
            if (!active) {
                if (savedFavicon) { link.href = savedFavicon; }
                return;
            }
            savedFavicon = savedFavicon || link.href;
            var img = new Image();
            /** @param {boolean} withBase */
            function draw(withBase) {
                var c = doc.createElement('canvas');
                c.width = 64;
                c.height = 64;
                var ctx = /** @type {CanvasRenderingContext2D} */ (c.getContext('2d'));
                if (withBase) { ctx.drawImage(img, 0, 0, 64, 64); }
                ctx.beginPath();
                ctx.arc(47, 17, 15, 0, Math.PI * 2);
                ctx.fillStyle = '#d97757';
                ctx.fill();
                try { /** @type {HTMLLinkElement} */ (link).href = c.toDataURL('image/png'); } catch (e) {}
            }
            img.onload = function () { draw(true); };
            img.onerror = function () { draw(false); };
            img.src = savedFavicon;
        }

        function chime() {
            try {
                var AC = global.AudioContext || global.webkitAudioContext;
                if (!AC) { return; }
                var actx = new AC();
                var osc = actx.createOscillator();
                var gain = actx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(830, actx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(1245, actx.currentTime + 0.14);
                gain.gain.setValueAtTime(0.0001, actx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.06, actx.currentTime + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.0001, actx.currentTime + 0.55);
                osc.connect(gain);
                gain.connect(actx.destination);
                osc.start();
                osc.stop(actx.currentTime + 0.6);
                setTimeout(function () { try { actx.close(); } catch (e) {} }, 800);
            } catch (e) {}
        }

        /** @param {string} state */
        function status(state) {
            doc.dispatchEvent(new global.CustomEvent('flute:ai-status', { detail: { state: state } }));
        }

        function request() {
            if (on) { return; }
            on = true;
            status('waiting');
            savedTitle = doc.title;
            doc.title = '● ' + savedTitle;
            faviconDot(true);
            var aiBtn = doc.querySelector('.flute-shell__tbtn--ai');
            if (aiBtn) { aiBtn.classList.add('has-attention'); }
            chime();
            if (doc.hidden && 'Notification' in global && Notification.permission === 'granted') {
                try {
                    var note = new Notification('Flute AI', { body: T.needApproval, tag: 'flute-ai-approval' });
                    note.onclick = function () { global.focus(); note.close(); };
                } catch (e) {}
            }
        }
        function release() {
            if (!on) { return; }
            on = false;
            status('resumed');
            if (savedTitle !== null) { doc.title = savedTitle; savedTitle = null; }
            faviconDot(false);
            var aiBtn = doc.querySelector('.flute-shell__tbtn--ai');
            if (aiBtn) { aiBtn.classList.remove('has-attention'); }
        }

        /** A background run finished while the operator was elsewhere: one-shot, the dot clears once the tab or panel is looked at. */
        /**
         * @param {string} body
         * @param {{ quiet?: boolean }} [opts]
         */
        function announce(body, opts) {
            var quiet = opts && opts.quiet;
            if (!quiet) { chime(); }
            if (!on) {
                var aiBtn = doc.querySelector('.flute-shell__tbtn--ai');
                if (aiBtn) { aiBtn.classList.add('has-attention'); }
                if (savedTitle === null) {
                    savedTitle = doc.title;
                    doc.title = '● ' + savedTitle;
                    faviconDot(true);
                }
                var clear = function () {
                    doc.removeEventListener('visibilitychange', clear);
                    global.removeEventListener('focus', clear);
                    if (on) { return; }
                    if (savedTitle !== null) { doc.title = savedTitle; savedTitle = null; }
                    faviconDot(false);
                    var btn = doc.querySelector('.flute-shell__tbtn--ai');
                    if (btn) { btn.classList.remove('has-attention'); }
                };
                doc.addEventListener('visibilitychange', clear);
                global.addEventListener('focus', clear);
            }
            if ('Notification' in global && Notification.permission === 'granted') {
                try {
                    var note = new Notification('Flute AI', { body: body || '', tag: 'flute-ai-run' });
                    note.onclick = function () { global.focus(); note.close(); };
                } catch (e) {}
            }
        }

        /** Ask once, on a real user gesture (sending a message). */
        function ask() {
            if (!('Notification' in global) || Notification.permission !== 'default') { return; }
            try { Notification.requestPermission(); } catch (e) {}
        }

        return { request: request, release: release, announce: announce, ask: ask };
    }

    global.FluteAIAttention = { create: create };
})(window);
