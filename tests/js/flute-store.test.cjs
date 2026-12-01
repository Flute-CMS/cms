/**
 * FluteStore runtime tests (no build, no test framework). Run with a host Node:
 *
 *     node tests/js/flute-store.test.cjs
 *
 * Exit code is non-zero on the first failure, so CI and hooks can gate on it.
 */
'use strict';

function El(tag) {
    this.tagName = (tag || 'div').toUpperCase();
    this.nodeType = 1;
    this._a = {};
    this.children = [];
    this.parentNode = null;
    this.style = {};
    this._l = {};
    this._text = '';
    this.type = '';
    this.value = '';
    this.checked = false;
    if (this.tagName === 'TEMPLATE') {
        this.content = new El('#frag');
    }
}
Object.defineProperty(El.prototype, 'textContent', { get() { return this._text; }, set(v) { this._text = v == null ? '' : String(v); } });
El.prototype.setAttribute = function (k, v) { this._a[k] = String(v); };
El.prototype.removeAttribute = function (k) { delete this._a[k]; };
El.prototype.getAttribute = function (k) { return k in this._a ? this._a[k] : null; };
Object.defineProperty(El.prototype, 'attributes', { get() { var s = this; return Object.keys(this._a).map(function (n) { return { name: n, value: s._a[n] }; }); } });
Object.defineProperty(El.prototype, 'firstElementChild', { get() { return this.children.find(function (c) { return c.nodeType === 1; }) || null; } });
Object.defineProperty(El.prototype, 'nextElementSibling', { get() { if (!this.parentNode) return null; var ch = this.parentNode.children, i = ch.indexOf(this); for (var j = i + 1; j < ch.length; j++) if (ch[j].nodeType === 1) return ch[j]; return null; } });
El.prototype.appendChild = function (c) { c.parentNode = this; this.children.push(c); return c; };
El.prototype.insertBefore = function (node, ref) {
    var cur = this.children.indexOf(node);
    if (cur >= 0) this.children.splice(cur, 1); // move semantics like real DOM
    node.parentNode = this;
    var i = ref ? this.children.indexOf(ref) : -1;
    if (i < 0) this.children.push(node); else this.children.splice(i, 0, node);
    return node;
};
El.prototype.removeChild = function (node) { var i = this.children.indexOf(node); if (i >= 0) this.children.splice(i, 1); node.parentNode = null; return node; };
El.prototype.addEventListener = function (ev, fn) { (this._l[ev] = this._l[ev] || []).push(fn); };
El.prototype.fire = function (ev, arg) { (this._l[ev] || []).forEach(function (fn) { fn(arg); }); };
El.prototype.cloneNode = function (deep) { var c = new El(this.tagName); c._a = Object.assign({}, this._a); c._text = this._text; c.type = this.type; if (deep) { var src = this.tagName === 'TEMPLATE' ? this.content : this; src.children.forEach(function (ch) { (c.tagName === 'TEMPLATE' ? c.content : c).appendChild(ch.cloneNode(true)); }); } return c; };

global.document = {
    readyState: 'loading',
    body: new El('body'),
    querySelectorAll: function () { return []; },
    createComment: function () { return { nodeType: 8, parentNode: null }; },
    addEventListener: function () {},
    dispatchEvent: function () {},
};
global.CustomEvent = function (t, i) { this.type = t; this.detail = i && i.detail; };

// Minimal stand-in for Core/Template/Resources/js/flute-bridge.js's window.Flute —
// flute-store.js reuses its debounce() instead of defining its own.
global.Flute = {
    debounce: function (fn, ms) {
        var t;
        return function () {
            var args = arguments, self = this;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(self, args); }, ms);
        };
    },
};

