/**
 * Studio shell runtime: ops → history → server journal (rewind / restore), no browser.
 * Loads the real shell scripts into a vm context with a stub window and a recording wire.
 *
 *     node tests/js/studio-history.test.cjs   (or node --test)
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const DIR = path.join(__dirname, '../../app/Core/Modules/Studio/Resources/assets/editor');

function sandbox() {
    const boot = { v: 2, text: {}, revisions: { theme: 1, blocks: 1 }, devices: [1280], zones: [], page: { id: 3 } };
    const toasts = [];
    const calls = [];
    const win = {
        document: { querySelector: (sel) => (sel === 'script[data-studio-boot]' ? { textContent: JSON.stringify(boot) } : null) },
        location: { origin: 'http://x' },
        setTimeout,
        console,
        clearTimeout,
        Promise,
    };
    win.window = win;
    const ctx = vm.createContext(win);
    vm.runInContext(fs.readFileSync(path.join(DIR, 'studio-boot.js'), 'utf8'), ctx);

    const S = win.FluteStudio;
    let revision = 10;
    // Per call: what the server answers. Default = success.
    let next = null;
    S.wire = {
        call(surface, action, data) {
            calls.push({ surface, action, data: Object.assign({}, data) });
            if (next) {
                const answer = next(surface, action, data);
                next = null;
                return Promise.resolve(answer);
            }
            if (surface === 'studio.site') {
                return Promise.resolve({ ok: true, status: action === 'restore' ? 'restored' : 'ok', events: { 'studio:site.state': { status: 'ok', revisions: { [data.layer || 'theme']: ++revision }, count: 0, label: '' } } });
            }
            // The fake server changes revisions, never the blocks: an op answers with the blocks the page has.
            const blocks = S.store && S.store.doc('page:3') ? S.store.doc('page:3').blocks : [];
            return Promise.resolve({ ok: true, status: 'draft', events: { 'studio:content.state': { page: 3, zone: '', revision: ++revision, blocks } } });
        },
        fragment(surface, fragment, data) {
            calls.push({ surface, action: fragment, data: Object.assign({}, data) });
            const answer = next ? next(surface, fragment, data) : '';
            next = null;
            return Promise.resolve(answer);
        },
        toast: (message, type) => toasts.push({ message, type }),
    };
    S.app = { canvas: () => null, layerChanged() {} };
    S.sync = { deliver: (job) => job(), retry() {}, waiting: () => 0 };

    for (const file of ['studio-store.js', 'studio-history.js', 'studio-ops.js']) {
        vm.runInContext(fs.readFileSync(path.join(DIR, file), 'utf8'), ctx);
    }
    S.store.putDoc('page:3', { page: 3, zone: '', revision: 10, blocks: [] });

    const content = (action) => calls.filter((c) => c.surface === 'studio.content' && c.action === action);

    return { S, win, calls, toasts, content, answerNext: (fn) => { next = fn; } };
}

test('an op pushes one entry; undo rewinds to before, redo to after', async () => {
    const { S, content } = sandbox();

    await S.ops.apply('page:3', 'toggle', { section: 'a' });
    const op = content('op')[0].data;
    assert.equal(op.op, 'toggle');
    assert.equal(op.page, 3);
    assert.equal(op.revision, 10);
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 0 });

    await S.history.undo();
    assert.equal(content('rewind')[0].data.to, 10);
    assert.equal(content('rewind')[0].data.revision, 11);
    assert.deepEqual({ ...S.history.size() }, { undo: 0, redo: 1 });

    await S.history.redo();
    assert.equal(content('rewind')[1].data.to, 11);
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 0 });
});

for (const status of ['failed', 'stale']) {
    test(`a ${status} undo drops the entry and warns`, async () => {
        const { S, toasts, answerNext } = sandbox();

        await S.ops.apply('page:3', 'toggle', { section: 'a' });
        answerNext(() => ({ ok: false, status, events: { 'studio:content.state': { page: 3, zone: '', revision: 20, blocks: [], status } } }));
        await S.history.undo();

        assert.deepEqual({ ...S.history.size() }, { undo: 0, redo: 0 });
        assert.equal(toasts.length, 1);
        assert.equal(toasts[0].message, status === 'stale' ? 'status.stale' : 'status.gone');
        assert.equal(S.store.doc('page:3').revision, 20, 'the fresh state the server sent is kept');
    });
}

test('an offline undo keeps the entry', async () => {
    const { S, answerNext } = sandbox();

    await S.ops.apply('page:3', 'toggle', { section: 'a' });
    answerNext(() => ({ ok: false, status: 'offline', events: {} }));
    await S.history.undo();
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 0 });
});

test('batch pushes ONE entry from the first revision to the last', async () => {
    const { S, content } = sandbox();

    await S.ops.batch('page:3', [{ op: 'add', data: { type: 'faq' } }, { op: 'variant', data: (prev) => ({ section: 'x' + prev.revision }) }]);
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 0 });
    assert.equal(content('op')[1].data.section, 'x11', 'step data can read the previous result');

    await S.history.undo();
    assert.equal(content('rewind')[0].data.to, 10);
    await S.history.redo();
    assert.equal(content('rewind')[1].data.to, 12);
});

test('a group undoes in reverse order and redoes in order', async () => {
    const { S, calls } = sandbox();

    S.history.group([{ kind: 'doc', doc: 'page:3', before: 10, after: 11 }, { kind: 'layer', layer: 'theme', before: 1, after: 2 }]);
    await S.history.undo();
    const order = calls.filter((c) => c.action === 'rewind' || c.action === 'restore').map((c) => c.action + ':' + c.data.to);
    assert.deepEqual(order, ['restore:1', 'rewind:10']);

    await S.history.redo();
    const all = calls.filter((c) => c.action === 'rewind' || c.action === 'restore').map((c) => c.action + ':' + c.data.to);
    assert.deepEqual(all.slice(2), ['rewind:11', 'restore:2']);
});

/**
 * A server that answers by revision, like the real compare-and-set: a write whose `revision` is
 * not the current one is `stale` and changes nothing. `foreign()` is another editor's write.
 */
