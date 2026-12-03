'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const A = 'app/Core/Modules/Admin/UI/Resources/assets/';
let now = 0;
const frames = [];
const window = {
    document: { documentElement: {} },
    Flute: { escapeHtml: (s) => String(s).replace(/[&<>"']/g, (c) => '&#' + c.charCodeAt(0) + ';') },
    requestAnimationFrame: (fn) => { frames.push(fn); return frames.length; },
    cancelAnimationFrame: () => {},
    getComputedStyle: () => ({ getPropertyValue: () => '160ms' }),
};
const context = { window, Date: { now: () => now } };
context.globalThis = context;
vm.createContext(context);
for (const f of ['third-party/marked.min.js', 'third-party/remend.js', 'shell-ai-smooth.js', 'shell-ai-md.js']) {
    // marked's UMD build attaches to `this`/globalThis; the Flute files to `window`.
    vm.runInContext(fs.readFileSync(A + f, 'utf8'), context, { filename: f });
}
window.marked = window.marked || context.marked;
window.DOMPurify = { sanitize: (h) => h, addHook() {} };
const MD = window.FluteAIMarkdown;

assert.strictEqual(window.remend('Hello **wor'), 'Hello **wor**');
assert.strictEqual(window.remend('a `code'), 'a `code`');
assert.strictEqual(MD.repair('see [docs](https://ex'), 'see docs');

// Blocks add up to the source, so freezing all but the tail loses nothing.
const src = '# Title\n\nPara with **bold**.\n\n- one\n- two\n\n```php\necho 1;\n```\n\nTail';
assert.strictEqual(MD.blocks(src).join(''), src);
assert.strictEqual(MD.blocks(src).length, 5);

// Repair runs on the tail block only: an open fence after an open `**` must
// not get `**` injected into the code (the whole-message remend bug).
const open = 'Para **bold\n\n```php\necho 1;';
const parts = MD.blocks(open);
const tail = parts[parts.length - 1];
assert.ok(/^```php/.test(tail), 'the open fence is its own tail block');
assert.ok(!/\*\*/.test(MD.repair(tail)), 'no emphasis marker inside the open fence');

// Smoothing: a burst is revealed over frames, commits are prefixes, and
// end() fires once everything is on screen.
const seen = [];
const smooth = window.FluteAISmooth.create((t) => seen.push(t));
smooth.target('x'.repeat(200));
let drained = false;
smooth.end(() => { drained = true; });
for (let i = 0; i < 60 && frames.length; i++) {
    now += 16;
    frames.shift()();
}
assert.ok(seen.length > 1, 'revealed over several commits, not at once');
assert.ok(seen.every((t, i) => i === 0 || t.length >= seen[i - 1].length), 'prefixes only grow');
assert.strictEqual(seen[seen.length - 1].length, 200);
assert.ok(drained, 'end() fires after the backlog drains');

console.log('ai-stream: ok');