// Page order (ui::partials.store-scripts): the chunks, then the entry point.
['flute-store-reactive', 'flute-store-parse', 'flute-store-eval', 'flute-store-dom'].forEach(function (chunk) {
    require('../../app/Core/Store/Resources/js/' + chunk + '.js');
});
var FS = require('../../app/Core/Store/Resources/js/flute-store.js');
var run = FS.__internal.run;
var reactive = FS.reactive;

var fails = 0;
function eq(a, b, m) { if (JSON.stringify(a) !== JSON.stringify(b)) { console.log('FAIL', m, '=>', JSON.stringify(a), '!=', JSON.stringify(b)); fails++; } else { console.log('ok  ', m); } }
function ok(c, m) { if (!c) { console.log('FAIL', m); fails++; } else { console.log('ok  ', m); } }

(function () {
    var s = reactive({ count: 0, step: 2 });
    var runs = 0, seen;
    FS.effect(function () { runs++; seen = s.count; });
    eq([runs, seen], [1, 0], 'effect initial run');
    s.count = 5; eq([runs, seen], [2, 5], 'react on tracked change');
    s.step = 9; eq(runs, 2, 'no rerun on untracked prop');
})();

(function () {
    var r = reactive({ flag: true, a: 1, b: 2 }), v;
    FS.effect(function () { v = r.flag ? r.a : r.b; });
    eq(v, 1, 'cond reads a');
    r.flag = false; eq(v, 2, 'switch to b');
    var before = v; r.a = 99; eq(v, before, 'a no longer tracked (cleanup)');
})();

(function () {
    var c = reactive({ x: 1 }), calls = 0;
    var d = FS.computed(function () { calls++; return c.x * 2; });
    eq(d.value, 2, 'computed value'); eq(calls, 1, 'computed once');
    d.value; eq(calls, 1, 'computed cached');
    c.x = 5; eq([d.value, calls], [10, 2], 'computed recompute');
})();

(function () {
    var s = reactive({ list: [1, 2], obj: { n: 1 } });
    var len = -1, nested = -1;
    FS.effect(function () { len = s.list.length; });
    FS.effect(function () { nested = s.obj.n; });
    eq([len, nested], [2, 1], 'deep initial');
    s.list.push(3); eq(len, 3, 'array push triggers (deep)');
    s.obj.n = 7; eq(nested, 7, 'nested object set triggers (deep)');
})();

(function () {
    var sc = reactive({ count: 3, step: 4, label: 'hi', inc: function () { this.count++; } });
    eq(run('count * step', [sc]), 12, 'arith');
    eq(run('count > 0 && step < 10', [sc]), true, 'logical');
    eq(run('count === 3 ? "y" : "n"', [sc]), 'y', 'ternary');
    eq(run('label + "!"', [sc]), 'hi!', 'concat');
    run('inc()', [sc]); eq(sc.count, 4, 'method mutates');
    eq(run('count++', [sc]), 4, 'postfix returns old'); eq(sc.count, 5, 'postfix incremented');
    eq(run('count += step', [sc]), 9, 'compound assign');
})();

(function () {
    var root = new El('div'); root.setAttribute('x-scope', 'ui');
    var box = new El('div'); box.setAttribute('x-text', 'count'); root.appendChild(box);
    var cls = new El('span'); cls.setAttribute('class', 'base'); cls.setAttribute(':class', '{ active: count > 0 }'); root.appendChild(cls);
    var btn = new El('button'); btn.setAttribute('x-on:click.prevent', 'count++'); root.appendChild(btn);

    FS.define('ui', { count: 0 });
    FS.start(root);

    eq(box.textContent, '0', 'x-text initial');
    eq(cls.getAttribute('class'), 'base', ':class off when count==0');
    var prevented = false;
    btn.fire('click', { preventDefault: function () { prevented = true; }, target: btn, currentTarget: btn });
    eq(box.textContent, '1', 'x-on click ran (count++)');
    ok(prevented, '.prevent modifier called preventDefault');
    ok(cls.getAttribute('class').indexOf('active') >= 0, ':class object on when count>0');
})();