function strictServer(box) {
    const revisions = { 'page:3': 10, theme: 1, blocks: 1 };
    const writes = [];
    const layers = () => ({ theme: revisions.theme, blocks: revisions.blocks });
    const answer = (surface, key, ok, status) => surface === 'studio.site'
        ? { ok, status, events: { 'studio:site.state': { status, revisions: layers(), count: 0, label: '' } } }
        : { ok, status, events: { 'studio:content.state': { page: 3, zone: '', revision: revisions[key], blocks: [], status } } };

    // The publish-badge refresh runs now instead of 800 ms later.
    box.win.setTimeout = (fn) => setTimeout(fn, 0);
    box.S.wire.call = (surface, action, data) => {
        box.calls.push({ surface, action, data: Object.assign({}, data) });
        if (action === 'status') return Promise.resolve(answer(surface, '', true, 'ok'));

        const key = surface === 'studio.site' ? data.layer : 'page:' + data.page;

        if (data.revision !== revisions[key]) return Promise.resolve(answer(surface, key, false, 'stale'));
        revisions[key]++;
        writes.push(action + ':' + key + ':' + (data.to === undefined ? data.op : data.to));

        return Promise.resolve(answer(surface, key, true, action === 'restore' ? 'restored' : 'draft'));
    };

    return {
        revisions,
        writes,
        foreign(key) { revisions[key]++; },
        /** This editor's Style-panel save: the server write, then the history entry. */
        save(layer) { const before = revisions[layer]++; box.S.ops.layer(layer, before, revisions[layer]); },
        settle: () => new Promise((resolve) => setTimeout(resolve, 5)),
    };
}

