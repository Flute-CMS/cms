// @ts-check
/**
 * FluteStore chunk: the expression parser. A tokenizer and a recursive-descent parser into cached ASTs;
 * nothing here runs code (no eval, no new Function: CSP-safe).
 */
(function (global) {
    if (global.FluteStore && global.FluteStore.__version) {
        return;
    }

    var parts = (global.__fluteStoreParts = global.__fluteStoreParts || /** @type {FluteStoreParts} */ ({}));

    /** @typedef {{ type: string, [k: string]: any }} Node */

    var PUNCT = [
        '===', '!==', '==', '!=', '<=', '>=', '&&', '||',
        '++', '--', '+=', '-=', '*=', '/=',
        '(', ')', '{', '}', '[', ']', '.', ',', '?', ':', '!', '+', '-', '*', '/', '%', '<', '>', '=',
    ];

    /** @param {string} src */
    function tokenize(src) {
        var toks = [];
        var i = 0;
        var n = src.length;
        while (i < n) {
            var c = src[i];
            if (c === ' ' || c === '\t' || c === '\n' || c === '\r') {
                i++;
                continue;
            }
            if (c === '"' || c === "'") {
                var q = c;
                var j = i + 1;
                var s = '';
                while (j < n && src[j] !== q) {
                    if (src[j] === '\\' && j + 1 < n) {
                        s += src[j + 1];
                        j += 2;
                    } else {
                        s += src[j++];
                    }
                }
                toks.push({ t: 'str', v: s });
                i = j + 1;
                continue;
            }
            if (c >= '0' && c <= '9') {
                var k = i;
                while (k < n && ( ( src[k] >= '0' && src[k] <= '9' ) || src[k] === '.' )) {
                    k++;
                }
                toks.push({ t: 'num', v: src.slice(i, k) });
                i = k;
                continue;
            }
            if (/[A-Za-z_$]/.test(c)) {
                var m = i;
                while (m < n && /[A-Za-z0-9_$]/.test(src[m])) {
                    m++;
                }
                toks.push({ t: 'ident', v: src.slice(i, m) });
                i = m;
                continue;
            }
            var matched = null;
            for (var p = 0; p < PUNCT.length; p++) {
                if (src.substr(i, PUNCT[p].length) === PUNCT[p]) {
                    matched = PUNCT[p];
                    break;
                }
            }
            if (matched) {
                toks.push({ t: 'punc', v: matched });
                i += matched.length;
                continue;
            }
            throw new Error('Unexpected char "' + c + '" in: ' + src);
        }
        toks.push({ t: 'eof', v: '' });
        return toks;
    }

    /** @type {Record<string, Node[]>} */
    var astCache = Object.create(null);

    /** @param {string} src @returns {Node[]} */
    function parse(src) {
        if (astCache[src]) {
            return astCache[src];
        }
        var toks = tokenize(src);
        var pos = 0;
        function peek() {
            return toks[pos];
        }
        function next() {
            return toks[pos++];
        }
        /** @param {string} v */
        function eat(v) {
            if (toks[pos].v === v) {
                return toks[pos++];
            }
            throw new Error('Expected "' + v + '" got "' + toks[pos].v + '"');
        }
        /** @param {string} v */
        function isPunc(v) {
            return peek().t === 'punc' && peek().v === v;
        }
        function parseProgram() {
            var stmts = [parseAssign()];
            while (isPunc(';')) {
                next();
                if (peek().t === 'eof') {
                    break;
                }
                stmts.push(parseAssign());
            }
            return stmts;
        }
        /** @returns {Node} */
        function parseAssign() {
            var left = parseTernary();
            if (peek().t === 'punc' && /^(=|\+=|-=|\*=|\/=)$/.test(peek().v)) {
                var op = next().v;
                return { type: 'Assign', op: op, target: left, value: parseAssign() };
            }
            return left;
        }
        /** @returns {Node} */
        function parseTernary() {
            var cond = parseBinary(0);
            if (isPunc('?')) {
                next();
                var cons = parseAssign();
                eat(':');
                return { type: 'Ternary', cond: cond, cons: cons, alt: parseAssign() };
            }
            return cond;
        }
        var BIN = [
            ['||'], ['&&'],
            ['===', '!==', '==', '!='],
            ['<', '<=', '>', '>='],
            ['+', '-'], ['*', '/', '%'],
        ];
        /** @param {number} level @returns {Node} */
        function parseBinary(level) {
            if (level >= BIN.length) {
                return parseUnary();
            }
            var left = parseBinary(level + 1);
            while (peek().t === 'punc' && BIN[level].indexOf(peek().v) !== -1) {
                var op = next().v;
                var right = parseBinary(level + 1);
                left = { type: op === '&&' || op === '||' ? 'Logical' : 'Binary', op: op, left: left, right: right };
            }
            return left;
        }
        /** @returns {Node} */
        function parseUnary() {
            if (peek().t === 'punc' && /^(!|-|\+)$/.test(peek().v)) {
                return { type: 'Unary', op: next().v, arg: parseUnary() };
            }
            if (peek().t === 'punc' && ( peek().v === '++' || peek().v === '--' )) {
                return { type: 'Update', op: next().v, prefix: true, arg: parseUnary() };
            }
            return parsePostfix();
        }
        /** @returns {Node} */
        function parsePostfix() {
            var node = parseCallMember();
            if (peek().t === 'punc' && ( peek().v === '++' || peek().v === '--' )) {
                return { type: 'Update', op: next().v, prefix: false, arg: node };
            }
            return node;
        }
        /** @returns {Node} */
        function parseCallMember() {
            var node = parsePrimary();
            while (true) {
                if (isPunc('.')) {
                    next();
                    node = { type: 'Member', obj: node, prop: next().v };
                } else if (isPunc('(')) {
                    next();
                    var args = [];
                    if (!isPunc(')')) {
                        args.push(parseAssign());
                        while (isPunc(',')) {
                            next();
                            args.push(parseAssign());
                        }
                    }
                    eat(')');
                    node = { type: 'Call', callee: node, args: args };
                } else {
                    break;
                }
            }
            return node;
        }
        /** @returns {Node} */
        function parsePrimary() {
            var tk = peek();
            if (tk.t === 'num') {
                next();
                return { type: 'Lit', value: Number(tk.v) };
            }
            if (tk.t === 'str') {
                next();
                return { type: 'Lit', value: tk.v };
            }
            if (tk.t === 'ident') {
                next();
                if (tk.v === 'true') {
                    return { type: 'Lit', value: true };
                }
                if (tk.v === 'false') {
                    return { type: 'Lit', value: false };
                }
                if (tk.v === 'null') {
                    return { type: 'Lit', value: null };
                }
                if (tk.v === 'undefined') {
                    return { type: 'Lit', value: undefined };
                }
                return { type: 'Ident', name: tk.v };
            }
            if (isPunc('(')) {
                next();
                var e = parseAssign();
                eat(')');
                return e;
            }
            if (isPunc('{')) {
                next();
                var props = [];
                if (!isPunc('}')) {
                    do {
                        var key = next().v;
                        eat(':');
                        props.push({ key: key, value: parseAssign() });
                    } while (isPunc(',') && next());
                }
                eat('}');
                return { type: 'Obj', props: props };
            }
            if (isPunc('[')) {
                next();
                var items = [];
                if (!isPunc(']')) {
                    items.push(parseAssign());
                    while (isPunc(',')) {
                        next();
                        items.push(parseAssign());
                    }
                }
                eat(']');
                return { type: 'Arr', items: items };
            }
            throw new Error('Unexpected token "' + tk.v + '"');
        }
        var program = parseProgram();
        if (peek().t !== 'eof') {
            throw new Error('Trailing tokens after expression: ' + src);
        }
        astCache[src] = program;
        return program;
    }

    parts.parse = parse;
})(typeof window !== 'undefined' ? window : /** @type {Window & typeof globalThis} */ (globalThis));
