// @ts-check
/**
 * Media library crop step and focal point. Apply hands the crop rectangle in source pixels to ctx.onApply.
 */
(function (global) {
    'use strict';

    var found = /** @type {FluteMediaRuntime|undefined} */ (global.__fluteMedia);

    if (!found || found.crop) return;
    var M = found;

    var t = M.t;
    var el = M.el;
    var PRESETS = [['1:1', 1], ['16:9', 16 / 9], ['4:3', 4 / 3], ['3:2', 3 / 2]];
    var MIN = 0.04;

    /** '16:9' | '16/9' | 1.77 → ratio, 0 when none. @param {unknown} value */
    function ratioOf(value) {
        if (typeof value === 'number') return value > 0 ? value : 0;
        var m = /^\s*(\d+(?:\.\d+)?)\s*[:/x]\s*(\d+(?:\.\d+)?)\s*$/.exec(String(value || ''));
        if (m) return Number(m[2]) > 0 ? Number(m[1]) / Number(m[2]) : 0;
        var n = Number(value);
        return n > 0 ? n : 0;
    }

    /** Can this item be cropped here (server lib + format)? @param {FluteMediaItem|null|undefined} item */
    function croppable(item) {
        var cfg = M.config();
        return !!(item && (cfg.cropExt || []).indexOf(String(item.ext || '')) >= 0 && item.width && item.height);
    }

    /** @param {number} v @param {number} lo @param {number} hi */
    function clamp(v, lo, hi) {
        return Math.min(hi, Math.max(lo, v));
    }

    /** @param {FluteMediaCropContext} ctx */
    M.crop = function (ctx) {
        var item = ctx.item;
        var W = /** @type {number} */ (item.width);
        var H = /** @type {number} */ (item.height);
        var field = ratioOf(ctx.aspect);
        var ratio = field;
        var box = { x: 0, y: 0, w: 1, h: 1 };

        var view = el('div', 'flute-mlib__crop');
        view.setAttribute('role', 'group');
        view.setAttribute('aria-label', t('crop_title'));

        var head = el('div', 'flute-mlib__crop-head');
        head.appendChild(el('p', 'flute-mlib__crop-intro', ctx.intro || t('crop_title')));
        var seg = el('div', 'flute-mlib__seg flute-mlib__seg--text');
        seg.setAttribute('role', 'group');
        seg.setAttribute('aria-label', t('aspect_label'));
        /** @type {Array<Array<string|number>>} */
        var options = [[t('aspect_free'), 0]].concat(PRESETS);
        if (field && !PRESETS.some(function (p) { return Math.abs(Number(p[1]) - field) < 0.01; })) {
            options.push([t('aspect_field', { ratio: String(ctx.aspect) }), field]);
        }
        var buttons = options.map(function (o) {
            var b = /** @type {HTMLButtonElement} */ (el('button', '', String(o[0])));
            b.type = 'button';
            b.addEventListener('click', function () { setRatio(Number(o[1])); });
            seg.appendChild(b);
            return { node: b, value: Number(o[1]) };
        });
        head.appendChild(seg);

        var stage = el('div', 'flute-mlib__crop-stage');
        var frame = el('div', 'flute-mlib__crop-frame');
        frame.style.setProperty('--crop-ratio', String(W / H));
        var img = /** @type {HTMLImageElement} */ (el('img'));
        img.src = item.thumb || item.url;
        img.alt = item.alt || '';
        img.draggable = false;
        var rect = el('div', 'flute-mlib__crop-box');
        rect.tabIndex = 0;
        rect.setAttribute('aria-label', t('crop_title'));
        ['nw', 'ne', 'sw', 'se'].forEach(function (corner) {
            var h = el('span', 'flute-mlib__crop-handle');
            h.setAttribute('data-corner', corner);
            rect.appendChild(h);
        });
        frame.append(img, rect);
        stage.appendChild(frame);

        var foot = el('div', 'flute-mlib__crop-foot');
        var size = el('span', 'flute-mlib__crop-size');
        var hint = el('span', 'flute-mlib__muted flute-mlib__crop-hint', t('crop_hint'));
        hint.setAttribute('role', 'status');
        foot.appendChild(hint);
        foot.appendChild(size);
        var cancel = M.button(ctx.cancelLabel || t('cancel'), { cls: 'flute-mlib__btn--ghost' });
        var apply = M.button(t('crop_apply'), { cls: 'flute-mlib__btn--primary' });
        foot.append(cancel, apply);

        view.append(head, stage, foot);
        ctx.host.appendChild(view);

        function pixels() {
            return {
                x: Math.round(box.x * W),
                y: Math.round(box.y * H),
                width: Math.max(1, Math.round(box.w * W)),
                height: Math.max(1, Math.round(box.h * H)),
            };
        }

        function paint() {
            rect.style.left = box.x * 100 + '%';
            rect.style.top = box.y * 100 + '%';
            rect.style.width = box.w * 100 + '%';
            rect.style.height = box.h * 100 + '%';
            var p = pixels();
            size.textContent = p.width + ' × ' + p.height;
            buttons.forEach(function (b) {
                b.node.setAttribute('aria-pressed', Math.abs(b.value - ratio) < 0.001 ? 'true' : 'false');
            });
            // The whole picture is not a crop: nothing to save.
            apply.disabled = p.width >= W && p.height >= H;
        }

        /** The largest centred box of the ratio (whole picture when free). @param {number} r */
        function setRatio(r) {
            ratio = r;
            if (!r) {
                box = { x: 0, y: 0, w: 1, h: 1 };
            } else {
                var w = Math.min(W, H * r);
                var h = w / r;
                box = { w: w / W, h: h / H, x: (1 - w / W) / 2, y: (1 - h / H) / 2 };
            }
            paint();
        }

        /** Fraction of the frame under the pointer. @param {PointerEvent} e */
        function point(e) {
            var r = frame.getBoundingClientRect();
            return { x: clamp((e.clientX - r.left) / r.width, 0, 1), y: clamp((e.clientY - r.top) / r.height, 0, 1) };
        }

        /** @param {{ x: number, y: number }} anchor @param {{ x: number, y: number }} p */
        function resize(anchor, p) {
            var left = p.x < anchor.x;
            var up = p.y < anchor.y;
            var maxW = (left ? anchor.x : 1 - anchor.x) * W;
            var maxH = (up ? anchor.y : 1 - anchor.y) * H;
            var w = clamp(Math.abs(p.x - anchor.x) * W, MIN * W, maxW);
            var h = clamp(Math.abs(p.y - anchor.y) * H, MIN * H, maxH);
            if (ratio) {
                if (w / h > ratio) w = h * ratio;
                else h = w / ratio;
                if (w > maxW) { w = maxW; h = w / ratio; }
                if (h > maxH) { h = maxH; w = h * ratio; }
            }
            box = {
                w: w / W,
                h: h / H,
                x: left ? anchor.x - w / W : anchor.x,
                y: up ? anchor.y - h / H : anchor.y,
            };
            paint();
        }

        rect.addEventListener('pointerdown', function (e) {
            e.preventDefault();
            rect.setPointerCapture(e.pointerId);
            var handle = e.target instanceof Element ? e.target.getAttribute('data-corner') : null;
            var start = point(e);
            var from = { x: box.x, y: box.y };
            var anchor = handle
                ? { x: handle.indexOf('w') >= 0 ? box.x + box.w : box.x, y: handle.indexOf('n') >= 0 ? box.y + box.h : box.y }
                : null;
            /** @param {PointerEvent} ev */
            function move(ev) {
                var p = point(ev);
                if (anchor) {
                    resize(anchor, p);
                    return;
                }
                box.x = clamp(from.x + p.x - start.x, 0, 1 - box.w);
                box.y = clamp(from.y + p.y - start.y, 0, 1 - box.h);
                paint();
            }
            function up() {
                rect.removeEventListener('pointermove', move);
                rect.removeEventListener('pointerup', up);
                rect.removeEventListener('pointercancel', up);
            }
            rect.addEventListener('pointermove', move);
            rect.addEventListener('pointerup', up);
            rect.addEventListener('pointercancel', up);
        });

        rect.addEventListener('keydown', function (e) {
            var step = e.shiftKey ? 0.1 : 0.01;
            var d = /** @type {Record<string, number[]>} */ ({ ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] })[e.key];
            if (!d) return;
            e.preventDefault();
            e.stopPropagation();
            box.x = clamp(box.x + d[0], 0, 1 - box.w);
            box.y = clamp(box.y + d[1], 0, 1 - box.h);
            paint();
        });

        cancel.addEventListener('click', function () {
            view.remove();
            ctx.onCancel();
        });

        apply.addEventListener('click', function () {
            apply.disabled = true;
            cancel.disabled = true;
            ctx.onApply(pixels()).then(function () {
                view.remove();
            }, function (err) {
                apply.disabled = false;
                cancel.disabled = false;
                hint.textContent = (err && err.message) || t('errors.network');
                hint.classList.add('is-error');
            });
        });

        setRatio(ratio);
        (field ? rect : buttons[0].node).focus({ preventScroll: true });

        return {
            destroy: function () { view.remove(); },
        };
    };

    /** @param {FluteMediaFocusContext} ctx */
    M.focus = function (ctx) {
        var target = ctx.target;
        var dot = el('span', 'flute-mlib__focus-dot');
        dot.setAttribute('aria-hidden', 'true');
        target.appendChild(dot);
        target.classList.add('flute-mlib__focus');
        target.tabIndex = 0;
        target.setAttribute('role', 'button');
        var value = ctx.focus ? [ctx.focus[0], ctx.focus[1]] : null;
        var timer = 0;

        function paint() {
            var v = value || [50, 50];
            dot.style.left = v[0] + '%';
            dot.style.top = v[1] + '%';
            dot.classList.toggle('is-set', !!value);
            target.setAttribute('aria-label', t('focus_label') + ': ' + Math.round(v[0]) + '% ' + Math.round(v[1]) + '%');
        }

        /** @param {number} x @param {number} y @param {boolean} now */
        function set(x, y, now) {
            value = [Math.round(clamp(x, 0, 100) * 10) / 10, Math.round(clamp(y, 0, 100) * 10) / 10];
            paint();
            global.clearTimeout(timer);
            timer = global.setTimeout(function () { ctx.onChange(value); }, now ? 0 : 450);
        }

        /** @param {PointerEvent} e */
        function at(e) {
            var r = target.getBoundingClientRect();
            return [((e.clientX - r.left) / r.width) * 100, ((e.clientY - r.top) / r.height) * 100];
        }

        target.addEventListener('pointerdown', function (e) {
            e.preventDefault();
            target.setPointerCapture(e.pointerId);
            var p = at(e);
            value = p;
            paint();
            /** @param {PointerEvent} ev */
            function move(ev) {
                var q = at(ev);
                value = [clamp(q[0], 0, 100), clamp(q[1], 0, 100)];
                paint();
            }
            /** @param {PointerEvent} ev */
            function up(ev) {
                target.removeEventListener('pointermove', move);
                target.removeEventListener('pointerup', up);
                var q = at(ev);
                set(q[0], q[1], true);
            }
            target.addEventListener('pointermove', move);
            target.addEventListener('pointerup', up);
        });

        target.addEventListener('keydown', function (e) {
            var s = e.shiftKey ? 10 : 2;
            var d = /** @type {Record<string, number[]>} */ ({ ArrowLeft: [-s, 0], ArrowRight: [s, 0], ArrowUp: [0, -s], ArrowDown: [0, s] })[e.key];
            if (!d) return;
            e.preventDefault();
            e.stopPropagation();
            var v = value || [50, 50];
            set(v[0] + d[0], v[1] + d[1], false);
        });

        paint();

        return {
            reset: function () {
                value = null;
                paint();
                global.clearTimeout(timer);
                ctx.onChange(null);
            },
        };
    };

    M.ratioOf = ratioOf;
    M.croppable = croppable;
})(window);