test('two editors, a layer: undo after the other editor wrote is stale and writes nothing', async () => {
    const box = sandbox();
    const { S, toasts } = box;
    const server = strictServer(box);

    server.save('theme'); // A: 1 → 2
    server.foreign('theme'); // B: 2 → 3
    await S.ops.apply('page:3', 'toggle', { section: 'a' }); // A does anything
    await server.settle();
    assert.equal(S.store.get().layers.theme, 3, 'the refresh told A about revision 3');

    await S.history.undo(); // the toggle
    server.writes.length = 0;
    await S.history.undo(); // the theme save
    const restore = box.calls.filter((c) => c.action === 'restore');
    assert.equal(restore.length, 1);
    assert.equal(restore[0].data.revision, 2, 'compares against what the entry recorded, not the refreshed revision');
    assert.deepEqual(server.writes, [], 'B\'s theme is not replaced');
    assert.equal(server.revisions.theme, 3);
    assert.equal(toasts.at(-1).message, 'status.stale');
});

test('two editors, a document: a stale answer drops every entry of that document', async () => {
    const box = sandbox();
    const { S, content } = box;
    const server = strictServer(box);

    await S.ops.apply('page:3', 'toggle', { section: 'a' }); // A: 10 → 11
    await S.ops.apply('page:3', 'toggle', { section: 'b' }); // A: 11 → 12
    server.save('theme');
    server.foreign('page:3'); // B: 12 → 13
    assert.equal((await S.ops.apply('page:3', 'toggle', { section: 'c' })).status, 'stale');
    assert.equal(S.store.doc('page:3').revision, 13, 'A now knows B\'s revision');
    server.writes.length = 0;

    await S.history.undo(); // the theme save: untouched by B
    assert.deepEqual(server.writes, ['restore:theme:1']);
    await S.history.undo();
    assert.equal(content('rewind')[0].data.revision, 12);
    assert.deepEqual(server.writes, ['restore:theme:1'], 'no rewind was written over B');
    assert.deepEqual({ ...S.history.size() }, { undo: 0, redo: 1 }, 'both page entries are gone, the theme redo stays');

    await S.history.undo();
    assert.equal(content('rewind').length, 1, 'nothing left to win with the fresh revision');
});

test('one editor: do, do, undo, undo, redo, redo, undo all pass a strict compare-and-set', async () => {
    const box = sandbox();
    const { S, toasts } = box;
    const server = strictServer(box);

    await S.ops.apply('page:3', 'toggle', { section: 'a' }); // 10 → 11
    server.save('theme'); // 1 → 2
    await S.ops.apply('page:3', 'toggle', { section: 'b' }); // 11 → 12
    await server.settle();
    server.writes.length = 0;

    await S.history.undo();
    await S.history.undo();
    await S.history.undo();
    await S.history.redo();
    await S.history.redo();
    await S.history.redo();
    await S.history.undo();
    assert.deepEqual(server.writes, [
        'rewind:page:3:11', 'restore:theme:1', 'rewind:page:3:10',
        'rewind:page:3:13', 'restore:theme:2', 'rewind:page:3:12',
        'rewind:page:3:15',
    ], 'each replay targets the revision that holds the wanted content');
    assert.deepEqual([...toasts], []);
    assert.deepEqual({ ...S.history.size() }, { undo: 2, redo: 1 });

    await S.ops.apply('page:3', 'toggle', { section: 'c' });
    await S.history.undo();
    await S.history.undo();
    assert.deepEqual([...toasts], [], 'a new op chains onto the replayed revisions');
});

