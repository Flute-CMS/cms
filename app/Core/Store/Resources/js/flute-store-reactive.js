// @ts-check
/**
 * FluteStore, first chunk: effects, signals, computed values and deep reactive proxies, plus the values
 * an expression may never reach. Chunks load in `ui::partials.store-scripts` order before flute-store.js,
 * sharing window.__fluteStoreParts.
 */
(function (global) {
    if (global.FluteStore && global.FluteStore.__version) {
        return;
    }

    var parts = (global.__fluteStoreParts = global.__fluteStoreParts || /** @type {FluteStoreParts} */ ({}));

    /** @type {ReactiveEffect | null} */
    var activeEffect = null;
    /** @type {ReactiveEffect[]} */
    var effectStack = [];
    /** @type {ReactiveEffect[] | null} */
    var effectSink = null;

    class ReactiveEffect {
        /**
         * @param {() => any} fn
         * @param {(() => void)} [scheduler]
         */
        constructor(fn, scheduler) {
            this.fn = fn;
            this.scheduler = scheduler;
            this.active = true;
            /** @type {Array<Set<ReactiveEffect>>} */
            this.deps = [];
        }

        run() {
            if (!this.active) {
                return undefined;
            }
            cleanup(this);
            try {
                effectStack.push(this);
                activeEffect = this;
                return this.fn();
            } finally {
                effectStack.pop();
                activeEffect = effectStack[effectStack.length - 1] || null;
            }
        }
    }

    /** @param {ReactiveEffect} eff */
    function cleanup(eff) {
        for (var i = 0; i < eff.deps.length; i++) {
            eff.deps[i].delete(eff);
        }
        eff.deps.length = 0;
    }

    /** @param {ReactiveEffect} eff */
    function stopEffect(eff) {
        cleanup(eff);
        eff.active = false;
    }

    /** @param {Set<ReactiveEffect>} dep */
    function track(dep) {
        if (activeEffect && !dep.has(activeEffect)) {
            dep.add(activeEffect);
            activeEffect.deps.push(dep);
        }
    }

    /** @param {Set<ReactiveEffect>} dep */
    function trigger(dep) {
        /** @type {ReactiveEffect[]} */
        var list = [];
        dep.forEach(function (e) {
            list.push(e);
        });
        for (var i = 0; i < list.length; i++) {
            var e = list[i];
            if (e !== activeEffect) {
                if (e.scheduler) {
                    e.scheduler();
                } else {
                    e.run();
                }
            }
        }
    }

    /**
     * @param {() => void} fn
     * @returns {(() => any) & { __effect: ReactiveEffect }}
     */
    function effect(fn) {
        var e = new ReactiveEffect(fn);
        if (effectSink) {
            effectSink.push(e);
        }
        e.run();
        var runner = function () {
            return e.run();
        };
        runner.__effect = e;
        return runner;
    }

    /**
     * Every effect created while `fn` runs lands in `sink`, so a rendered row can stop them all with it.
     * @param {ReactiveEffect[]} sink
     * @param {() => void} fn
     */
    function collectEffects(sink, fn) {
        var prev = effectSink;
        effectSink = sink;
        fn();
        effectSink = prev;
    }

    /**
     * @template T
     * @param {T} initial
     * @returns {{ value: T }}
     */
    function signal(initial) {
        var value = initial;
        /** @type {Set<ReactiveEffect>} */
        var dep = new Set();
        return {
            get value() {
                track(dep);
                return value;
            },
            set value(v) {
                if (v !== value) {
                    value = v;
                    trigger(dep);
                }
            },
        };
    }

    /**
     * @template T
     * @param {() => T} getter
     * @returns {{ readonly value: T }}
     */
    function computed(getter) {
        /** @type {Set<ReactiveEffect>} */
        var dep = new Set();
        /** @type {any} */
        var value;
        var dirty = true;
        var runner = new ReactiveEffect(getter, function () {
            if (!dirty) {
                dirty = true;
                trigger(dep);
            }
        });
        return {
            get value() {
                if (dirty) {
                    value = runner.run();
                    dirty = false;
                }
                track(dep);
                return value;
            },
        };
    }

    var reactiveCache = new WeakMap();

    // Expressions are data, not code: no path to prototypes or to anything that evaluates a string.
    var BLOCKED_NAMES = ['constructor', '__proto__', 'prototype', '__defineGetter__', '__defineSetter__', '__lookupGetter__', '__lookupSetter__'];
    /** @type {unknown[]} */
    var BLOCKED_VALUES = [
        Function,
        global.eval,
        global.setTimeout,
        global.setInterval,
        Object.prototype,
        Array.prototype,
        Function.prototype,
        String.prototype,
        Number.prototype,
        Boolean.prototype,
    ];

    var BLOCKED_FN_NAME = /^(bound )*(Function|eval|setTimeout|setInterval)$/;

    /** @param {any} v */
    function isObj(v) {
        return v !== null && typeof v === 'object';
    }

    /**
     * Deep: nested objects and arrays become reactive on access; methods are bound to the proxy so `this`-writes trigger.
     * @param {any} target @returns {any}
     */
    function reactive(target) {
        if (!isObj(target)) {
            return target;
        }
        if (reactiveCache.has(target)) {
            return reactiveCache.get(target);
        }
        /** @type {Record<string, Set<ReactiveEffect>>} */
        var deps = {};
        function depOf(/** @type {string} */ k) {
            return deps[k] || (deps[k] = new Set());
        }
        var proxy = new Proxy(target, {
            get: function (t, k) {
                var v = t[k];
                // Blocked values pass through unwrapped so the evaluator can still recognise and refuse them.
                if (typeof k === 'symbol' || BLOCKED_VALUES.indexOf(v) >= 0) {
                    return v;
                }
                if (typeof v === 'function') {
                    return v.bind(proxy);
                }
                track(depOf(k));
                return isObj(v) ? reactive(v) : v;
            },
            set: function (t, k, v) {
                var had = Object.prototype.hasOwnProperty.call(t, k);
                var old = t[k];
                t[k] = v;
                if (typeof k !== 'symbol' && (!had || old !== v)) {
                    trigger(depOf(k));
                    if (k !== 'length') {
                        trigger(depOf('length'));
                    }
                }
                return true;
            },
            deleteProperty: function (t, k) {
                var had = Object.prototype.hasOwnProperty.call(t, k);
                delete t[k];
                if (had && typeof k !== 'symbol') {
                    trigger(depOf(k));
                }
                return true;
            },
            has: function (t, k) {
                return k in t;
            },
        });
        reactiveCache.set(target, proxy);
        return proxy;
    }

    /** @param {string} msg @param {unknown} [err] */
    function warn(msg, err) {
        if (global.console && console.warn) {
            console.warn('[FluteStore] ' + msg, err || '');
        }
    }

    parts.effect = effect;
    parts.stopEffect = stopEffect;
    parts.collectEffects = collectEffects;
    parts.signal = signal;
    parts.computed = computed;
    parts.reactive = reactive;
    parts.isObj = isObj;
    parts.blockedNames = BLOCKED_NAMES;
    parts.blockedValues = BLOCKED_VALUES;
    parts.blockedFnName = BLOCKED_FN_NAME;
    parts.warn = warn;
})(typeof window !== 'undefined' ? window : /** @type {Window & typeof globalThis} */ (globalThis));
