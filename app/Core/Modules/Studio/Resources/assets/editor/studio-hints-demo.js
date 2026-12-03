// @ts-check
/**
 * Ghost-cursor demos inside a hint: a small scene of plain shapes where a pointer does the gesture twice, then
 * stops on its last frame with a replay button. Under reduced motion the scene is drawn twice, before and after.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.hintsDemo) return;

    var doc = global.document;
    var LOOPS = 2;

    /**
     * Parts are absolutely placed boxes (x, y, w, h in px of a 240×140 scene); `track` is each part's keyframes, whose
     * first and last frames are the scene before and after the gesture. A frame's `easing` names the curve into the
     * next frame: `move` (default, a pointer travelling), `out` (something arriving) or `press`.
     * `before` overrides the first pose for the still picture, so it shows where to press.
     * `kids` are [class, text key] pairs laid out inside a part; `say` is text shown as is.
     * @typedef {{ cls: string, x: number, y: number, w?: number, h?: number, icon?: string, say?: string, kids?: string[][] }} Part
     * @typedef {{ parts: Record<string, Part>, track: Record<string, Keyframe[]>, before: Record<string, Keyframe> }} Scene
     * @type {Record<string, Scene>}
     */
    var SCENES = {
        add: {
            parts: {
                a: { cls: 'bar', x: 12, y: 10, w: 132, h: 36, kids: [['label', 'hints.demo.hero'], ['line is-long'], ['button']] },
                b: { cls: 'bar', x: 12, y: 50, w: 132, h: 26, kids: [['label', 'hints.demo.features'], ['line']] },
                c: { cls: 'bar', x: 12, y: 80, w: 132, h: 26, kids: [['label', 'hints.demo.faq'], ['line']] },
                ring: { cls: 'ring', x: 12, y: 10, w: 132, h: 36 },
                fresh: { cls: 'bar is-new', x: 12, y: 50, w: 132, h: 26, kids: [['label', 'hints.demo.text'], ['line']] },
                plus: { cls: 'plus', x: 70, y: 40 },
                tap: { cls: 'ripple', x: 70, y: 40 },
                panel: { cls: 'panel', x: 152, y: 10, w: 80, h: 118, kids: [['title', 'palette.title'], ['search', 'palette.search']] },
                pick: { cls: 'pick', x: 156, y: 63, w: 72, h: 14 },
                r1: { cls: 'row', x: 156, y: 48, w: 72, h: 14, kids: [['glyph'], ['name', 'hints.demo.heading']] },
                r2: { cls: 'row', x: 156, y: 63, w: 72, h: 14, kids: [['glyph'], ['name', 'hints.demo.text']] },
                r3: { cls: 'row', x: 156, y: 78, w: 72, h: 14, kids: [['glyph'], ['name', 'hints.demo.image']] },
                r4: { cls: 'row', x: 156, y: 93, w: 72, h: 14, kids: [['glyph'], ['name', 'hints.demo.buttons']] },
                tap2: { cls: 'ripple', x: 184, y: 62 },
                cursor: { cls: 'cursor', x: 206, y: 116, icon: 'cursor' },
            },
            track: {
                cursor: [
                    { transform: 'translate(0, 0)', offset: 0 },
                    { transform: 'translate(0, 0)', offset: 0.06 },
                    { transform: 'translate(-98px, -92px)', offset: 0.24 },
                    { transform: 'translate(-98px, -92px)', offset: 0.28 },
                    { transform: 'translate(-130px, -70px)', offset: 0.38, easing: 'press' },
                    { transform: 'translate(-130px, -70px) scale(0.85)', offset: 0.41, easing: 'out' },
                    { transform: 'translate(-130px, -70px)', offset: 0.46 },
                    { transform: 'translate(-19px, -48px)', offset: 0.6, easing: 'press' },
                    { transform: 'translate(-19px, -48px) scale(0.85)', offset: 0.63, easing: 'out' },
                    { transform: 'translate(-19px, -48px)', offset: 0.68 },
                    { transform: 'translate(-19px, -48px)', offset: 0.72 },
                    { transform: 'translate(8px, -14px)', offset: 0.86 },
                    { transform: 'translate(8px, -14px)', offset: 1 },
                ],
                ring: [
                    { opacity: 0, offset: 0 },
                    { opacity: 0, offset: 0.18, easing: 'out' },
                    { opacity: 1, offset: 0.24 },
                    { opacity: 1, offset: 0.64, easing: 'out' },
                    { opacity: 0, offset: 0.72 },
                    { opacity: 0, offset: 1 },
                ],
                plus: [
                    { opacity: 0, transform: 'scale(0.5)', offset: 0 },
                    { opacity: 0, transform: 'scale(0.5)', offset: 0.2, easing: 'out' },
                    { opacity: 1, transform: 'scale(1)', offset: 0.28 },
                    { opacity: 1, transform: 'scale(1)', offset: 0.34, easing: 'out' },
                    { opacity: 1, transform: 'scale(1.15)', offset: 0.38, easing: 'press' },
                    { opacity: 1, transform: 'scale(0.9)', offset: 0.41, easing: 'out' },
                    { opacity: 1, transform: 'scale(1.1)', offset: 0.45, easing: 'out' },
                    { opacity: 0, transform: 'scale(0.6)', offset: 0.52 },
                    { opacity: 0, transform: 'scale(0.6)', offset: 1 },
                ],
                tap: tap(0.41),
                panel: [
                    { opacity: 0, transform: 'translateX(-6px) scale(0.94)', offset: 0 },
                    { opacity: 0, transform: 'translateX(-6px) scale(0.94)', offset: 0.43, easing: 'out' },
                    { opacity: 1, transform: 'none', offset: 0.52 },
                    { opacity: 1, transform: 'none', offset: 0.66, easing: 'out' },
                    { opacity: 0, transform: 'scale(0.97)', offset: 0.72 },
                    { opacity: 0, transform: 'scale(0.97)', offset: 1 },
                ],
                r1: row(0.45),
                r2: row(0.465),
                r3: row(0.48),
                r4: row(0.495),
                pick: [
                    { opacity: 0, offset: 0 },
                    { opacity: 0, offset: 0.56, easing: 'out' },
                    { opacity: 1, offset: 0.6 },
                    { opacity: 1, offset: 0.66, easing: 'out' },
                    { opacity: 0, offset: 0.72 },
                    { opacity: 0, offset: 1 },
                ],
                tap2: tap(0.63),
                b: shift(),
                c: shift(),
                fresh: [
                    { opacity: 0, transform: 'scale(0.94)', offset: 0 },
                    { opacity: 0, transform: 'scale(0.94)', offset: 0.72, easing: 'out' },
                    { opacity: 1, transform: 'none', offset: 0.84 },
                    { opacity: 1, transform: 'none', offset: 1 },
                ],
            },
            before: {
                cursor: { transform: 'translate(-130px, -70px)' },
                ring: { opacity: 1 },
                plus: { opacity: 1, transform: 'none' },
            },
        },
        columns: {
            parts: {
                left: { cls: 'col', x: 20, y: 26, w: 200, h: 84, kids: [['label', 'hints.demo.text'], ['line'], ['line'], ['line is-short']] },
                right: { cls: 'col is-end', x: 20, y: 26, w: 200, h: 84, kids: [['picture']] },
                grip: { cls: 'grip', x: 118, y: 52, w: 4, h: 32 },
                label: { cls: 'tag', x: 120, y: 6, say: '30 / 70' },
                cursor: { cls: 'cursor', x: 190, y: 118, icon: 'cursor' },
            },
            track: {
                cursor: [
                    { transform: 'translate(0, 0)', offset: 0 },
                    { transform: 'translate(0, 0)', offset: 0.06 },
                    { transform: 'translate(-72px, -52px)', offset: 0.28 },
                    { transform: 'translate(-72px, -52px)', offset: 0.32, easing: 'press' },
                    { transform: 'translate(-72px, -52px) scale(0.85)', offset: 0.36 },
                    { transform: 'translate(-120px, -52px) scale(0.85)', offset: 0.62, easing: 'press' },
                    { transform: 'translate(-120px, -52px)', offset: 0.66 },
                    { transform: 'translate(-120px, -52px)', offset: 0.78 },
                    { transform: 'translate(-96px, -24px)', offset: 0.92 },
                    { transform: 'translate(-96px, -24px)', offset: 1 },
                ],
                grip: [
                    { transform: 'none', opacity: 0.55, offset: 0 },
                    { transform: 'none', opacity: 0.55, offset: 0.24, easing: 'out' },
                    { transform: 'scaleY(1.25)', opacity: 1, offset: 0.3 },
                    { transform: 'scaleY(1.25)', opacity: 1, offset: 0.36 },
                    { transform: 'translateX(-48px) scaleY(1.25)', opacity: 1, offset: 0.62 },
                    { transform: 'translateX(-48px) scaleY(1.25)', opacity: 1, offset: 0.66, easing: 'out' },
                    { transform: 'translateX(-40px) scaleY(1.25)', opacity: 1, offset: 0.76 },
                    { transform: 'translateX(-40px) scaleY(1.25)', opacity: 1, offset: 0.82, easing: 'out' },
                    { transform: 'translateX(-40px)', opacity: 0.55, offset: 0.9 },
                    { transform: 'translateX(-40px)', opacity: 0.55, offset: 1 },
                ],
                left: split('inset(0 102px 0 0 round 6px)', 'inset(0 150px 0 0 round 6px)', 'inset(0 142px 0 0 round 6px)'),
                right: split('inset(0 0 0 102px round 6px)', 'inset(0 0 0 54px round 6px)', 'inset(0 0 0 62px round 6px)'),
                label: [
                    { opacity: 0, transform: 'translate(calc(-50% - 40px), 4px)', offset: 0 },
                    { opacity: 0, transform: 'translate(calc(-50% - 40px), 4px)', offset: 0.68, easing: 'out' },
                    { opacity: 1, transform: 'translate(calc(-50% - 40px), 0)', offset: 0.74 },
                    { opacity: 1, transform: 'translate(calc(-50% - 40px), 0)', offset: 0.86, easing: 'out' },
                    { opacity: 0, transform: 'translate(calc(-50% - 40px), 0)', offset: 0.92 },
                    { opacity: 0, transform: 'translate(calc(-50% - 40px), 0)', offset: 1 },
                ],
            },
            before: {
                cursor: { transform: 'translate(-72px, -52px)' },
                grip: { transform: 'scaleY(1.25)', opacity: 1 },
            },
        },
    };

    /** A ring spreading from a press. @param {number} at */
    function tap(at) {
        return [
            { opacity: 0, transform: 'scale(1)', offset: 0 },
            { opacity: 0, transform: 'scale(1)', offset: at - 0.005 },
            { opacity: 0.6, transform: 'scale(1)', offset: at, easing: 'out' },
            { opacity: 0, transform: 'scale(2.4)', offset: at + 0.15 },
            { opacity: 0, transform: 'scale(2.4)', offset: 1 },
        ];
    }

    /** A picker row: arrives a beat after the panel and leaves with it. @param {number} at */
    function row(at) {
        return [
            { opacity: 0, transform: 'translateY(3px)', offset: 0 },
            { opacity: 0, transform: 'translateY(3px)', offset: at, easing: 'out' },
            { opacity: 1, transform: 'none', offset: at + 0.07 },
            { opacity: 1, transform: 'none', offset: 0.66, easing: 'out' },
            { opacity: 0, transform: 'none', offset: 0.72 },
            { opacity: 0, transform: 'none', offset: 1 },
        ];
    }

    /** The blocks under the insertion make room for the new one. */
    function shift() {
        return [
            { transform: 'none', offset: 0 },
            { transform: 'none', offset: 0.66 },
            { transform: 'translateY(30px)', offset: 0.78 },
            { transform: 'translateY(30px)', offset: 1 },
        ];
    }

    /** A column follows the drag past the ratio, then glides back onto it once let go. @param {string} from @param {string} far @param {string} to */
    function split(from, far, to) {
        return [
            { clipPath: from, offset: 0 },
            { clipPath: from, offset: 0.36 },
            { clipPath: far, offset: 0.62 },
            { clipPath: far, offset: 0.66, easing: 'out' },
            { clipPath: to, offset: 0.76 },
            { clipPath: to, offset: 1 },
        ];
    }

    /** @param {string} cls @param {string} [key] */
    function piece(cls, key) {
        var el = doc.createElement('span');

        el.className = cls.split(' ').map(function (c, i) { return i ? c : 'studio-demo__' + c; }).join(' ');
        if (key) el.textContent = S.t(key);

        return el;
    }

    /** @param {Scene} scene @returns {{ root: HTMLElement, nodes: Record<string, HTMLElement> }} */
    function build(scene) {
        var root = doc.createElement('div');
        /** @type {Record<string, HTMLElement>} */
        var nodes = {};

        root.className = 'studio-demo';
        root.setAttribute('aria-hidden', 'true');
        Object.keys(scene.parts).forEach(function (name) {
            var p = scene.parts[name];
            var el = piece(p.cls);

            el.style.left = p.x + 'px';
            el.style.top = p.y + 'px';
            if (p.w) el.style.width = p.w + 'px';
            if (p.h) el.style.height = p.h + 'px';
            if (p.icon) el.appendChild(S.icon(p.icon));
            if (p.say) el.textContent = p.say;
            (p.kids || []).forEach(function (kid) { el.appendChild(piece(kid[0], kid[1])); });
            root.appendChild(el);
            nodes[name] = el;
        });

        return { root: root, nodes: nodes };
    }

    /** @param {HTMLElement} el @param {Keyframe} frame */
    function apply(el, frame) {
        Object.keys(frame).forEach(function (k) {
            if (k === 'offset' || k === 'easing') return;
            el.style.setProperty(k.replace(/[A-Z]/g, function (m) { return '-' + m.toLowerCase(); }), String(frame[k]));
        });
    }

    /** Holds every part on the first (with `before`) or last keyframe of its track. @param {Scene} scene @param {Record<string, HTMLElement>} nodes @param {boolean} last */
    function pose(scene, nodes, last) {
        Object.keys(scene.track).forEach(function (name) {
            var frames = scene.track[name];

            apply(nodes[name], frames[last ? frames.length - 1 : 0]);
            if (!last && scene.before[name]) apply(nodes[name], scene.before[name]);
        });
    }

    /**
     * Plays `name` into `host`; returns a stop function. `onEnd` runs when both loops are over.
     * Between loops the scene fades out and back in on its first frame, so the pointer never jumps.
     * @param {string} name @param {HTMLElement} host @param {() => void} [onEnd]
     */
    function play(name, host, onEnd) {
        var scene = SCENES[name];
        /** @type {Animation[]} */
        var running = [];
        var stopped = false;

        if (!scene) return function () {};
        host.replaceChildren();
        if (S.motion.reduced()) {
            var before = build(scene);
            var after = build(scene);
            var arrow = doc.createElement('span');

            pose(scene, before.nodes, false);
            pose(scene, after.nodes, true);
            arrow.className = 'studio-demo__then';
            arrow.appendChild(S.icon('chevron'));
            host.classList.add('is-still');
            host.append(before.root, arrow, after.root);

            return function () {};
        }

        var built = build(scene);
        var duration = S.motion.ms('--studio-demo-dur');
        var fade = S.motion.ms('--studio-dur-pop');
        /** @type {Record<string, string>} */
        var curves = {
            move: S.motion.token('--studio-demo-ease'),
            out: S.motion.token('--studio-ease-enter'),
            press: S.motion.token('--studio-demo-press'),
        };
        var tracks = Object.keys(scene.track).map(function (part) {
            return {
                part: part,
                frames: scene.track[part].map(function (f) {
                    return Object.assign({}, f, { easing: curves[/** @type {string} */ (f.easing || 'move')] });
                }),
            };
        });

        host.classList.remove('is-still');
        host.appendChild(built.root);
        pose(scene, built.nodes, false);

        /** @param {number} left */
        function loop(left) {
            if (stopped) return;
            var old = running;

            running = tracks.map(function (t) {
                return built.nodes[t.part].animate(t.frames, { duration: duration, fill: 'both' });
            });
            old.forEach(function (a) { a.cancel(); });
            running[0].finished.then(function () {
                if (left > 1) again(left - 1);
                else if (!stopped && onEnd) onEnd();
            }, function () { /* cancelled */ });
        }

        /** @param {number} left */
        function again(left) {
            var out = built.root.animate([{ opacity: 1 }, { opacity: 0 }], { duration: fade, easing: curves.out, fill: 'forwards' });

            running.push(out);
            out.finished.then(function () {
                if (stopped) return;
                loop(left);
                running.push(built.root.animate([{ opacity: 0 }, { opacity: 1 }], { duration: fade, easing: curves.out }));
            }, function () { /* cancelled */ });
        }

        loop(LOOPS);

        return function () {
            stopped = true;
            running.forEach(function (a) { a.cancel(); });
        };
    }

    S.hintsDemo = { play: play, has: function (name) { return !!SCENES[name]; } };
})(window);
