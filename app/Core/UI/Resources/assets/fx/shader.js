// @ts-check
/* FluteShader: the one way to put a Paper shader on an element. No WebGL2 draws nothing, so keep a CSS background under it.
 * FluteShader.mount(el, { preset | frag + uniforms, vars (prefix of -back/-accent/-ink/-soft, optional -warm/-deep), speed, pixels, src, still }) -> { destroy(), repaint() }. */
(function () {
    'use strict';

    if (window.FluteShader) return;

    var FRAME_MS = 1000 / 30;
    var MAX_PIXELS = 480 * 160; // soft shaders; the browser upscales the rest

    var BOX = { u_fit: 2, u_scale: 1, u_rotation: 0, u_offsetX: 0, u_offsetY: 0, u_originX: 0.5, u_originY: 0.5, u_worldWidth: 0, u_worldHeight: 0 };

    /**
     * speed = shader seconds per real second. c = theme colours as [r, g, b, a].
     * @type {Record<string, {frag: string, speed: number, noise?: boolean, image?: boolean, pixels?: number, uniforms: (c: Record<string, number[]>) => Record<string, any>}>}
     */
    var PRESETS = {
        godRays: {
            frag: 'godRaysFragmentShader', speed: 0.12, noise: true,
            uniforms: function (c) {
                return { u_offsetX: 0.25, u_offsetY: -0.9, u_scale: 1.2, u_colorBack: c.back, u_colorBloom: c.soft, u_colors: [c.accent, c.ink, c.soft], u_colorsCount: 3,
                    u_density: 0.3, u_spotty: 0.3, u_midSize: 0.2, u_midIntensity: 0.4, u_intensity: 0.8, u_bloom: 0.4 };
            },
        },
        mesh: {
            frag: 'meshGradientFragmentShader', speed: 0.35, pixels: 2560 * 720,
            uniforms: function (c) {
                return { u_colors: [c.back, c.accent, c.deep, c.back, c.warm, c.accent], u_colorsCount: 6, u_distortion: 0.9, u_swirl: 0.5, u_grainMixer: 0.5, u_grainOverlay: 0.1 };
            },
        },
        warp: {
            frag: 'warpFragmentShader', speed: 0.05, noise: true,
            uniforms: function (c) {
                return { u_colors: [c.back, c.soft, c.accent, c.back], u_colorsCount: 4, u_proportion: 0.35, u_softness: 1, u_shape: 0,
                    u_shapeScale: 0.08, u_distortion: 0.2, u_swirl: 0.8, u_swirlIterations: 10 };
            },
        },
        smokeRing: {
            frag: 'smokeRingFragmentShader', speed: 0.12, noise: true,
            uniforms: function (c) {
                return { u_fit: 1, u_scale: 0.9, u_offsetX: 0.8, u_offsetY: -0.1, u_colorBack: c.back, u_colors: [c.accent, c.ink, c.accent], u_colorsCount: 3,
                    u_thickness: 0.8, u_radius: 0.3, u_innerShape: 0.7, u_noiseScale: 2.5, u_noiseIterations: 8 };
            },
        },
        liquidMetal: {
            frag: 'liquidMetalFragmentShader', speed: 0.15, image: true, pixels: 1100 * 320,
            uniforms: function (c) {
                return { u_fit: 1, u_scale: 0.6, u_offsetX: 0.95, u_offsetY: -0.15, u_colorBack: c.back, u_colorTint: c.accent, u_repetition: 2,
                    u_softness: 0.3, u_shiftRed: 0.2, u_shiftBlue: 0.2, u_distortion: 0.07, u_contour: 0.4, u_angle: 70, u_shape: 1, u_isImage: false };
            },
        },
        metal: {
            frag: 'liquidMetalFragmentShader', speed: 0.5, image: true, pixels: 128 * 128,
            uniforms: function (c) {
                return { u_fit: 1, u_scale: 1, u_colorBack: c.back, u_colorTint: c.accent, u_repetition: 3, u_softness: 0.45,
                    u_shiftRed: 0.25, u_shiftBlue: 0.25, u_distortion: 0.12, u_contour: 0, u_angle: 45, u_shape: 0, u_isImage: false };
            },
        },
        grainGradient: {
            frag: 'grainGradientFragmentShader', speed: 0.15, noise: true,
            uniforms: function (c) {
                return { u_colorBack: c.back, u_colors: [c.accent, c.soft, c.ink], u_colorsCount: 3, u_softness: 0.6, u_intensity: 0.5, u_noise: 0.1, u_shape: 7, u_fit: 1, u_scale: 0.9, u_offsetX: 0.8, u_offsetY: -0.1 };
            },
        },
    };

    function calm() {
        var conn = /** @type {any} */ (navigator).connection;
        return matchMedia('(prefers-reduced-motion: reduce)').matches
            || document.documentElement.getAttribute('data-reduced-motion') === 'true'
            || !!document.querySelector('[data-reduced-motion="true"]')
            || !!(conn && conn.saveData);
    }

    var webgl = (function () { try { return !!document.createElement('canvas').getContext('webgl2'); } catch (e) { return false; } })();
    /** @type {Promise<any> | null} */
    var lib = null;
    var libSrc = '';
    var config = document.getElementById('flute-fx-libs');
    if (config) {
        try { libSrc = JSON.parse(config.textContent || '{}').shaders || ''; } catch (e) { libSrc = ''; }
    }

    // Any CSS colour (color-mix included) → [r, g, b, 1] through a 1px 2D canvas.
    var probe = /** @type {CanvasRenderingContext2D} */ (document.createElement('canvas').getContext('2d', { willReadFrequently: true }));
    /** @param {HTMLElement} el @param {string} prefix */
    function colors(el, prefix) {
        /** @type {Record<string, number[]>} */
        var out = {};
        ['back', 'accent', 'ink', 'soft', 'warm', 'deep'].forEach(function (name) {
            el.style.color = 'var(' + prefix + '-' + name + ', var(' + prefix + '-accent))';
            probe.clearRect(0, 0, 1, 1);
            probe.fillStyle = getComputedStyle(el).color;
            probe.fillRect(0, 0, 1, 1);
            var d = probe.getImageData(0, 0, 1, 1).data;
            out[name] = [d[0] / 255, d[1] / 255, d[2] / 255, 1];
        });
        el.style.removeProperty('color');
        return out;
    }

    /** @param {string} src */
    function image(src) {
        var img = new Image();
        img.src = src;
        return img.decode().then(function () { return img; });
    }

    /** @type {Set<() => void>} */
    var runners = new Set();
    function runAll() { runners.forEach(function (r) { r(); }); }
    document.addEventListener('visibilitychange', runAll);
    matchMedia('(prefers-reduced-motion: reduce)').addEventListener('change', runAll);
    var motionEl = document.querySelector('[data-reduced-motion]');
    if (motionEl) new MutationObserver(runAll).observe(motionEl, { attributes: true, attributeFilter: ['data-reduced-motion'] });

    /**
     * @param {HTMLElement} el
     * @param {{preset?: string, frag?: string, uniforms?: (c: Record<string, number[]>) => Record<string, any>, noise?: boolean, image?: boolean, vars?: string, speed?: number, pixels?: number, src?: string, still?: number}} opts
     */
    function mount(el, opts) {
        // A preset, or frag + uniforms from the caller, fills the required half.
        var p = /** @type {typeof PRESETS[string] & typeof opts} */ (Object.assign({}, opts.preset ? PRESETS[opts.preset] : {}, opts));
        var vars = p.vars || '--aura';
        /** @type {any} */
        var shader = null;
        var frame = 4000; // the still frame is a little way in, not the t=0 pose
        var last = 0, raf = 0, seen = false, loading = false, dead = false, frozen = false;

        function tick(/** @type {number} */ now) {
            raf = requestAnimationFrame(tick);
            if (now - last < FRAME_MS - 4) return; // rAF jitter would otherwise halve 30 to ~20
            frame += Math.min(now - last, 100) * p.speed;
            last = now;
            shader.setFrame(frame);
        }
        function run() {
            var go = !dead && !frozen && !!shader && seen && !document.hidden && !calm();
            if (go && !raf) { last = performance.now(); raf = requestAnimationFrame(tick); }
            if (!go && raf) { cancelAnimationFrame(raf); raf = 0; }
        }
        function start() {
            if (dead || shader || loading || !webgl) return;
            loading = true;
            lib = lib || import(/** @type {string} */ (p.src || libSrc));
            lib.then(function (mod) {
                return Promise.all([
                    p.noise ? image(mod.getShaderNoiseTexture().src) : null,
                    p.image ? image(mod.emptyPixel) : null,
                ]).then(function (tex) {
                    if (dead) return;
                    /** @type {Record<string, any>} */
                    var u = Object.assign({}, BOX, p.uniforms(colors(el, vars)));
                    if (tex[0]) u.u_noiseTexture = tex[0];
                    if (tex[1]) u.u_image = tex[1];
                    shader = new mod.ShaderMount(el, mod[p.frag], u,
                        { alpha: false, antialias: false, powerPreference: 'low-power' }, 0, frame, 1, p.pixels || MAX_PIXELS);
                    clip();
                    if (p.still) setTimeout(function () { frozen = true; run(); }, p.still);
                    requestAnimationFrame(function () { el.classList.add('is-live'); });
                    run();
                });
            }).catch(function () { loading = false; });
        }
        // Composited WebGL canvases escape overflow:hidden and border-radius on some browsers, so clip explicitly with the host corner radius.
        function clip() {
            var host = /** @type {HTMLElement} */ (el);
            var r = getComputedStyle(host).borderRadius;
            if ((!r || r === '0px') && host.parentElement) r = getComputedStyle(host.parentElement).borderRadius;
            if (!r || r === '0px') return;
            host.style.clipPath = 'inset(0 round ' + r + ')';
            host.style.isolation = 'isolate';
            // Belt and braces for GPUs/Safari that still leak the layer: round the
            // canvas itself and force a mask so the host clips composited children.
            host.style.setProperty('-webkit-mask-image', '-webkit-radial-gradient(white, black)');
            var cv = host.querySelector('canvas');
            if (cv) cv.style.borderRadius = r;
        }
        function repaint() {
            if (!shader || dead) return;
            clip();
            requestAnimationFrame(function () {
                shader.setUniforms(p.uniforms(colors(el, vars)));
                shader.setFrame(frame);
            });
        }

        function destroy() {
            dead = true;
            run();
            io.disconnect();
            runners.delete(run);
            window.removeEventListener('flute:theme-changed', repaint);
            if (shader) shader.dispose();
            shader = null;
            el.classList.remove('is-live');
        }

        var io = new IntersectionObserver(function (entries) {
            // Swapped out by htmx without a destroy(): free the WebGL context, or every
            // visit to a page with a shader leaks one (Chrome drops the oldest past 16).
            if (!el.isConnected) { destroy(); return; }
            seen = entries[0].isIntersecting;
            if (seen && !shader && !loading) {
                // After first paint settles: a shader is never on the critical path.
                var idle = /** @type {any} */ (window).requestIdleCallback || setTimeout;
                idle(start, { timeout: 1500 });
            }
            run();
        });
        io.observe(el);
        runners.add(run);
        window.addEventListener('flute:theme-changed', repaint);

        return { repaint: repaint, destroy: destroy };
    }

    window.FluteShader = { mount: mount, presets: PRESETS };
})();