test('a group that fails halfway keeps its applied half redoable', async () => {
    const box = sandbox();
    const { S, toasts, answerNext } = box;
    const order = () => box.calls.filter((c) => c.action === 'rewind' || c.action === 'restore').map((c) => c.action + ':' + c.data.to);

    S.history.group([{ kind: 'doc', doc: 'page:3', before: 10, after: 11 }, { kind: 'layer', layer: 'theme', before: 1, after: 2 }, { kind: 'layer', layer: 'blocks', before: 1, after: 2 }]);
    const fail = (surface, action, data) => (data.layer === 'theme'
        ? { ok: false, status: 'gone', events: {} }
        : { ok: true, status: 'restored', events: { 'studio:site.state': { revisions: { blocks: 5 } } } });
    answerNext(fail);
    box.S.wire.call = ((call) => (surface, action, data) => { if (data.layer === 'theme') answerNext(fail); return call(surface, action, data); })(S.wire.call);

    assert.equal(await S.history.undo(), false);
    assert.deepEqual(order(), ['restore:1', 'restore:1'], 'blocks undone, theme refused, the page not tried');
    assert.equal(toasts.at(-1).message, 'status.gone');
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 1 });

    assert.equal(await S.history.redo(), true);
    assert.deepEqual(order().slice(2), ['restore:2'], 'redo puts back only what was undone');
    assert.equal(box.calls.at(-1).data.layer, 'blocks');

    await S.history.undo();
    assert.equal(box.calls.at(-1).action, 'restore');
    await S.history.undo();
    assert.deepEqual(order().slice(-1), ['rewind:10'], 'the part that was never tried is still on the stack');
});

test('dropRedo removes the named step, not whatever is on top of the redo stack', async () => {
    const box = sandbox();
    const { S } = box;
    strictServer(box);

    await S.ops.apply('page:3', 'toggle', { section: 'a' });
    await S.ops.apply('page:3', 'toggle', { section: 'b' });
    const run = S.history.top();
    await S.history.undo(); // the AI run's step
    await S.history.undo(); // a toolbar undo pressed before the sweep answered
    assert.deepEqual({ ...S.history.size() }, { undo: 0, redo: 2 });

    S.history.dropRedo(run);
    assert.deepEqual({ ...S.history.size() }, { undo: 0, redo: 1 });
    assert.equal(await S.history.redo(), true, 'the other step is still redoable');
    assert.notEqual(S.history.top(), run);
    S.history.dropRedo(run);
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 0 }, 'a step that is not there drops nothing');
});

test('a new push after undo clears redo', async () => {
    const { S } = sandbox();

    await S.ops.apply('page:3', 'toggle', { section: 'a' });
    await S.history.undo();
    assert.equal(S.history.size().redo, 1);
    await S.ops.apply('page:3', 'toggle', { section: 'b' });
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 0 });
});

test('inspector payloads: cached per revision, carried past an op on another block', async () => {
    const { S, content, answerNext } = sandbox();
    const block = (id) => () => JSON.stringify({ revision: S.store.doc('page:3').revision, block: { id } });
    const row = (id) => ({ id, type: 'faq', hidden: false, parent: null, children: [] });

    S.store.putDoc('page:3', { page: 3, zone: '', revision: 10, blocks: [row('a'), row('b')] });

    answerNext(block('a'));
    assert.equal((await S.ops.inspect('page:3', 'a')).id, 'a');
    await S.ops.inspect('page:3', 'a');
    assert.equal(content('block').length, 1, 'second read is a cache hit');

    answerNext(block('b'));
    await S.ops.inspect('page:3', 'b');
    await S.ops.apply('page:3', 'settings', { section: 'b' });
    await S.ops.inspect('page:3', 'a');
    assert.equal(content('block').length, 2, 'a survives an op on b');
    answerNext(block('b'));
    await S.ops.inspect('page:3', 'b');
    assert.equal(content('block').length, 3, 'b is read again');

    await S.ops.apply('page:3', 'move', { section: 'b', parent: '', index: 0 });
    answerNext(block('a'));
    await S.ops.inspect('page:3', 'a');
    assert.equal(content('block').length, 4, 'a structural op drops every payload');
});

test('a read of a block an earlier op took out answers null without asking', async () => {
    const { S, content } = sandbox();

    S.store.putDoc('page:3', { page: 3, zone: '', revision: 10, blocks: [{ id: 'a', type: 'faq', hidden: false, parent: null, children: [] }] });
    S.store.putDoc('page:3', { page: 3, zone: '', revision: 11, blocks: [] });
    assert.equal(await S.ops.inspect('page:3', 'a'), null);
    assert.equal(content('block').length, 0, 'no request for a block the page no longer has');
});

