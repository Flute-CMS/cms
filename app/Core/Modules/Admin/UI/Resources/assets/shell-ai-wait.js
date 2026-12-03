// @ts-check
/**
 * Flute AI wait card: something to watch when a run works past 30 s, a muted looping clip or a self-playing snake (still under reduced motion).
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIWait) {
        return;
    }

    var CELL = 12;

    /** The shell config's optional clip behind the wait card. @returns {Record<string, string> | undefined} */
    function waitVideo() {
        return /** @type {{ waitVideo?: Record<string, string> }} */ (global.FluteAIBackend || {}).waitVideo;
    }

    function choice() {
        var video = waitVideo();
        var calm = global.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (calm || !video) { return 'snake'; }
        return Math.random() < 0.5 ? 'video' : 'snake';
    }

    /** @param {HTMLCanvasElement} canvas */
    function snake(canvas) {
        var ctx = /** @type {CanvasRenderingContext2D} */ (canvas.getContext('2d'));
        var w = 160;
        var h = 284;
        var dpr = Math.min(2, global.devicePixelRatio || 1);
        canvas.width = w * dpr;
        canvas.height = h * dpr;
        ctx.scale(dpr, dpr);
        var cols = Math.floor(w / CELL);
        var rows = Math.floor(h / CELL);
        var ox = (w - cols * CELL) / 2;
        var oy = (h - rows * CELL) / 2;
        var style = global.getComputedStyle(canvas);
        var color = function (/** @type {string} */ v, /** @type {string} */ fb) { return style.getPropertyValue(v).trim() || fb; };
        var C = { bg: color('--ui-tone-1', '#111'), dot: color('--ui-line-strong', '#333'), body: color('--ui-color-text', '#fff'), food: color('--ui-color-accent', '#f60') };

        /** @type {Array<{x: number, y: number}>} */
        var body = [];
        var dir = { x: 1, y: 0 };
        var food = { x: 0, y: 0 };
        var manual = false;

        function reset() {
            var y = Math.floor(rows / 2);
            body = [{ x: 4, y: y }, { x: 3, y: y }, { x: 2, y: y }];
            dir = { x: 1, y: 0 };
            place();
        }
        function key(/** @type {{x: number, y: number}} */ p) { return p.x + ',' + p.y; }
        function inside(/** @type {{x: number, y: number}} */ p) { return p.x >= 0 && p.y >= 0 && p.x < cols && p.y < rows; }
        function place() {
            var taken = new Set(body.map(key));
            var free = [];
            for (var x = 0; x < cols; x++) { for (var y = 0; y < rows; y++) { if (!taken.has(x + ',' + y)) { free.push({ x: x, y: y }); } } }
            food = free.length ? free[Math.floor(Math.random() * free.length)] : { x: -1, y: -1 };
        }
        var DIRS = [{ x: 1, y: 0 }, { x: -1, y: 0 }, { x: 0, y: 1 }, { x: 0, y: -1 }];
        /* Breadth-first route from the head to `goal` around the body (the tail
           moves away, so it does not block); the first step, or null. */
        function route(/** @type {{x: number, y: number}} */ goal) {
            var blocked = new Set(body.slice(0, -1).map(key));
            var start = body[0];
            /** @type {Map<string, string|null>} */
            var from = new Map([[key(start), null]]);
            var queue = [start];
            while (queue.length) {
                var cur = /** @type {{x: number, y: number}} */ (queue.shift());
                if (cur.x === goal.x && cur.y === goal.y) {
                    var k = key(cur);
                    var prev = from.get(k);
                    while (prev && prev !== key(start)) { k = prev; prev = from.get(k); }
                    var parts = k.split(',');
                    return { x: +parts[0] - start.x, y: +parts[1] - start.y };
                }
                for (var i = 0; i < 4; i++) {
                    var n = { x: cur.x + DIRS[i].x, y: cur.y + DIRS[i].y };
                    if (!inside(n) || blocked.has(key(n)) || from.has(key(n))) { continue; }
                    from.set(key(n), key(cur));
                    queue.push(n);
                }
            }
            return null;
        }
        function autopilot() {
            var step = route(food) || route(body[body.length - 1]);
            if (!step) {
                var blocked = new Set(body.map(key));
                step = DIRS.filter(function (d) { var n = { x: body[0].x + d.x, y: body[0].y + d.y }; return inside(n) && !blocked.has(key(n)); })[0] || null;
            }
            if (step) { dir = step; }
        }
        function tick() {
            if (!manual) { autopilot(); }
            var head = { x: body[0].x + dir.x, y: body[0].y + dir.y };
            var hitsSelf = body.slice(0, -1).some(function (p) { return p.x === head.x && p.y === head.y; });
            if (!inside(head) || hitsSelf) { reset(); return; }
            body.unshift(head);
            if (head.x === food.x && head.y === food.y) {
                // A full grid is a win: start over rather than freeze.
                if (body.length > cols * rows * 0.6) { reset(); return; }
                place();
            } else {
                body.pop();
            }
        }
        function draw() {
            ctx.fillStyle = C.bg;
            ctx.fillRect(0, 0, w, h);
            ctx.fillStyle = C.dot;
            for (var x = 0; x < cols; x++) {
                for (var y = 0; y < rows; y++) {
                    ctx.beginPath();
                    ctx.arc(ox + x * CELL + CELL / 2, oy + y * CELL + CELL / 2, 1, 0, Math.PI * 2);
                    ctx.fill();
                }
            }
            ctx.fillStyle = C.food;
            ctx.beginPath();
            ctx.arc(ox + food.x * CELL + CELL / 2, oy + food.y * CELL + CELL / 2, CELL * 0.3, 0, Math.PI * 2);
            ctx.fill();
            ctx.fillStyle = C.body;
            body.forEach(function (p, i) {
                ctx.beginPath();
                ctx.arc(ox + p.x * CELL + CELL / 2, oy + p.y * CELL + CELL / 2, i === 0 ? CELL * 0.46 : CELL * 0.38, 0, Math.PI * 2);
                ctx.fill();
            });
            var hx = ox + body[0].x * CELL + CELL / 2;
            var hy = oy + body[0].y * CELL + CELL / 2;
            ctx.fillStyle = C.bg;
            [-1, 1].forEach(function (s) {
                ctx.beginPath();
                ctx.arc(hx + dir.x * 2 + (dir.y !== 0 ? s * 2.5 : 0), hy + dir.y * 2 + (dir.x !== 0 ? s * 2.5 : 0), 1.3, 0, Math.PI * 2);
                ctx.fill();
            });
        }

        reset();
        draw();
        var calm = global.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var raf = 0;
        var last = 0;
        var seen = true;
        function frame(/** @type {number} */ now) {
            raf = global.requestAnimationFrame(frame);
            if (doc.hidden || !seen || now - last < 110) { return; }
            last = now;
            tick();
            draw();
        }
        if (!calm) { raf = global.requestAnimationFrame(frame); }
        var io = 'IntersectionObserver' in global
            ? new IntersectionObserver(function (e) { seen = e[0].isIntersecting; })
            : null;
        if (io) { io.observe(canvas); }

        canvas.tabIndex = 0;
        canvas.addEventListener('keydown', function (e) {
            /** @type {Record<string, {x: number, y: number}>} */
            var map = { ArrowUp: { x: 0, y: -1 }, KeyW: { x: 0, y: -1 }, ArrowDown: { x: 0, y: 1 }, KeyS: { x: 0, y: 1 }, ArrowLeft: { x: -1, y: 0 }, KeyA: { x: -1, y: 0 }, ArrowRight: { x: 1, y: 0 }, KeyD: { x: 1, y: 0 } };
            if (e.key === 'Escape') { manual = false; e.preventDefault(); e.stopPropagation(); return; }
            var next = map[e.code] || map[e.key];
            if (!next) { return; }
            e.preventDefault();
            // No turning back into the neck.
            if (next.x === -dir.x && next.y === -dir.y) { return; }
            manual = true;
            dir = next;
        });

        return function stop() {
            global.cancelAnimationFrame(raf);
            if (io) { io.disconnect(); }
        };
    }

    /** @param {HTMLElement} host @param {any} T */
    function show(host, T) {
        var kind = choice();
        if (!kind) { return null; }
        var W = (T && T.wait) || {};
        var card = doc.createElement('figure');
        card.className = 'flute-ai-wait';
        var stop = function () {};

        function snakeInto() {
            var canvas = doc.createElement('canvas');
            canvas.className = 'flute-ai-wait__stage';
            canvas.setAttribute('aria-label', W.caption || '');
            card.insertBefore(canvas, card.firstChild);
            stop = snake(canvas);
        }

        if (kind === 'video') {
            var src = waitVideo() || {};
            var video = doc.createElement('video');
            video.className = 'flute-ai-wait__stage';
            video.muted = true;
            video.loop = true;
            video.playsInline = true;
            video.preload = 'none';
            video.setAttribute('aria-hidden', 'true');
            [['webm', 'video/webm'], ['mp4', 'video/mp4']].forEach(function (s) {
                if (!src[s[0]]) { return; }
                var source = doc.createElement('source');
                source.src = src[s[0]];
                source.type = s[1];
                video.appendChild(source);
            });
            // A missing or broken clip falls back to the snake.
            video.addEventListener('error', function () { video.remove(); snakeInto(); }, true);
            card.appendChild(video);
            var played = video.play();
            if (played && played.catch) { played.catch(function () { if (video.isConnected) { video.remove(); snakeInto(); } }); }
            stop = function () { video.pause(); video.removeAttribute('src'); };
        } else {
            snakeInto();
        }

        var cap = doc.createElement('figcaption');
        cap.textContent = W.caption || '';
        var close = doc.createElement('button');
        close.type = 'button';
        close.className = 'flute-ai-wait__close';
        close.setAttribute('aria-label', W.close || '');
        close.innerHTML = global.FluteAIPrimitives.svg(global.FluteAIPrimitives.ICONS.x);
        card.appendChild(cap);
        card.appendChild(close);
        host.appendChild(card);

        var gone = false;
        function hide() {
            if (gone) { return; }
            gone = true;
            stop();
            card.classList.add('is-leaving');
            global.setTimeout(function () { card.remove(); }, 180);
        }
        close.addEventListener('click', hide);
        return { hide: hide };
    }

    global.FluteAIWait = { show: show };
})(window);
