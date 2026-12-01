// @ts-check
/* FluteEffects: the voice glow. The beam is CSS only (kit fx.css). */
(function () {
    'use strict';

    if (window.FluteEffects) return;

    function still() {
        return matchMedia('(prefers-reduced-motion: reduce)').matches
            || !!document.querySelector('[data-reduced-motion="true"]');
    }

    var SWEEP_IN = 0.6, SWEEP_OUT = 0.5, SWEEP_TURN = 2.6, HELD = 0.7;
    var LOBES = [{ x: 0, w: 74 }, { x: -40, w: 56 }, { x: 40, w: 56 }, { x: -80, w: 46 }, { x: 80, w: 46 }];
    var RING = 200;

    /** @param {number} x */
    function ease(x) {
        x = Math.max(0, Math.min(1, x));
        return x * x * (3 - 2 * x);
    }

    /** @param {number} from @param {number} to @param {number} dt @param {number} rise @param {number} fall */
    function follow(from, to, dt, rise, fall) {
        return from + (to - from) * (1 - Math.exp(-dt / (to > from ? rise : fall)));
    }

    /**
     * Coloured light rising from the bottom edge of host. It follows a microphone stream, or a 0-1 level without one;
     * processing(true) gathers it into one beam that sweeps the edge until processing(false) lets it go.
     * @param {HTMLElement} host
     * @param {{stream?: MediaStream | null, level?: number | (() => number)}} [opts]
     */
    function voice(host, opts) {
        var o = opts || {};
        var el = document.createElement('i');
        el.className = 'fx-voice';
        el.setAttribute('aria-hidden', 'true');
        el.appendChild(document.createElement('i'));
        host.classList.add('fx-voice-host');
        host.appendChild(el);

        var Ctx = window.AudioContext || /** @type {any} */ (window).webkitAudioContext;
        /** @type {AudioContext | null} */ var audio = null;
        /** @type {AnalyserNode | null} */ var analyser = null;
        /** @type {MediaStreamAudioSourceNode | null} */ var source = null;
        var wave = new Float32Array(1024), spectrum = new Uint8Array(512);
        var level = 0, bands = [0, 0, 0], phase = 0, last = 0, raf = 0, seen = true, stopped = false;
        var sweep = { on: false, at: 0, until: 0, gather: 0, offset: 0 };

        /** @param {MediaStream | null} s */
        function listenTo(s) {
            if (source) { source.disconnect(); source = null; }
            if (!s || !Ctx) return;
            audio = audio || new Ctx();
            if (!analyser) {
                analyser = audio.createAnalyser();
                analyser.fftSize = 1024;
                analyser.smoothingTimeConstant = 0.5;
            }
            source = audio.createMediaStreamSource(s);
            source.connect(analyser);
            if (audio.state === 'suspended') audio.resume();
        }

        /** @returns {number[]} level, then low / mid / high */
        function sample() {
            if (source && analyser) {
                analyser.getFloatTimeDomainData(wave);
                var sum = 0;
                for (var i = 0; i < wave.length; i++) sum += wave[i] * wave[i];
                analyser.getByteFrequencyData(spectrum);
                var hz = analyser.context.sampleRate / analyser.fftSize;
                var out = [Math.min(1, Math.sqrt(sum / wave.length) * 15)];
                [[80, 300], [300, 2000], [2000, 6000]].forEach(function (r) {
                    var a = Math.floor(r[0] / hz), b = Math.min(spectrum.length - 1, Math.ceil(r[1] / hz)), e = 0;
                    for (var k = a; k <= b; k++) e += spectrum[k];
                    out.push(Math.min(1, e / (b - a + 1) / 255 * 5));
                });
                return out;
            }
            var v = typeof o.level === 'function' ? o.level() : (o.level || 0);
            var t = performance.now() / 1000;
            return [v, v, v * (0.75 + 0.25 * Math.sin(t * 9)), v * (0.6 + 0.4 * Math.sin(t * 13 + 2))];
        }

        // The beam travels a fixed share of the edge whatever the host's width.
        function reach() {
            var w = el.clientWidth;
            return Math.max(0, w / 2 - Math.max(64, w * 0.16));
        }

        /** @param {number} t */
        function motion(t) {
            if (sweep.on) {
                var k = t - sweep.at;
                var g = ease(k / SWEEP_IN);
                var turn = 2 * Math.PI * k / SWEEP_TURN;
                sweep.gather = g;
                sweep.offset = reach() * Math.sin(turn) * g;
                return { gather: g, offset: sweep.offset, stretch: Math.abs(Math.cos(turn)) * g };
            }
            var r = t < sweep.until ? 1 - ease(1 - (sweep.until - t) / SWEEP_OUT) : 0;
            return { gather: sweep.gather * r, offset: sweep.offset * r, stretch: 0 };
        }

        /** @param {number} t @param {number} dt */
        function paint(t, dt) {
            var s = sample();
            level = follow(level, s[0], dt, 0.12, 0.6);
            for (var b = 0; b < 3; b++) bands[b] = follow(bands[b], s[b + 1], dt, 0.12, 0.7);
            var m = motion(t);
            var breath = 0.18 * (0.5 + 0.5 * Math.sin(t * 2 * Math.PI / 5.2));
            var lit = Math.max(level + (1 - level) * breath, HELD * m.gather);
            phase = (phase + 48 * lit * dt) % RING;
            var narrow = 1 - 0.6 * m.gather;
            var css = el.style;
            css.setProperty('--fx-level', lit.toFixed(3));
            css.setProperty('--fx-cx', m.offset.toFixed(1) + 'px');
            css.setProperty('--fx-w', ((0.85 + 1.05 * lit) * (1 + 0.3 * m.stretch) * (1 - 0.4 * m.gather)).toFixed(3));
            css.setProperty('--fx-hue', (20 * Math.sin(t * 2 * Math.PI / 12)).toFixed(1) + 'deg');
            LOBES.forEach(function (lobe, i) {
                var x = ((lobe.x + phase + RING * 1.5) % RING) - RING / 2;
                var edge = 1 - Math.pow(x / (RING / 2 + 4), 2);
                var band = i === 0 ? bands[0] : i < 3 ? bands[1] : bands[2];
                css.setProperty('--fx-x' + i, (x * narrow).toFixed(1) + 'px');
                css.setProperty('--fx-l' + i, (Math.max(0, edge) * (0.6 + 0.7 * band)).toFixed(3));
            });
        }

        /** @param {number} now */
        function tick(now) {
            raf = 0;
            if (!el.isConnected) { off(); return; }
            var dt = last ? Math.min(0.05, (now - last) / 1000) : 1 / 60;
            last = now;
            paint(now / 1000, dt);
            run();
        }
        function run() {
            if (raf || !seen || document.hidden) { last = 0; return; }
            raf = requestAnimationFrame(tick);
        }
        function off() {
            if (raf) cancelAnimationFrame(raf);
            raf = 0;
            io.disconnect();
            document.removeEventListener('visibilitychange', run);
            if (source) source.disconnect();
            if (audio) audio.close();
            audio = null;
            source = null;
            el.remove();
            if (!host.querySelector(':scope > .fx-voice')) host.classList.remove('fx-voice-host');
        }

        var io = new IntersectionObserver(function (entries) {
            seen = entries[entries.length - 1].isIntersecting;
            if (!still()) run();
        });
        listenTo(o.stream || null);
        if (still()) {
            level = 0.4;
            bands = [0.4, 0.4, 0.4];
            paint(0, 0);
        } else {
            io.observe(el);
            document.addEventListener('visibilitychange', run);
            run();
        }
        requestAnimationFrame(function () { el.classList.add('is-on'); });

        /** @param {boolean} on */
        function processing(on) {
            if (on === sweep.on) return;
            sweep.on = on;
            if (on) sweep.at = performance.now() / 1000;
            else sweep.until = performance.now() / 1000 + SWEEP_OUT;
        }

        return {
            /** @param {MediaStream | null} s */
            stream: listenTo,
            processing: processing,
            stop: function () {
                if (stopped) return;
                stopped = true;
                var settle = sweep.on ? SWEEP_OUT * 1000 : 0;
                processing(false);
                setTimeout(function () {
                    el.classList.remove('is-on');
                    setTimeout(off, 500);
                }, settle);
            },
        };
    }

    window.FluteEffects = { voice: voice };
})();
