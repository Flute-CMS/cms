/**
 * Wording edits on a page Studio does not own: where the undo step starts when another editor saved first.
 *
 *     node tests/js/studio-foreign-texts.test.cjs   (or node --test)
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const FILE = path.join(__dirname, '../../app/Core/Modules/Studio/Resources/assets/editor/studio-foreign-texts.js');
const EVENT = 'studio:texts.state';

/** @param {(data: any) => any} server answers one `set` call */
function sandbox(server) {
    let state = { layers: { texts: 5 } };
    const steps = [];
    const S = {
        store: { get: () => state, set: (patch) => { state = Object.assign({}, state, patch); } },
        sync: { deliver: (job) => job() },
        wire: { call: (surface, action, data) => Promise.resolve(server(data)) },
        ops: { layer: (name, from, to) => steps.push([name, from, to]) },
        island: { say() {} },
        t: (key) => key,
    };
    const win = { FluteStudio: S, Promise };

    win.window = win;
    vm.runInContext(fs.readFileSync(FILE, 'utf8'), vm.createContext(win));

    return { S, steps };
}

const saved = (revision) => ({ ok: true, status: 'ok', events: { [EVENT]: { status: 'draft', revision } } });

test('one undo step from the revision the write started on', async () => {
    const { S, steps } = sandbox((data) => saved(data.revision + 1));

    assert.equal(await S.foreignTexts.save('ru', ['a', 'b'], 'Привет'), true);
    assert.deepEqual(steps, [['texts', 5, 7]]);
});

test('a stale write is sent again, and undo does not reach behind the other editor\'s save', async () => {
    const { S, steps } = sandbox((data) => (
        data.revision === 5 ? { ok: false, status: 'stale', events: { [EVENT]: { revision: 6 } } } : saved(data.revision + 1)
    ));

    assert.equal(await S.foreignTexts.save('ru', ['a'], 'Привет'), true);
    assert.deepEqual(steps, [['texts', 6, 7]]);
});

test('a refused write leaves no undo step', async () => {
    const { S, steps } = sandbox(() => ({ ok: false, status: 'invalid', events: {} }));

    assert.equal(await S.foreignTexts.save('ru', ['a'], 'Привет'), false);
    assert.deepEqual(steps, []);
});
