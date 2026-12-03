// @ts-check
/** Status island API + queue: one activity at a time (toast, failure, busy); a second busy one rides in the bubble. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;
    var doc = global.document;
    var root = /** @type {HTMLElement} */ (doc.querySelector('[data-studio-island]'));

    if (!S || S.island || !root || !S.islandView) return;

    var V = S.islandView;
    /** @param {string} name */
    var part = function (name) { return /** @type {HTMLElement} */ (root.querySelector('[data-studio-island-' + name + ']')); };
    var shape = part('shape');
    var rest = part('rest');
    var act = part('act');
    var action = /** @type {HTMLButtonElement} */ (part('action'));
    var line = /** @type {HTMLElement} */ (root.querySelector('[data-studio-status]'));
    var TTL = 2600;

    /** @typedef {{ opts: StudioIslandOpts, left: number, deadline: number, timer?: number, handoff?: number, ended?: boolean }} Item */
    /** @type {Item[]} */
    var queue = [];
    /** @type {Item | null} */
    var current = null;
    /** @type {Item | null} the bubble's activity */
    var side = null;
    /** @type {StudioIslandOpts | null} what the activity row shows now */
    var painted = null;
    var paused = false;

    /** @param {StudioIslandOpts} o */
    function ttlOf(o) {
        return Math.max(o.ttl !== undefined ? o.ttl : TTL, o.action ? 6000 : 0);
    }

    /** 0 passing, 1 failure (kept until done), 2 busy. Lower goes first. @param {StudioIslandOpts} o */
    function rank(o) {
        return o.busy ? 2 : isFinite(ttlOf(o)) ? 0 : 1;
    }

    /** @param {StudioIslandOpts | null} prev the same activity's last opts (an in-place update) */
    function paint(prev) {
        V.morph(function () {
            var f = V.expanded() ? 'expanded' : current ? 'activity' : 'compact';

            root.setAttribute('data-form', f);
            rest.hidden = f !== 'compact';
            act.hidden = f !== 'activity';
            part('card').hidden = f !== 'expanded';
            root.toggleAttribute('data-busy', !!current && !!current.opts.busy);
            if (current) painted = V.fill(current.opts, f === 'activity' ? prev : null);
            // Long text wraps to two lines and the shape opens to its tall height.
            root.toggleAttribute('data-tall', f === 'activity' && line.offsetHeight > parseFloat(getComputedStyle(line).fontSize) * 2);
        }, { inPlace: !!prev });
    }

    /** Only an activity with an action waits while the pointer or focus is on its row. */
    function held() {
        return paused && !!current && !!current.opts.action;
    }

    /** @param {Item} item */
    function stop(item) {
        global.clearTimeout(item.timer);
        global.clearTimeout(item.handoff);
        item.handoff = 0;
    }

    /** A failure on screen hands a waiting toast its turn after one ttl (kept across updates), then comes back. @param {Item} item */
    function arm(item) {
        global.clearTimeout(item.timer);
        if (item === current && rank(item.opts) === 1 && queue.some(function (q) { return !rank(q.opts); })) {
            if (!item.handoff) item.handoff = global.setTimeout(function () { item.handoff = 0; demote(item); }, TTL);
            return;
        }
        stop(item);
        if (item.opts.busy || !isFinite(item.left) || (item === current && held())) return;
        item.deadline = Date.now() + item.left;
        item.timer = global.setTimeout(function () { end(item); }, item.left);
    }

    /** @param {Item} item @param {boolean} inPlace */
    function show(item, inPlace) {
        var prev = inPlace && current === item ? painted : null;

        current = item;
        item.left = ttlOf(item.opts);
        paint(prev);
        arm(item);
    }

    /** @param {Item} item */
    function demote(item) {
        stop(item);
        queue.unshift(item);
        show(/** @type {Item} */ (next()), false);
        settle();
    }

    /** The bubble takes a queued busy activity while a busy one or a failure holds the island. */
    function settle() {
        if (side || !current || !rank(current.opts)) return;
        var key = current.opts.key;
        var at = queue.findIndex(function (q) { return !!q.opts.busy && q.opts.key !== key; });

        if (at !== -1) bubble(queue.splice(at, 1)[0]);
    }

    /** @param {Item} item */
    function bubble(item) {
        side = item;
        item.left = ttlOf(item.opts);
        V.bubble(item.opts);
    }

    /** Next from the queue: lowest rank, then oldest. */
    function next() {
        var best = queue.reduce(function (b, q, i) { return b === -1 || rank(q.opts) < rank(queue[b].opts) ? i : b; }, -1);

        return best === -1 ? null : queue.splice(best, 1)[0];
    }

    /** @param {Item} item */
    function route(item) {
        var o = item.opts;

        if (!current) return show(item, false);
        if (o.busy && rank(current.opts) && !side) return bubble(item);
        // Lower rank goes first; a failure also steps in front of a toast (which gets its turn back in arm()).
        if (rank(o) < rank(current.opts) || (rank(o) === 1 && !rank(current.opts))) {
            stop(current);
            queue.unshift(current);
            return show(item, false);
        }
        queue.push(item);
    }

    /** @param {Item} item */
    function end(item) {
        var at = queue.indexOf(item);

        item.ended = true;
        stop(item);
        if (at !== -1) queue.splice(at, 1);
        if (item === side) {
            side = null;
            V.bubble(null);
            return settle();
        }
        if (item !== current) return;
        current = null;
        paused = false;
        var after = next();

        if (side && (!after || rank(side.opts) <= rank(after.opts))) {
            if (after) queue.unshift(after);
            after = side;
            side = null;
            V.bubble(null);
        }
        if (after) show(after, false);
        else paint(null);
        settle();
    }

    /** @param {string} key */
    function find(key) {
        return [current, side].concat(queue).find(function (item) { return !!item && item.opts.key === key; }) || null;
    }

    /** @param {Item} item @param {StudioIslandOpts} o */
    function put(item, o) {
        var prev = item.opts;

        item.opts = o;
        // An update that lowers its priority lets a better waiting activity through.
        if (item === current) return rank(o) > rank(prev) && queue.some(function (q) { return rank(q.opts) < rank(o); }) ? demote(item) : show(item, true);
        if (item === side) {
            // A failure is too important for the bubble: it takes the island.
            if (rank(o) !== 1) {
                item.left = ttlOf(o);
                V.bubble(o, !!prev.busy && !o.busy);
                return arm(item);
            }
            side = null;
            V.bubble(null);
        } else if (queue.indexOf(item) !== -1) {
            queue.splice(queue.indexOf(item), 1);
        }
        route(item);
        settle();
    }

    /** @param {Item} item @returns {StudioIslandHandle} */
    function handle(item) {
        /** @param {Partial<StudioIslandOpts>} patch */
        function update(patch) {
            // A late update (a progress line already in flight when Stop ended the item) must not bring it back.
            if (item.ended) return;
            put(item, /** @type {StudioIslandOpts} */ (Object.assign({}, item.opts, patch)));
        }

        return {
            update: update,
            done: function (patch) {
                if (patch) update(Object.assign({ busy: false }, patch));
                else end(item);
            },
        };
    }

    /** @param {StudioIslandOpts} o @returns {StudioIslandHandle} */
    function say(o) {
        var item = o.key ? find(o.key) : null;

        if (item) return put(item, o), handle(item);
        route(item = { opts: o, left: 0, deadline: 0 });
        settle();

        return handle(item);
    }

    /** @param {boolean} [open] */
    function expand(open) { V.expand(open, function () { paint(null); }); }

    action.addEventListener('click', function (event) {
        var item = current;
        var run = item && item.opts.action ? item.opts.action.run : null;

        event.stopPropagation();
        if (!item || !run) return;
        // Ends first: the action runs once, and anything it says lands on a free island.
        end(item);
        /** @type {HTMLElement} */ (rest.hidden ? shape : rest.firstElementChild).focus({ preventScroll: true });
        run();
    });
    // A click on an activity opens the card too, so pages stay reachable while a failure waits for retry.
    act.addEventListener('click', function () { expand(true); });

    function pause() {
        if (paused) return;
        paused = true;
        if (!held() || !current) return;
        global.clearTimeout(current.timer);
        current.left = Math.max(0, current.deadline - Date.now());
    }

    function resume() {
        if (!paused || act.matches(':hover') || act.contains(doc.activeElement)) return;
        var was = held();

        paused = false;
        if (was && current) arm(current);
    }

    ['pointerenter', 'focusin'].forEach(function (type) { act.addEventListener(type, pause); });
    act.addEventListener('pointerleave', resume);
    act.addEventListener('focusout', function () { global.setTimeout(resume); });

    S.island = { say: say, expand: expand };
})(window);
