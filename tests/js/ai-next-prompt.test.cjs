'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const el = () => ({
    hidden: true, textContent: '', attrs: {}, classes: new Set(), handlers: {},
    setAttribute(name, value) { this.attrs[name] = value; },
    removeAttribute(name) { delete this.attrs[name]; },
});
const host = el();
const label = el();
const key = el();
host.querySelector = (sel) => (sel === '[data-ai-next-text]' ? label : key);
const app = el();
app.classList = { toggle: (name, on) => (on ? app.classes.add(name) : app.classes.delete(name)) };
app.querySelector = () => host;
const box = { classes: new Set() };
box.classList = { remove: (name) => box.classes.delete(name), toggle: (name, on) => (on ? box.classes.add(name) : box.classes.delete(name)) };
const input = Object.assign(el(), {
    value: '', focused: false, caret: -1,
    closest: () => box,
    dispatchEvent(event) { this.fired = event.type; },
    focus() { this.focused = true; },
    setSelectionRange(from) { this.caret = from; },
});

const window = { document: {}, Event: class { constructor(type) { this.type = type; } }, FluteAIBackend: {} };
vm.runInNewContext(fs.readFileSync('app/Core/Modules/Admin/UI/Resources/assets/shell-ai-next.js', 'utf8'), { window });

const dialog = { id: 'd1', msgs: [{ role: 'user', text: 'что с сервером' }, { role: 'ai', parts: [{ t: 'text', text: 'Сервер 3 не отвечает на порту 27015.' }] }] };
let idle = true;
let saved = 0;
let asked = null;
let reply = Promise.resolve('проверь порт ещё раз');
const next = window.FluteAINext.create({
    app, input,
    on: (node, type, fn) => { node.handlers[type] = fn; },
    store: {
        active: () => dialog,
        save: () => { saved++; },
        msgText: (msg) => msg.parts.map((p) => p.text).join(''),
    },
    transport: { get: () => ({ suggest: (tail) => { asked = tail; return reply; } }) },
    idle: () => idle,
});
const answer = dialog.msgs[1];
const press = (keyName, extra) => {
    const event = { key: keyName, prevented: false, preventDefault() { this.prevented = true; }, ...extra };
    return [next.handleKey(event), event.prevented];
};

(async () => {
    next.request(answer);
    await reply;
    // The payload is built in the vm realm: compare its JSON, not its prototype.
    assert.strictEqual(JSON.stringify(asked), JSON.stringify({ user: 'что с сервером', answer: 'Сервер 3 не отвечает на порту 27015.' }), 'only the last exchange is sent');
    assert.strictEqual(answer.next, 'проверь порт ещё раз', 'the hint is kept on the answer');
    assert.strictEqual(saved, 1);
    assert.strictEqual(host.hidden, false);
    assert.strictEqual(label.textContent, 'проверь порт ещё раз');
    assert.ok(app.classes.has('has-next'));
    assert.ok(!box.classes.has('is-next-wide'), 'a hint that fits stays in the row');

    assert.deepStrictEqual(press('Tab', { shiftKey: true }), [false, false], 'Shift+Tab keeps moving focus');
    assert.deepStrictEqual(press('a'), [false, false]);

    input.value = 'п';
    next.sync();
    assert.strictEqual(host.hidden, true, 'typing hides the hint');
    assert.deepStrictEqual(press('Tab'), [false, false], 'Tab in a draft is the browser\'s');
    input.value = '';

    idle = false;
    next.sync();
    assert.strictEqual(host.hidden, true, 'a run, a queue or an attachment hides the hint');
    idle = true;

    next.sync();
    assert.deepStrictEqual(press('Tab'), [true, true]);
    assert.strictEqual(input.value, 'проверь порт ещё раз', 'Tab fills the field');
    assert.strictEqual(input.fired, 'input', 'the composer hears the change and nothing is sent');
    assert.strictEqual(input.caret, input.value.length);

    input.value = '';
    next.sync();
    assert.strictEqual(press('ArrowRight')[0], true, '→ fills the field too');
    input.value = '';
    key.handlers.click();
    assert.strictEqual(input.value, 'проверь порт ещё раз', 'the key chip fills the field for touch');
    input.value = '';

    dialog.msgs.push({ role: 'user', text: 'спасибо' });
    next.sync();
    assert.strictEqual(host.hidden, true, 'a hint belongs to the answer the dialog ends on');
    dialog.msgs.pop();

    label.scrollWidth = 400;
    label.clientWidth = 90;
    reply = Promise.resolve('перезапусти сервер и покажи журнал');
    next.request(answer);
    await reply;
    assert.ok(box.classes.has('is-next-wide'), 'a hint cut short takes the row above the controls');
    input.value = 'п';
    next.sync();
    assert.ok(!box.classes.has('is-next-wide'), 'and gives it back with the first typed letter');
    input.value = '';

    reply = Promise.resolve('');
    next.request(answer);
    await reply;
    assert.strictEqual(answer.next, undefined, 'a new run drops the old hint, an empty guess leaves none');

    reply = Promise.resolve('поздно');
    next.request(answer);
    dialog.msgs.push({ role: 'user', text: 'уже написал сам' });
    await reply;
    assert.strictEqual(answer.next, undefined, 'a guess that arrives after the admin moved on is dropped');
    dialog.msgs.pop();

    window.FluteAIBackend.nextPrompt = false;
    asked = null;
    next.request(answer);
    assert.strictEqual(asked, null, 'the settings switch stops the requests');

    console.log('ai-next-prompt: ok');
})().catch((error) => { console.error(error); process.exit(1); });