test('undo / redo pressed while an op is in flight wait for it', async () => {
    const { S, content, answerNext } = sandbox();
    const late = (rev) => () => new Promise((resolve) => setTimeout(() => resolve({ ok: true, status: 'draft', events: { 'studio:content.state': { page: 3, zone: '', revision: rev, blocks: [] } } }), 30));

    await S.ops.apply('page:3', 'B', {}); // 10 → 11
    answerNext(late(12));
    const a = S.ops.apply('page:3', 'A', {}); // 11 → 12, answers late
    const undo = S.history.undo();
    await Promise.all([a, undo]);
    assert.equal(content('rewind')[0].data.to, 11, 'undo replays A, not B');
    assert.deepEqual({ ...S.history.size() }, { undo: 1, redo: 1 });

    answerNext(late(14));
    const c = S.ops.apply('page:3', 'C', {}); // clears redo once it lands
    const redo = S.history.redo();
    await Promise.all([c, redo]);
    assert.equal(content('rewind').length, 1, 'no stale redo replayed over the fresh op');
    assert.deepEqual({ ...S.history.size() }, { undo: 2, redo: 0 });
});

test('a replay that throws is logged, the status goes to error', async () => {
    const { S } = sandbox();
    const errors = [];
    S.ops.rewind = () => Promise.reject(new Error('boom'));
    const original = console.error;
    console.error = (e) => errors.push(e);
    try {
        await S.ops.apply('page:3', 'toggle', { section: 'a' });
        await S.history.undo();
    } finally {
        console.error = original;
    }
    assert.equal(errors.length, 1);
    assert.equal(S.store.get().status, 'error');
});

test('place resolves the canvas "+" against the outline: after, else before among siblings, else append', () => {
    const { S } = sandbox();
    const plain = (v) => JSON.parse(JSON.stringify(v)); // vm-realm objects fail deepStrictEqual on prototype
    const row = (id, parent, hidden) => ({ id, type: 'faq', hidden: !!hidden, parent, children: [] });
    S.store.putDoc('page:3', { page: 3, revision: 10, blocks: [row('a', null), row('h', null, true), row('c', null), row('k1', 'c'), row('k2', 'c'), row('d', null)] });

    assert.deepEqual(plain(S.ops.place('page:3', { after: 'a', before: 'c' })), { after: 'a' });
    // hidden `h` still holds index 1, so the slot before `c` is 2
    assert.deepEqual(plain(S.ops.place('page:3', { parent: '', after: '', before: 'c' })), { parent: '', index: 2 });
    assert.deepEqual(plain(S.ops.place('page:3', { parent: 'c', after: '', before: 'k2' })), { parent: 'c', index: 1 });
    assert.deepEqual(plain(S.ops.place('page:3', { parent: '', after: '', before: '' })), { parent: '' });
    assert.deepEqual(plain(S.ops.siblings('page:3', 'c').map((r) => r.id)), ['k1', 'k2']);
});

test('keys: a non-Latin layout still undoes, redoes and duplicates by the physical key', () => {
    const { S, win } = sandbox();
    const done = [];
    S.history.undo = () => done.push('undo');
    S.history.redo = () => done.push('redo');
    S.app.act = (doc, id, op) => done.push(op);
    win.document.addEventListener = () => {};
    win.addEventListener = () => {};
    vm.runInContext(fs.readFileSync(path.join(DIR, 'studio-keys.js'), 'utf8'), win);
    S.store.set({ selection: { doc: 'page:3', id: 'a' } });
    const press = (key, code, mod, shift) => S.keys.handle({ key, code, mod, shift: !!shift, alt: false });

    assert.equal(press('я', 'KeyZ', true), true);
    assert.equal(press('Я', 'KeyZ', true, true), true);
    assert.equal(press('н', 'KeyY', true), true);
    assert.equal(press('в', 'KeyD', true), true);
    // without the modifier a Cyrillic letter is just a letter; Shift+Arrow stays free
    assert.equal(press('я', 'KeyZ', false), false);
    assert.equal(press('ArrowUp', 'ArrowUp', false, true), false);
    assert.deepEqual([...done], ['undo', 'redo', 'redo', 'duplicate']);
});
