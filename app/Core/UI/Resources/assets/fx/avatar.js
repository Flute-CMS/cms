// @ts-check
/* FluteBotAvatar: the plush bot of the vendored bot-avatars engine (loaded on first use) in Flute's own outlines, on one shared 30 fps loop. */
(function () {
    'use strict';

    if (window.FluteBotAvatar) return;

    /** @typedef {'default' | 'working' | 'thinking' | 'sleeping' | 'happy' | 'alert' | 'error'} FluteBotAvatarState */
    var STATES = ['working', 'sleeping', 'happy', 'alert', 'error'];
    /**
     * @typedef {{
     *   BOT_AVATAR_OVERSCAN: number, BOT_AVATAR_RISE: number,
     *   BotAvatarSim: new (seed: number, state: string) => { pose: Record<string, any>, update(dt: number): void, setState(s: string): void, setPointer(x: number, y: number, s: number): void, poke(): void, quiet(): void },
     *   botAvatarPresets: Record<string, { color: string, face: string, faceX: number, faceY: number, faceScale: number, brightness?: number, saturation?: number }>,
     *   botAvatarShapes: Record<string, string>, botAvatarParts: Record<string, string>, botAvatarFurDefaults: Record<string, number>,
     *   drawBotAvatarFrame(ctx: CanvasRenderingContext2D, size: number, pose: Record<string, any>, opts: Record<string, any>): void,
     *   restPose(state: string): Record<string, any>,
     *   autoInk(color: string): string, shade(color: string, light: number, sat: number): string, vividColor(color: string, k: number): string,
     *   takeBakePending(): boolean, isBaking(): boolean, onBakeDone(fn: () => void): () => void, bakeEagerly(on: boolean): void,
     *   warmBotAvatarPlastic(type: string, path: Path2D, devicePx: number, depth: number, fabric: boolean): void
     * }} FluteBotAvatarLib
     */

    /** @param {number} x1 @param {number} y1 @param {number} x2 @param {number} y2 @param {number} r */
    function capsule(x1, y1, x2, y2, r) {
        var a = Math.atan2(y2 - y1, x2 - x1) + Math.PI / 2;
        var dx = Math.cos(a) * r, dy = Math.sin(a) * r;
        return 'M' + (x1 + dx) + ' ' + (y1 + dy) + 'L' + (x2 + dx) + ' ' + (y2 + dy) + 'A' + r + ' ' + r + ' 0 0 0 ' + (x2 - dx) + ' ' + (y2 - dy)
            + 'L' + (x1 - dx) + ' ' + (y1 - dy) + 'A' + r + ' ' + r + ' 0 0 0 ' + (x1 + dx) + ' ' + (y1 + dy) + 'Z';
    }
    var wave = [];
    for (var k = 0; k < 72; k++) {
        var th = k / 72 * Math.PI * 2, rr = 37 + 3.5 * Math.cos(th * 7);
        wave.push((k ? 'L' : 'M') + (50 + Math.cos(th) * rr).toFixed(2) + ' ' + (52 + Math.sin(th) * rr).toFixed(2));
    }
    var ROUND = 'M86 52A36 36 0 1 1 14 52A36 36 0 1 1 86 52Z';
    /* Round bodies with something of their own; parts are drawn as separate plush pieces that turn with the head. */
    var KINDS = /** @type {Record<string, {d: string, parts?: string}>} */ ({
        spark: { d: ROUND },
        flute: { d: ROUND, parts: capsule(38, 22, 30, 4, 4.5) + capsule(62, 22, 70, 4, 4.5) },
        bloom: { d: wave.join('') + 'Z' },
    });

    var libs = /** @type {{avatars?: string}} */ ({});
    var config = document.getElementById('flute-fx-libs');
    if (config) {
        try { libs = JSON.parse(config.textContent || '{}'); } catch (e) { libs = {}; }
    }
    /** @type {Promise<FluteBotAvatarLib> | null} */
    var lib = null;
    function load() {
        if (!libs.avatars) return Promise.reject(new Error('bot-avatars: no library URL'));
        lib = lib || /** @type {Promise<FluteBotAvatarLib>} */ (import(libs.avatars));
        return lib.catch(function (e) { lib = null; throw e; });
    }

    var STAR = 'M79 2Q81 15 94 17Q81 19 79 32Q77 19 64 17Q77 15 79 2Z', STAR_STEPS = 6;
    /* The engine bakes a part's form once per key (index/count in the list), so the star grows in whole steps, each with its own key: empty parts before it shift its index. */
    /** @type {(Path2D[] | undefined)[]} */
    var starSteps = [];
    /** @param {number} step */
    function starParts(step) {
        if (!step) return undefined;
        if (!starSteps[step]) {
            var star = new Path2D();
            star.addPath(new Path2D(STAR), new DOMMatrix().translate(70, 26).scale(step / STAR_STEPS).translate(-70, -26));
            var list = [];
            for (var i = 0; step < STAR_STEPS && i < step; i++) list.push(new Path2D());
            list.push(star);
            starSteps[step] = list;
        }
        return starSteps[step];
    }

    var STEP = 1 / 30;
    var APPEAR = 0.55;
    /** @type {Set<(dt: number) => void>} */
    var live = new Set();
    var raf = 0, last = 0, due = 0;
    /** @param {number} now */
    function loop(now) {
        raf = 0;
        due += last ? (now - last) / 1000 : STEP;
        last = now;
        if (due >= STEP - 0.004) {
            var dt = Math.min(due, 0.1);
            due = 0;
            live.forEach(function (frame) { frame(dt); });
        }
        if (live.size && !document.hidden) raf = requestAnimationFrame(loop);
    }
    function wake() {
        if (raf || !live.size || document.hidden) return;
        last = 0;
        raf = requestAnimationFrame(loop);
    }
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { wake(); return; }
        if (raf) cancelAnimationFrame(raf);
        raf = 0;
    });

    var pointer = { x: NaN, y: NaN };
    document.addEventListener('pointermove', function (e) { pointer.x = e.clientX; pointer.y = e.clientY; }, { passive: true });
    function forget() { pointer.x = pointer.y = NaN; }
    document.documentElement.addEventListener('pointerleave', forget);
    window.addEventListener('blur', forget);

    function still() {
        return matchMedia('(prefers-reduced-motion: reduce)').matches
            || !!document.querySelector('[data-reduced-motion="true"]');
    }

    var probe = /** @type {CanvasRenderingContext2D} */ (document.createElement('canvas').getContext('2d', { willReadFrequently: true }));
    /** Any CSS colour, tokens included, as the #rrggbb the library parses. @param {HTMLElement} host @param {string} value */
    function hex(host, value) {
        var tmp = document.createElement('i');
        tmp.style.color = value;
        host.appendChild(tmp);
        probe.clearRect(0, 0, 1, 1);
        probe.fillStyle = getComputedStyle(tmp).color;
        tmp.remove();
        probe.fillRect(0, 0, 1, 1);
        var d = probe.getImageData(0, 0, 1, 1).data;
        return '#' + [d[0], d[1], d[2]].map(function (c) { return c.toString(16).padStart(2, '0'); }).join('');
    }

    /** @param {number} t */
    function backOut(t) {
        var c = 1.4;
        return 1 + (c + 1) * Math.pow(t - 1, 3) + c * Math.pow(t - 1, 2);
    }

    /** @param {unknown} s @returns {FluteBotAvatarState} */
    function norm(s) {
        if (s === 'thinking') return 'working';
        return STATES.indexOf(String(s)) >= 0 ? /** @type {FluteBotAvatarState} */ (s) : 'default';
    }

    /** @typedef {{el: HTMLCanvasElement, state(s: FluteBotAvatarState): void, spark(on: boolean): void, destroy(opts?: {animate?: boolean}): void}} FluteBotAvatarHandle */
    /** @type {WeakMap<HTMLElement, FluteBotAvatarHandle>} */
    var mounted = new WeakMap();
    /* A swap (htmx outerHTML, a morph that drops the canvas) redraws the same bot: it comes back without the entrance. */
    var gone = { at: -Infinity, state: '' };

    /**
     * @param {HTMLElement} host
     * @param {{type?: string, state?: FluteBotAvatarState, size?: number, color?: string, label?: string}} [opts]
     * @returns {FluteBotAvatarHandle}
     */
    function mount(host, opts) {
        var o = opts || {};
        var known = mounted.get(host);
        if (known) {
            if (known.el.parentNode === host) {
                if (o.state) known.state(o.state);
                return known;
            }
            known.destroy();
        }
        var d = host.dataset;
        var kind = KINDS[o.type || d.botAvatar || ''] ? String(o.type || d.botAvatar) : 'spark';
        var size = Number(o.size || d.size) || 64;
        var label = o.label || d.label || '';
        var color = o.color || d.color || '';
        var current = norm(o.state || d.state);
        var calm = still();
        var again = !calm && performance.now() - gone.at < 1500;

        var canvas = document.createElement('canvas');
        canvas.className = 'fx-bot';
        if (getComputedStyle(host).position === 'static') host.style.position = 'relative';
        canvas.style.cssText = 'position:absolute;left:50%;top:50%;display:block;max-width:none;max-height:none;'
            + (again ? '' : 'opacity:0;filter:blur(6px);transition:opacity .3s ease-out,filter .35s ease-out');
        if (label) {
            canvas.setAttribute('role', 'img');
            canvas.setAttribute('aria-label', label);
        } else {
            canvas.setAttribute('aria-hidden', 'true');
        }
        host.appendChild(canvas);
        var fallback = /** @type {HTMLElement | null} */ (host.querySelector('[data-bot-avatar-fallback]'));
        var zone = /** @type {HTMLElement | null} */ (host.closest('[data-bot-avatar-zone]')) || host.parentElement;

        var dpr = Math.min(2, window.devicePixelRatio || 1);
        var ctx = canvas.getContext('2d');
        /** @type {FluteBotAvatarLib | null} */ var mod = null;
        /** @type {InstanceType<FluteBotAvatarLib['BotAvatarSim']> | null} */ var sim = null;
        /** @type {Record<string, any> | null} */ var look = null;
        var dead = false, seen = false, shown = false, eager = false, appear = calm || again ? 1 : 0, leave = 0;
        var hasStar = kind === 'spark', sparkTo = current === 'working' ? 1 : 0, sparkAt = sparkTo, sparkStep = -1;
        /** @type {(() => void) | null} */ var unbake = null;
        var giveUp = 0;

        /** @param {Record<string, any>} pose */
        function draw(pose) {
            if (!ctx || !mod || !look) return;
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            mod.drawBotAvatarFrame(ctx, size, pose, look);
        }

        function show() {
            if (shown) return;
            shown = true;
            clearTimeout(giveUp);
            if (eager && mod) mod.bakeEagerly(false);
            eager = false;
            canvas.style.opacity = '1';
            canvas.style.filter = 'none';
            if (fallback) fallback.hidden = true;
        }

        /* The first frames of a plush body stand in smooth while its form bakes on idle time; the canvas waits for the bake. */
        function settle() {
            if (!mod) return;
            if (!mod.takeBakePending() && !mod.isBaking()) { show(); return; }
            if (calm && !unbake) {
                unbake = mod.onBakeDone(function () {
                    if (unbake) unbake();
                    unbake = null;
                    paintStill();
                });
            }
        }

        function paintStill() {
            if (!mod || dead) return;
            draw(mod.restPose(current));
            settle();
        }

        /** @param {number} dt */
        function frame(dt) {
            if (!canvas.isConnected) { destroy(); return; }
            if (!sim || !mod) return;
            aim();
            if (sparkAt !== sparkTo) sparkAt = sparkTo > sparkAt ? Math.min(sparkTo, sparkAt + dt / 0.35) : Math.max(sparkTo, sparkAt - dt / 0.25);
            paintStar();
            for (var left = dt; left > 0; left -= 0.05) sim.update(Math.min(left, 0.05));
            var pose = sim.pose;
            if (leave) {
                leave = Math.min(1, leave + dt / 0.3);
                var out = 1 - leave * leave;
                pose = Object.assign({}, pose, { sx: pose.sx * out, sy: pose.sy * out, y: pose.y + leave * 20 });
                if (leave >= 1) { destroy(); return; }
            } else if (shown && appear < 1) {
                appear = Math.min(1, appear + dt / APPEAR);
                var k = backOut(appear);
                pose = Object.assign({}, pose, { sx: pose.sx * k, sy: pose.sy * k, y: pose.y + (1 - Math.min(1, k)) * 30 });
            }
            draw(pose);
            if (!shown) settle();
        }

        /* The head turns to a pointer inside the avatar's card and lets go when it leaves. */
        function aim() {
            if (!sim) return;
            if (Number.isNaN(pointer.x) || !zone) { sim.setPointer(0, 0, 0); return; }
            var z = zone.getBoundingClientRect();
            if (pointer.x < z.left || pointer.x > z.right || pointer.y < z.top || pointer.y > z.bottom) { sim.setPointer(0, 0, 0); return; }
            var r = host.getBoundingClientRect();
            var head = r.width || size;
            var dx = (pointer.x - (r.left + r.width / 2)) / head;
            var dy = (pointer.y - (r.top + r.height / 2)) / head;
            var dist = Math.hypot(dx, dy);
            var reach = Math.max(1, dist);
            sim.setPointer(dx / reach, dy / reach, dist < 1 ? 1 : Math.max(0.35, 1 - (dist - 1) / 8));
        }

        function sync() {
            var on = !dead && !!sim && seen && !calm;
            if (on) { live.add(frame); wake(); } else live.delete(frame);
        }

        /** @param {{animate?: boolean}} [how] */
        function destroy(how) {
            if (dead) return;
            if (how && how.animate && sim && shown && !calm && seen && !document.hidden) {
                if (!leave) {
                    leave = 0.001;
                    canvas.style.opacity = '0';
                    canvas.style.filter = 'blur(6px)';
                }
                return;
            }
            dead = true;
            gone = { at: performance.now(), state: current };
            live.delete(frame);
            io.disconnect();
            watch.disconnect();
            clearTimeout(giveUp);
            if (unbake) unbake();
            if (eager && mod) mod.bakeEagerly(false);
            canvas.remove();
            if (fallback) fallback.hidden = false;
            mounted.delete(host);
        }

        var io = new IntersectionObserver(function (entries) {
            seen = entries[0].isIntersecting;
            sync();
        });
        io.observe(host);
        var watch = new MutationObserver(function () { state(norm(host.dataset.state)); });
        watch.observe(host, { attributes: true, attributeFilter: ['data-state'] });
        var bound = false;
        /* Callers often mount into a node they attach a moment later: colour and lifetime need it in the page. */
        function attached() {
            if (bound || !host.isConnected) return host.isConnected;
            bound = true;
            if (window.Flute && window.Flute.lifetime) window.Flute.lifetime(host).addEventListener('abort', function () { destroy(); }, { once: true });
            return true;
        }

        canvas.addEventListener('click', function () { if (sim && !calm) sim.poke(); });

        function paintStar() {
            if (!look || !hasStar) return;
            var step = Math.max(0, Math.min(STAR_STEPS, Math.round((sparkTo > sparkAt ? backOut(sparkAt) : sparkAt) * STAR_STEPS)));
            if (step === sparkStep) return;
            sparkStep = step;
            look.parts = starParts(step);
        }

        /** @param {boolean} on */
        function spark(on) {
            sparkTo = on ? 1 : 0;
            if (calm || !sim) {
                sparkAt = sparkTo;
                paintStar();
                if (calm) paintStill();
            }
        }

        /** @param {FluteBotAvatarState} s */
        function state(s) {
            current = norm(s);
            if (sim) sim.setState(current);
            spark(current === 'working');
        }

        /** @param {FluteBotAvatarLib} m */
        function begin(m) {
            if (dead) return;
            if (!attached()) { requestAnimationFrame(function () { begin(m); }); return; }
            mod = m;
            var preset = m.botAvatarPresets.circle;
            var shape = KINDS[kind];
            var key = 'flute-' + kind;
            var over = m.BOT_AVATAR_OVERSCAN;
            var px = size * over;
            canvas.width = canvas.height = Math.round(px * dpr);
            canvas.style.width = canvas.style.height = px + 'px';
            canvas.style.transform = 'translate(-50%,calc(-50% - ' + m.BOT_AVATAR_RISE * size + 'px))';

            var base = hex(host, color || 'var(--ui-color-accent, var(--accent))');
            var bright = preset.brightness || 1;
            var sat = preset.saturation || 1.5;
            var tone = m.vividColor(m.shade(base, (Math.min(2, bright) - 1) * 0.35, (Math.min(1.5, sat) - 1) * 0.5), Math.min(2.5, Math.max(1.5, sat)) - 1.5);
            var path = new Path2D(shape.d);
            var parts = shape.parts || '';
            look = {
                path: path,
                face: preset.face, faceX: preset.faceX, faceY: preset.faceY, faceScale: preset.faceScale,
                color: tone,
                ink: m.autoInk(tone),
                shading: 'fabric',
                depth: 0.65,
                roundness: 1,
                fur: m.botAvatarFurDefaults,
                vivid: Math.min(2.5, Math.max(1.5, sat)) - 1.5,
                typeKey: key,
                still: calm,
                furOnIdle: true,
                parts: parts ? parts.split(/(?=M)/).filter(function (p) { return p.trim(); }).map(function (p) { return new Path2D(p); }) : undefined,
                wear: { hat: 'none', glasses: 'none', headphones: false, bowTie: false, color: '#27272b', fabric: true },
                dpr: dpr,
            };
            paintStar();
            eager = true;
            m.bakeEagerly(true);
            giveUp = window.setTimeout(show, 4000);
            (window.requestIdleCallback || function (/** @type {() => void} */ fn) { return setTimeout(fn, 1); })(function () {
                if (!dead) m.warmBotAvatarPlastic(key, path, size * dpr, 0.65, true);
            });
            if (calm) { paintStill(); return; }
            sim = new m.BotAvatarSim(Math.random(), current);
            if (again && gone.state === current) sim.quiet();
            frame(0);
            sync();
        }
        load().then(begin).catch(function () { destroy(); });

        var handle = { el: canvas, state: state, spark: spark, destroy: destroy };
        mounted.set(host, handle);
        return handle;
    }

    /** @param {ParentNode} root */
    function scan(root) {
        root.querySelectorAll('[data-bot-avatar]').forEach(function (el) { mount(/** @type {HTMLElement} */ (el)); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { scan(document); });
    else scan(document);
    /** @param {Event} e */
    function rescan(e) {
        var root = e.target;
        if (!(root instanceof HTMLElement)) return;
        if (root.matches('[data-bot-avatar]')) mount(root);
        scan(root);
    }
    document.addEventListener('htmx:load', rescan);
    /* A morph keeps the host but drops the canvas the server never sent: mount() sees that and draws it again. */
    document.addEventListener('htmx:afterSettle', rescan);

    window.FluteBotAvatar = { mount: mount };
})();