(function () {
    var root = new El('div'); root.setAttribute('x-scope', 'gate');
    var tpl = new El('template'); tpl.setAttribute('x-if', 'open');
    var inner = new El('p'); inner.setAttribute('x-text', '"shown"'); tpl.content.appendChild(inner);
    root.appendChild(tpl);
    var g = FS.define('gate', { open: false });
    FS.start(root);
    var shown = function () { return root.children.filter(function (c) { return c.tagName === 'P'; }).length; };
    eq(shown(), 0, 'x-if hidden initially');
    g.open = true; eq(shown(), 1, 'x-if renders when true');
    g.open = false; eq(shown(), 0, 'x-if tears down when false');
})();

(function () {
    var root = new El('ul'); root.setAttribute('x-scope', 'list');
    var tpl = new El('template'); tpl.setAttribute('x-for', '(it, i) in items'); tpl.setAttribute(':key', 'it.id');
    var li = new El('li'); li.setAttribute('x-text', 'it.t'); tpl.content.appendChild(li);
    root.appendChild(tpl);

    var st = FS.define('list', { items: [{ id: 1, t: 'a' }, { id: 2, t: 'b' }] });
    FS.start(root);
    var lis = function () { return root.children.filter(function (c) { return c.tagName === 'LI'; }); };
    eq(lis().map(function (n) { return n.textContent; }), ['a', 'b'], 'keyed initial render');

    var nodeForId1 = lis()[0];
    st.items = [{ id: 0, t: 'z' }].concat(st.items);
    eq(lis().map(function (n) { return n.textContent; }), ['z', 'a', 'b'], 'keyed re-render after prepend');
    var reused = lis().filter(function (n) { return n.textContent === 'a'; })[0];
    ok(reused === nodeForId1, 'keyed: node for stable key id=1 is REUSED (identity preserved)');

    st.items[1].t = 'A';
    eq(lis().map(function (n) { return n.textContent; }), ['z', 'A', 'b'], 'deep item mutation updates reused row');

    st.items = st.items.filter(function (x) { return x.id !== 0; });
    eq(lis().map(function (n) { return n.textContent; }), ['A', 'b'], 'keyed removal');
})();

