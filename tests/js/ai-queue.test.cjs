'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const node = () => ({
    children: [], hidden: false, className: '', textContent: '', handlers: {},
    appendChild(child) { this.children.push(child); return child; },
    replaceChildren() { this.children = []; },
    addEventListener(type, fn) { this.handlers[type] = fn; },
});
const button = (cls) => Object.assign(node(), { className: cls });
const window = {
    document: { createElement: node },
    navigator: { platform: 'MacIntel' },
    FluteAIPrimitives: { ICONS: {}, create: () => ({ iconButton: button, toolButton: button }) },
};
vm.runInNewContext(fs.readFileSync('app/Core/Modules/Admin/UI/Resources/assets/shell-ai-queue.js', 'utf8'), { window });

const host = node();
let interrupts = 0;
const queue = window.FluteAIQueue.create({
    host, T: { queueSendNow: 'now', queueRemove: 'remove', queueAdd: 'Queue (Ctrl+Enter sends now)' },
    label: (item) => item.text,
    interrupt: () => { interrupts++; },
});
const rows = () => host.children.map((row) => row.children[0].textContent);
const press = (row, cls) => host.children[row].children.find((el) => el.className === cls).handlers.click();

assert.strictEqual(queue.addLabel, 'Queue (⌘Enter sends now)');
assert.strictEqual(queue.shift(), undefined);
assert.strictEqual(host.hidden, true);

queue.push({ text: 'a' });
queue.push({ text: 'b' });
queue.push({ text: 'c' });
assert.deepStrictEqual(rows(), ['a', 'b', 'c']);
assert.strictEqual(host.hidden, false);

press(2, 'flute-shell__ai-queue-now');
assert.deepStrictEqual(rows(), ['c', 'a', 'b']);
assert.strictEqual(interrupts, 1);

press(1, 'flute-shell__ai-queue-off');
assert.deepStrictEqual(rows(), ['c', 'b']);
assert.strictEqual(interrupts, 1);

assert.strictEqual(queue.resumes(true), true, 'a stop a row asked for moves the queue on');
assert.strictEqual(queue.resumes(true), false, 'a stop by hand keeps the rows waiting');
assert.strictEqual(queue.resumes(false), true);

queue.now({ text: 'typed' });
assert.deepStrictEqual(rows(), ['typed', 'c', 'b']);
assert.strictEqual(interrupts, 2);
assert.strictEqual(queue.resumes(false), true);

assert.strictEqual(queue.shift().text, 'typed');
assert.strictEqual(queue.size(), 2);
queue.clear();
assert.strictEqual(queue.size(), 0);
assert.strictEqual(queue.resumes(false), false);
assert.strictEqual(host.hidden, true);

console.log('ai-queue: ok');
