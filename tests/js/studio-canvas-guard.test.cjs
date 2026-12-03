/**
 * Canvas guard: Esc goes to the shell, except while a canvas drag or a column divider holds the pointer.
 *
 *     node tests/js/studio-canvas-guard.test.cjs   (or node --test)
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const FILE = path.join(__dirname, '../../app/Core/Modules/Studio/Resources/assets/canvas/studio-canvas-guard.js');

function canvas(held) {
    const keydown = [];
    const sent = [];
    const win = {
        Element: class {},
        location: { pathname: '/' },
        addEventListener(type, fn) { if (type === 'keydown') keydown.push(fn); },
        document: {
            readyState: 'complete',
            documentElement: { matches: (selector) => held !== '' && selector.includes(held) },
            addEventListener() {},
            querySelectorAll: () => [],
        },
        FluteStudioCanvas: { bridge: { send: (type, data) => sent.push({ type, data }) }, overlay: null },
    };
    win.window = win;
    vm.runInContext(fs.readFileSync(FILE, 'utf8'), vm.createContext(win));

    return {
        press(key) {
            const event = { key, code: '', metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, target: null, stopped: false };
            event.preventDefault = () => {};
            event.stopImmediatePropagation = () => { event.stopped = true; };
            keydown.forEach((fn) => fn(event));

            return event;
        },
        keys: () => sent.filter((m) => m.type === 'key'),
    };
}

test('Esc is forwarded to the shell when nothing is held', () => {
    const c = canvas('');
    const event = c.press('Escape');

    assert.equal(event.stopped, true);
    assert.equal(c.keys().length, 1);
});

for (const held of ['studio-dragging', 'studio-splitting']) {
    test(`Esc is left to the canvas while html has .${held}`, () => {
        const c = canvas(held);
        const event = c.press('Escape');

        assert.equal(event.stopped, false);
        assert.equal(c.keys().length, 0);
    });
}
