// @ts-check
/**
 * FluteStore chunk: the store registry and the DOM bindings (x-scope, x-text, x-show, x-model, x-effect,
 * x-on:, :attr / x-bind:, <template x-for / x-if>). walk() is idempotent, so the DEV hot-reload morph can
 * re-run start() without double-binding.
 */
(function (global) {
    if (global.FluteStore && global.FluteStore.__version) {
        return;
    }

    var parts = (global.__fluteStoreParts = global.__fluteStoreParts || /** @type {FluteStoreParts} */ ({}));
    var doc = global.document;
    var effect = parts.effect;
    var stopEffect = parts.stopEffect;
    var collectEffects = parts.collectEffects;
    var reactive = parts.reactive;
    var isObj = parts.isObj;
    var parse = parts.parse;
    var refOf = parts.refOf;
    var run = parts.run;
    var warn = parts.warn;

    /** @param {ArrayLike<any>} a */
    var slice = function (a) {
        return Array.prototype.slice.call(a);
    };

    /** @type {Record<string, any>} */
    var stores = {};

    var boundEls = typeof WeakSet !== 'undefined' ? new WeakSet() : null;

    /** @param {any} el @param {any[]} chain */
    function walk(el, chain) {
        if (el.nodeType !== 1) {
            return;
        }
        if (boundEls && boundEls.has(el)) {
            return; // idempotent re-walk (used after the hot-reload morph)
        }

        // <template x-for> / <template x-if> own their subtree.
        if (el.tagName === 'TEMPLATE') {
            var forExpr = el.getAttribute('x-for');
            if (forExpr) {
                if (boundEls) {
                    boundEls.add(el);
                }
                bindFor(el, forExpr, chain);
                return;
            }
            var ifExpr = el.getAttribute('x-if');
            if (ifExpr) {
                if (boundEls) {
                    boundEls.add(el);
                }
                bindIf(el, ifExpr, chain);
                return;
            }
        }

        var sc = el.getAttribute('x-scope');
        if (sc && stores[sc]) {
            chain = [stores[sc]].concat(chain);
        }

        if (boundEls) {
            boundEls.add(el);
        }

        var attrs = slice(el.attributes);
        for (var i = 0; i < attrs.length; i++) {
            bindAttr(el, attrs[i].name, attrs[i].value, chain);
        }

        var child = el.firstElementChild;
        while (child) {
            var nextSib = child.nextElementSibling;
            walk(child, chain);
            child = nextSib;
        }
    }

    /** @param {any} el @param {string} name @param {string} expr @param {any[]} chain */
    function bindAttr(el, name, expr, chain) {
        if (name === 'x-text') {
            effect(function () {
                el.textContent = toStr(run(expr, chain));
            });
        } else if (name === 'x-show') {
            effect(function () {
                el.style.display = run(expr, chain) ? '' : 'none';
            });
        } else if (name === 'x-model') {
            bindModel(el, expr, chain);
        } else if (name === 'x-effect') {
            effect(function () {
                run(expr, chain);
            });
        } else if (name.indexOf('x-on:') === 0) {
            bindOn(el, name.slice(5), expr, chain);
        } else if (name.indexOf('x-bind:') === 0 || name.charAt(0) === ':') {
            var attr = name.indexOf('x-bind:') === 0 ? name.slice(7) : name.slice(1);
            if (attr === 'class') {
                var base = el.getAttribute('class') || '';
                effect(function () {
                    el.setAttribute('class', mergeClass(base, run(expr, chain)));
                });
            } else {
                effect(function () {
                    applyBoundAttr(el, attr, run(expr, chain));
                });
            }
        }
    }

    /** @param {any} el @param {string} spec "click.prevent.stop" @param {string} expr @param {any[]} chain */
    function bindOn(el, spec, expr, chain) {
        var parts = spec.split('.');
        var evt = parts[0];
        var mods = parts.slice(1);
        var handler = function (/** @type {any} */ ev) {
            if (mods.indexOf('self') !== -1 && ev.target !== ev.currentTarget) {
                return;
            }
            if (mods.indexOf('prevent') !== -1) {
                ev.preventDefault();
            }
            if (mods.indexOf('stop') !== -1) {
                ev.stopPropagation();
            }
            run(expr, [{ $event: ev }].concat(chain));
        };
        if (mods.indexOf('debounce') !== -1) {
            handler = debounce(handler, 250);
        }
        el.addEventListener(evt, handler, mods.indexOf('once') !== -1 ? { once: true } : false);
    }

    // Shared with the admin runtime — see Core/Template/Resources/js/flute-bridge.js.
    var debounce = (global.Flute && global.Flute.debounce) || function (/** @type {Function} */ fn, /** @type {number} */ ms) {
        /** @type {any} */
        var t;
        return function (/** @type {any} */ ev) {
            clearTimeout(t);
            t = setTimeout(function () { fn(ev); }, ms);
        };
    };

    /**
     * x-for on a <template>; keyed rows reuse DOM nodes so focus and input state survive reorders.
     * @param {any} tpl @param {string} expr @param {any[]} chain
     */
    function bindFor(tpl, expr, chain) {
        var m = expr.match(/^\s*(?:\(\s*([A-Za-z_$][\w$]*)\s*,\s*([A-Za-z_$][\w$]*)\s*\)|([A-Za-z_$][\w$]*))\s+in\s+([\s\S]+)$/);
        if (!m) {
            warn('bad x-for: ' + expr);
            return;
        }
        var itemName = m[1] || m[3];
        var idxName = m[2] || null;
        var listExpr = m[4];
        var keyExpr = tpl.getAttribute(':key') || tpl.getAttribute('x-bind:key') || null;
        var parent = tpl.parentNode;
        var anchor = doc.createComment('x-for');
        parent.insertBefore(anchor, tpl);

        /** @typedef {{key: string, locals: any, nodes: any[], effects: FluteStoreEffect[]}} Row */
        /** @type {Row[]} */
        var entries = [];

        /** @param {any} item @param {number} index @returns {Row} */
        function makeRow(item, index) {
            /** @type {Record<string, any>} */
            var localsRaw = {};
            localsRaw[itemName] = item;
            if (idxName) {
                localsRaw[idxName] = index;
            }
            var locals = reactive(localsRaw);
            var rowChain = [locals].concat(chain);
            var frag = tpl.content.cloneNode(true);
            var els = slice(frag.children);
            /** @type {FluteStoreEffect[]} */
            var sink = [];
            collectEffects(sink, function () {
                for (var w = 0; w < els.length; w++) {
                    walk(els[w], rowChain);
                }
            });
            return { key: '', locals: locals, nodes: els, effects: sink };
        }
        /** @param {Row} e */
        function disposeRow(e) {
            for (var d = 0; d < e.effects.length; d++) {
                stopEffect(e.effects[d]);
            }
            for (var r = 0; r < e.nodes.length; r++) {
                if (e.nodes[r].parentNode) {
                    e.nodes[r].parentNode.removeChild(e.nodes[r]);
                }
            }
        }
        /** @param {Row} e */
        function place(e) {
            for (var n = 0; n < e.nodes.length; n++) {
                parent.insertBefore(e.nodes[n], anchor);
            }
        }

        effect(function () {
            var list = run(listExpr, chain);
            if (!list || typeof list.length !== 'number') {
                list = [];
            }

            if (!keyExpr) {
                for (var x = 0; x < entries.length; x++) {
                    disposeRow(entries[x]);
                }
                entries = [];
                for (var j = 0; j < list.length; j++) {
                    var e0 = makeRow(list[j], j);
                    place(e0);
                    entries.push(e0);
                }
                return;
            }

            /** @type {Record<string, Row>} */
            var oldByKey = {};
            entries.forEach(function (e) {
                oldByKey[e.key] = e;
            });
            /** @type {Record<string, boolean>} */
            var used = {};
            /** @type {Row[]} */
            var next = [];
            for (var i = 0; i < list.length; i++) {
                var item = list[i];
                /** @type {Record<string, any>} */
                var keyLocals = {};
                keyLocals[itemName] = item;
                if (idxName) {
                    keyLocals[idxName] = i;
                }
                var key = String(run(keyExpr, [keyLocals].concat(chain)));
                var e = oldByKey[key];
                if (e && !used[key]) {
                    used[key] = true;
                    e.locals[itemName] = item; // reactive → row effects re-run
                    if (idxName) {
                        e.locals[idxName] = i;
                    }
                } else {
                    e = makeRow(item, i);
                    e.key = key;
                }
                next.push(e);
            }
            entries.forEach(function (e) {
                if (!used[e.key]) {
                    disposeRow(e);
                }
            });
            next.forEach(place); // insertBefore(anchor) reorders existing nodes in place
            entries = next;
        });
    }

    /**
     * @param {any} tpl @param {string} expr @param {any[]} chain
     */
    function bindIf(tpl, expr, chain) {
        var parent = tpl.parentNode;
        var anchor = doc.createComment('x-if');
        parent.insertBefore(anchor, tpl);
        /** @type {{nodes: any[], effects: FluteStoreEffect[]} | null} */
        var entry = null;
        effect(function () {
            var show = !!run(expr, chain);
            if (show && !entry) {
                var frag = tpl.content.cloneNode(true);
                var els = slice(frag.children);
                /** @type {FluteStoreEffect[]} */
                var sink = [];
                collectEffects(sink, function () {
                    for (var w = 0; w < els.length; w++) {
                        walk(els[w], chain);
                    }
                });
                for (var n = 0; n < els.length; n++) {
                    parent.insertBefore(els[n], anchor);
                }
                entry = { nodes: els, effects: sink };
            } else if (!show && entry) {
                for (var d = 0; d < entry.effects.length; d++) {
                    stopEffect(entry.effects[d]);
                }
                for (var r = 0; r < entry.nodes.length; r++) {
                    if (entry.nodes[r].parentNode) {
                        entry.nodes[r].parentNode.removeChild(entry.nodes[r]);
                    }
                }
                entry = null;
            }
        });
    }

    /** @param {any} el @param {string} expr @param {any[]} chain */
    function bindModel(el, expr, chain) {
        var checkbox = el.type === 'checkbox';
        effect(function () {
            var v = run(expr, chain);
            if (checkbox) {
                el.checked = !!v;
            } else if (el.value !== v) {
                el.value = v == null ? '' : v;
            }
        });
        el.addEventListener('input', function () {
            var raw = checkbox
                ? el.checked
                : ( el.type === 'number' && el.value !== '' ? Number(el.value) : el.value );
            try {
                refOf(parse(expr)[0], chain).set(raw);
            } catch (e) {
                warn('x-model set failed: ' + expr, e);
            }
        });
    }

    // Store data never becomes an event handler, a document (srcdoc) or a script URL.
    var BINDABLE = /^(?:aria-[a-z-]+|id|title|alt|lang|dir|role|name|type|value|placeholder|disabled|hidden|checked|selected|readonly|required|multiple|open|min|max|step|minlength|maxlength|pattern|rows|cols|size|tabindex|for|width|height|colspan|rowspan|target|rel|download|loading|autocomplete|inputmode|href|src|action|formaction)$/;
    var URL_ATTR = /^(?:href|src|action|formaction)$/;
    var SCRIPT_URL = /^(?:javascript|data|vbscript|file)\s*:/i;

    /** @param {any} el @param {string} attr @param {any} value */
    function applyBoundAttr(el, attr, value) {
        attr = attr.toLowerCase();
        if (!BINDABLE.test(attr)) {
            warn('refused binding to attribute: ' + attr);
            return;
        }
        if (URL_ATTR.test(attr) && typeof value !== 'boolean' && value != null
            && SCRIPT_URL.test(String(value).replace(/[\x00-\x20\x7F]+/g, ''))) {
            warn('refused unsafe URL in :' + attr);
            value = null;
        }
        if (value === false || value == null) {
            el.removeAttribute(attr);
        } else if (value === true) {
            el.setAttribute(attr, '');
        } else {
            el.setAttribute(attr, String(value));
        }
    }

    /** @param {string} base @param {any} value */
    function mergeClass(base, value) {
        var out = base ? [base] : [];
        if (typeof value === 'string') {
            out.push(value);
        } else if (Array.isArray(value)) {
            out.push(value.filter(Boolean).join(' '));
        } else if (isObj(value)) {
            Object.keys(value).forEach(function (cls) {
                if (value[cls]) {
                    out.push(cls);
                }
            });
        }
        return out.join(' ').trim();
    }

    /** @param {any} v */
    function toStr(v) {
        return v == null ? '' : String(v);
    }

    parts.stores = stores;
    parts.walk = walk;
})(typeof window !== 'undefined' ? window : /** @type {Window & typeof globalThis} */ (globalThis));
