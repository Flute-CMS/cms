// @ts-check
/**
 * FluteStore chunk: the expression interpreter. Walks a parsed AST against the scope chain; names and values
 * on the blocked lists are refused.
 */
(function (global) {
    if (global.FluteStore && global.FluteStore.__version) {
        return;
    }

    var parts = (global.__fluteStoreParts = global.__fluteStoreParts || /** @type {FluteStoreParts} */ ({}));
    var BLOCKED_NAMES = parts.blockedNames;
    var BLOCKED_VALUES = parts.blockedValues;
    var BLOCKED_FN_NAME = parts.blockedFnName;
    var parse = parts.parse;
    var warn = parts.warn;

    /** @typedef {FluteStoreNode} Node */

    /** @param {string} name @returns {string} */
    function safeName(name) {
        if (BLOCKED_NAMES.indexOf(name) >= 0) {
            throw new Error('Refused member "' + name + '"');
        }
        return name;
    }

    /** @param {any} v @returns {any} */
    function safeValue(v) {
        // By name too: another realm (an iframe, a popup) has its own Function; a native name cannot be reassigned.
        if (v != null && (BLOCKED_VALUES.indexOf(v) >= 0 || (typeof v === 'function' && BLOCKED_FN_NAME.test(v.name)))) {
            throw new Error('Refused value');
        }
        return v;
    }

    /** @param {any[]} chain @param {string} name */
    function chainOwner(chain, name) {
        for (var i = 0; i < chain.length; i++) {
            if (chain[i] && name in chain[i]) {
                return chain[i];
            }
        }
        return chain[chain.length - 1];
    }

    /** @param {Node} node @param {any[]} chain @returns {any} */
    function evalNode(node, chain) {
        switch (node.type) {
            case 'Lit':
                return node.value;
            case 'Obj':
                /** @type {Record<string, any>} */
                var obj = {};
                node.props.forEach(function (/** @type {any} */ pr) {
                    obj[safeName(pr.key)] = evalNode(pr.value, chain);
                });
                return obj;
            case 'Arr':
                return node.items.map(function (/** @type {Node} */ it) {
                    return evalNode(it, chain);
                });
            case 'Ident':
                var owner = chainOwner(chain, safeName(node.name));
                return owner ? safeValue(owner[node.name]) : undefined;
            case 'Member':
                var o = evalNode(node.obj, chain);
                return o == null ? undefined : safeValue(o[safeName(node.prop)]);
            case 'Call':
                var fn = evalNode(node.callee, chain);
                var args = node.args.map(function (/** @type {Node} */ a) {
                    return evalNode(a, chain);
                });
                return typeof fn === 'function' ? safeValue(fn.apply(null, args)) : undefined;
            case 'Unary':
                var u = evalNode(node.arg, chain);
                return node.op === '!' ? !u : node.op === '-' ? -u : +u;
            case 'Binary':
                return binOp(node.op, evalNode(node.left, chain), evalNode(node.right, chain));
            case 'Logical':
                var l = evalNode(node.left, chain);
                if (node.op === '&&') {
                    return l ? evalNode(node.right, chain) : l;
                }
                return l ? l : evalNode(node.right, chain);
            case 'Ternary':
                return evalNode(node.cond, chain) ? evalNode(node.cons, chain) : evalNode(node.alt, chain);
            case 'Assign':
                var ref = refOf(node.target, chain);
                var rv = node.value ? evalNode(node.value, chain) : undefined;
                var nv = node.op === '=' ? rv : binOp(node.op.charAt(0), ref.get(), rv);
                ref.set(nv);
                return nv;
            case 'Update':
                var r = refOf(node.arg, chain);
                var old = Number(r.get());
                var upd = node.op === '++' ? old + 1 : old - 1;
                r.set(upd);
                return node.prefix ? upd : old;
            default:
                return undefined;
        }
    }

    /** @param {string} op @param {any} a @param {any} b */
    function binOp(op, a, b) {
        switch (op) {
            case '+': return a + b;
            case '-': return a - b;
            case '*': return a * b;
            case '/': return a / b;
            case '%': return a % b;
            case '<': return a < b;
            case '<=': return a <= b;
            case '>': return a > b;
            case '>=': return a >= b;
            case '==': return a == b;
            case '!=': return a != b;
            case '===': return a === b;
            case '!==': return a !== b;
            default: return undefined;
        }
    }

    /** @param {Node} node @param {any[]} chain */
    function refOf(node, chain) {
        if (node.type === 'Ident') {
            var owner = chainOwner(chain, safeName(node.name));
            return {
                get: function () {
                    return owner ? owner[node.name] : undefined;
                },
                set: function (/** @type {any} */ v) {
                    if (owner) {
                        owner[node.name] = v;
                    }
                },
            };
        }
        if (node.type === 'Member') {
            safeName(node.prop);
            var obj = evalNode(node.obj, chain);
            return {
                get: function () {
                    return obj == null ? undefined : obj[node.prop];
                },
                set: function (/** @type {any} */ v) {
                    if (obj != null) {
                        obj[node.prop] = v;
                    }
                },
            };
        }
        return { get: function () {}, set: function () {} };
    }

    /** @param {string} src @param {any[]} chain @returns {any} */
    function run(src, chain) {
        try {
            var prog = parse(src);
            var out;
            for (var i = 0; i < prog.length; i++) {
                out = evalNode(prog[i], chain);
            }
            return out;
        } catch (e) {
            warn('expression failed: ' + src, e);
            return undefined;
        }
    }

    parts.evalNode = evalNode;
    parts.refOf = refOf;
    parts.run = run;
})(typeof window !== 'undefined' ? window : /** @type {Window & typeof globalThis} */ (globalThis));
