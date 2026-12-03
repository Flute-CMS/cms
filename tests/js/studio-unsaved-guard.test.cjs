/**
 * Studio leave guard: `beforeunload` is listened to only while an edit is not on the server.
 *
 *     node tests/js/studio-unsaved-guard.test.cjs   (or node --test)
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const DIR = path.join(__dirname, '../../app/Core/Modules/Studio/Resources/assets/editor');

function shell() {
    const listeners = new Set();
    const win = {
        FluteStudio: { boot: {} },
        // Never ready: the boot sequence (canvas, panels) stays out of this test.
        document: { readyState: 'loading', addEventListener() {} },
        addEventListener(type, fn) { if (type === 'beforeunload') listeners.add(fn); },
        removeEventListener(type, fn) { if (type === 'beforeunload') listeners.delete(fn); },
    };
    win.window = win;
    const context = vm.createContext(win);
    ['studio-store.js', 'studio-app.js'].forEach((file) => vm.runInContext(fs.readFileSync(path.join(DIR, file), 'utf8'), context));

    return { store: win.FluteStudio.store, guarded: () => listeners.size > 0, leave: () => [...listeners].map((fn) => { const e = { returnValue: undefined, preventDefault() { e.prevented = true; } }; fn(e); return e; }) };
}

test('no guard while everything is saved', () => {
    const s = shell();
    assert.equal(s.guarded(), false);
    s.store.set({ status: 'refused' });
    assert.equal(s.guarded(), false, 'a refusal the server explained is not unsaved work');
    s.store.set({ status: 'stale' });
    assert.equal(s.guarded(), false);
});

test('a typed edit waiting for its debounce asks before leaving', () => {
    const s = shell();
    s.store.set({ typing: 1 });
    assert.equal(s.guarded(), true);
    assert.equal(s.leave()[0].prevented, true);
    s.store.set({ typing: 0 });
    assert.equal(s.guarded(), false);
});

test('a code draft typed but not saved asks before leaving', () => {
    const s = shell();
    s.store.draft('code:hero', true);
    s.store.draft('layer:styles', true);
    assert.equal(s.guarded(), true);
    s.store.draft('code:hero', false);
    assert.equal(s.guarded(), true, 'another draft is still open');
    s.store.draft('layer:styles', false);
    assert.equal(s.guarded(), false);
});

test('a write in flight or failed keeps the guard until it is saved', () => {
    const s = shell();
    for (const status of ['saving', 'offline', 'error', 'expired']) {
        s.store.set({ status });
        assert.equal(s.guarded(), true, status);
    }
    s.store.set({ status: 'idle' });
    assert.equal(s.guarded(), false);
});
