// @ts-check
/**
 * Flute AI voice input: records with MediaRecorder and transcribes through the subscription. The browser's own recognition is only a fallback for an unreachable service, never for no subscription or quota over.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIVoice) {
        return;
    }

    /** @param {string} message @param {string} [variant] @param {{label: string, href: string}} [action] */
    function toast(message, variant, action) {
        var detail = { message: message, variant: variant || 'danger', action: action };
        var kit = /** @type {any} */ (global).ToastKit;
        if (kit && kit.show) { kit.show(detail); } else { (global.__fluteToasts = global.__fluteToasts || []).push(detail); }
    }

    function mime() {
        var MR = /** @type {any} */ (global).MediaRecorder;
        var options = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/webm', 'audio/mp4'];
        for (var i = 0; i < options.length; i++) {
            if (MR.isTypeSupported && MR.isTypeSupported(options[i])) { return options[i]; }
        }
        return '';
    }

    /**
     * Returns the screen's disposer: a recording still running is dropped and the microphone released.
     * @param {{mic: HTMLElement|null, input: HTMLTextAreaElement, autosize: () => void, glow?: HTMLElement}} opts glow: the box the light rises in (default: the panel's input box)
     * @returns {(() => void) | undefined}
     */
    function init(opts) {
        if (!opts.mic) { return; }
        var mic = opts.mic;
        var input = opts.input;
        var autosize = opts.autosize;
        var backend = /** @type {any} */ (global.FluteAIBackend || {});
        var T = (/** @type {any} */ (global).FluteAIL10n || {}).voice || {};
        var SR = /** @type {any} */ (global).SpeechRecognition || /** @type {any} */ (global).webkitSpeechRecognition;
        var canRecord = !!(global.MediaRecorder && global.navigator.mediaDevices && global.isSecureContext);

        if (!backend.enabled) {
            // The entry stays: it says what turns it on.
            mic.addEventListener('click', function () {
                toast(backend.offerText || T.subscription || '', 'default', backend.offer ? { label: backend.offerAction || T.subscribe || '', href: backend.offer } : undefined);
            });
            return;
        }
        if (!canRecord && !SR) { mic.hidden = true; return; }

        var maxMs = Math.min(600, Math.max(5, Number(backend.voiceMax) || 120)) * 1000;
        var fallback = !canRecord;
        /** @type {any} */ var recorder = null;
        /** @type {any} */ var recognition = null;
        /** @type {Blob[]} */ var chunks = [];
        var timer = 0;
        var disposed = false;
        /** @type {{stream(s: MediaStream | null): void, processing(on: boolean): void, stop(): void} | null} */ var glow = null;

        /** @param {boolean} on */
        function live(on) {
            mic.classList.toggle('is-live', on);
            mic.setAttribute('aria-pressed', on ? 'true' : 'false');
        }

        /** @param {string} text */
        function put(text) {
            text = text.trim();
            if (!text) { return; }
            input.value = (input.value ? input.value.replace(/\s+$/, '') + ' ' : '') + text;
            input.dispatchEvent(new global.Event('input', { bubbles: true }));
            autosize();
            input.focus();
        }

        /** @param {Blob} blob @param {string} type */
        function send(blob, type) {
            var form = new FormData();
            form.append('audio', blob, 'voice.' + (type.indexOf('ogg') !== -1 ? 'ogg' : type.indexOf('mp4') !== -1 ? 'mp4' : 'webm'));
            form.append('language', doc.documentElement.lang || '');
            mic.classList.add('is-busy');
            global.fetch((backend.base || '/admin/ai') + '/transcribe', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': global.Flute ? global.Flute.csrf() : '', 'X-Requested-With': 'XMLHttpRequest' },
                body: form,
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (data) { return { status: r.status, data: data }; });
            }).then(function (res) {
                if (res.status === 200) { put(String(res.data.text || '')); return; }
                var reason = String(res.data.error || '');
                if (res.status === 402) {
                    toast(T.subscription || '', 'default', { label: T.subscribe || '', href: backend.offer || '' });
                } else if (reason === 'consent') {
                    toast(T.consent || '');
                } else if (res.status === 429) {
                    toast(T.quota || '');
                } else if (res.status === 413) {
                    toast(T.too_large || '');
                } else if (res.status === 415 || reason === 'unsupported') {
                    toast(T.unsupported || '');
                } else {
                    unreachable();
                }
            }, unreachable).finally(function () {
                mic.classList.remove('is-busy');
                glowOut();
            });
        }

        // The service could not be reached: from now on this page dictates through the browser, if it can.
        function unreachable() {
            if (SR) { fallback = true; toast(T.fallback || '', 'default'); } else { toast(T.failed || ''); }
        }

        function stopRecording() {
            global.clearTimeout(timer);
            if (recorder && recorder.state !== 'inactive') { recorder.stop(); }
        }

        function startRecording() {
            global.navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                if (disposed) {
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    return;
                }
                var type = mime();
                recorder = new global.MediaRecorder(stream, type ? { mimeType: type } : undefined);
                chunks = [];
                recorder.ondataavailable = function (/** @type {any} */ e) { if (e.data && e.data.size) { chunks.push(e.data); } };
                recorder.onstop = function () {
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    live(false);
                    var kind = recorder.mimeType || type || 'audio/webm';
                    recorder = null;
                    if (chunks.length && !disposed) {
                        if (glow) { glow.stream(null); glow.processing(true); }
                        send(new Blob(chunks, { type: kind }), kind);
                    } else {
                        glowOut();
                    }
                };
                recorder.start();
                live(true);
                var host = glowHost();
                if (global.FluteEffects && host) { glow = global.FluteEffects.voice(host, { stream: stream }); }
                timer = global.setTimeout(stopRecording, maxMs);
            }, function () {
                toast(T.denied || '');
            });
        }

        function glowOut() {
            if (glow) { glow.stop(); glow = null; }
        }

        /** @returns {HTMLElement | null} */
        function glowHost() {
            return opts.glow || /** @type {HTMLElement|null} */ (mic.closest('.flute-aip__box')) || mic.parentElement;
        }

        function stopRecognition() {
            live(false);
            glowOut();
            if (recognition) {
                recognition.onend = null;
                try { recognition.stop(); } catch (e) { /* already stopped */ }
                recognition = null;
            }
        }

        function startRecognition() {
            recognition = new SR();
            recognition.lang = doc.documentElement.lang === 'ru' ? 'ru-RU' : (doc.documentElement.lang || 'en-US');
            recognition.interimResults = false;
            recognition.continuous = true;
            recognition.onresult = function (/** @type {any} */ event) {
                for (var i = event.resultIndex; i < event.results.length; i++) {
                    if (event.results[i].isFinal) { put(event.results[i][0].transcript); }
                }
            };
            recognition.onerror = function (/** @type {any} */ e) {
                if (e && (e.error === 'not-allowed' || e.error === 'service-not-allowed')) { stopRecognition(); }
            };
            recognition.onend = function () { stopRecognition(); };
            try {
                recognition.start();
                live(true);
                var host = glowHost();
                // No stream to measure here: a slow swell stands in for the voice while the browser listens.
                if (global.FluteEffects && host) {
                    glow = global.FluteEffects.voice(host, { level: function () {
                        var t = global.performance.now() / 1000;
                        return 0.35 + 0.25 * Math.sin(t * 2.3) * Math.sin(t * 0.9 + 1);
                    } });
                }
            } catch (e) { stopRecognition(); }
        }

        mic.addEventListener('click', function () {
            if (mic.classList.contains('is-busy')) { return; }
            if (recorder) { stopRecording(); return; }
            if (recognition) { stopRecognition(); return; }
            if (fallback) { startRecognition(); } else { startRecording(); }
        });

        return function () {
            disposed = true;
            stopRecording();
            stopRecognition();
        };
    }

    global.FluteAIVoice = { init: init };
})(window);