(function () {
    // An expression must never reach code evaluation or a shared prototype.
    var origWarn = console.warn; console.warn = function () {};
    var alien = require('vm').runInNewContext('globalThis');
    alien.__pwned = 0;
    var sc = reactive({ label: 'x', num: 1, flag: true, items: [1], fn: function () { return 1; }, box: {}, ev: { view: global, alien: alien } });
    // $event is a raw object in x-on handlers, so its window is not behind the reactive proxy.
    var chain = [{ $event: { view: global, alien: alien } }, sc];
    [
        'label.constructor.constructor("globalThis.__pwned = 1")()',
        'fn.constructor("globalThis.__pwned = 1")()',
        'constructor.constructor("globalThis.__pwned = 1")()',
        'ev.view.Function("globalThis.__pwned = 1")()',
        '$event.view.Function("globalThis.__pwned = 1")()',
        '$event.view.eval("globalThis.__pwned = 1")',
        '$event.view.Reflect.get($event.view, "Function")("globalThis.__pwned = 1")()',
        '$event.view.Reflect.construct($event.view.Reflect.get($event.view, "Function"), ["globalThis.__pwned = 1"])()',
        'fn.call.call($event.view.Function, null, "globalThis.__pwned = 1")()',
        'f = $event.view.Function',
    ].forEach(function (src) {
        global.__pwned = 0;
        run(src, chain);
        eq(global.__pwned, 0, 'refused: ' + src);
    });
    ok(sc.f === undefined, 'Function cannot be stored into state');
    ['$event.alien', 'ev.alien'].forEach(function (realm) {
        ['Function', 'eval'].forEach(function (name) {
            ok(run(realm + '.' + name, chain) === undefined, realm + '.' + name + ' (another realm) unreachable');
        });
        run(realm + '.Function("globalThis.__pwned = 1")()', chain);
        ok(alien.__pwned === 0, realm + '.Function (another realm) refused');
    });
    ok(run('ev.view.Math.max', chain) !== undefined, 'a bound ordinary function stays reachable');
    ['setTimeout', 'setInterval', 'eval', 'Function'].forEach(function (name) {
        ok(run('$event.view.' + name, chain) === undefined, name + ' unreachable');
    });
    ok(run('constructor', chain) === undefined, 'constructor identifier refused');
    ok(run('label.constructor', chain) === undefined, 'constructor read refused');
    ok(run('items.__proto__', chain) === undefined, '__proto__ read refused');
    ok(run('fn.prototype', chain) === undefined, 'prototype read refused');
    [['items', Array], ['box', Object], ['fn', Function], ['label', String], ['num', Number], ['flag', Boolean]].forEach(function (pair) {
        run('$event.view.Object.getPrototypeOf(' + pair[0] + ').polluted = 1', chain);
        ok(pair[1].prototype.polluted === undefined, pair[1].name + '.prototype cannot be polluted');
        ok(run('$event.view.' + pair[1].name + '.prototype', chain) === undefined, pair[1].name + '.prototype unreachable');
    });
    run('items.__proto__.polluted = 1', chain);
    run('label.constructor.prototype.polluted = 1', chain);
    run('o = {__proto__: {polluted: 1}}', chain);
    run('box.__proto__ = {polluted: 1}', chain);
    ok(Object.prototype.polluted === undefined && Array.prototype.polluted === undefined, 'no prototype pollution through member assignment');
    ok(!sc.o || sc.o.polluted === undefined, 'object literal cannot set __proto__');
    ok(sc.box.polluted === undefined, 'assignment to __proto__ refused');
    eq(run('label.length + items.length', chain), 2, 'ordinary member access still works');
    eq(run('$event.view.Math.max(num, 3)', chain), 3, 'ordinary calls still work');
    eq(run('valueOf', [{ valueOf: 5 }]), 5, 'an expression spelled like an Object.prototype member parses');
    console.warn = origWarn;
})();

(function () {
    var origWarn = console.warn; console.warn = function () {};
    var root = new El('div'); root.setAttribute('x-scope', 'attrs');
    var a = new El('a'); a.setAttribute(':href', 'url'); a.setAttribute(':onclick', 'code'); a.setAttribute(':title', 'code'); root.appendChild(a);
    var f = new El('iframe'); f.setAttribute(':srcdoc', 'code'); f.setAttribute(':src', 'url'); root.appendChild(f);
    var b = new El('button'); b.setAttribute(':ONMOUSEOVER', 'code'); b.setAttribute(':formaction', 'url'); b.setAttribute(':disabled', 'off'); root.appendChild(b);
    var st = FS.define('attrs', { url: ' JaVa\tScript:alert(1)', code: 'alert(1)', off: true });
    FS.start(root);
    eq([a.getAttribute('onclick'), b.getAttribute('onmouseover'), f.getAttribute('srcdoc')], [null, null, null], 'on* and srcdoc are never bound');
    eq([a.getAttribute('href'), f.getAttribute('src'), b.getAttribute('formaction')], [null, null, null], 'script URLs are refused');
    eq([a.getAttribute('title'), b.getAttribute('disabled')], ['alert(1)', ''], 'safe attributes still bind');
    st.url = '/servers?page=2';
    eq([a.getAttribute('href'), f.getAttribute('src')], ['/servers?page=2', '/servers?page=2'], 'ordinary URL binds after an unsafe one');
    console.warn = origWarn;
})();

console.log(fails === 0 ? '\nALL GREEN' : '\n' + fails + ' FAILED');
process.exit(fails === 0 ? 0 : 1);
