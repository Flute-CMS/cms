'use strict';

// Push handler (public/assets/js/sw/push.js, loaded by public/sw.js): a notification is built from the push payload only,
// never from a request to the server.

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const listeners = {};
const shown = [];
const fetched = [];
const self = {
    location: { origin: 'https://site.test' },
    addEventListener: (type, fn) => { listeners[type] = fn; },
    registration: {
        showNotification: (title, options) => { shown.push({ title, options }); return Promise.resolve(); },
    },
};
const context = {
    self, URL, Map, Set, Date,
    fetch: (url) => { fetched.push(String(url)); return Promise.reject(new Error('offline')); },
    // Worker chunk paths are relative to /sw.js, i.e. to public/.
    importScripts: (...paths) => paths.forEach((path) => {
        vm.runInContext(fs.readFileSync('public/' + path, 'utf8'), context, { filename: path });
    }),
};
vm.createContext(context);
vm.runInContext(fs.readFileSync('public/sw.js', 'utf8'), context, { filename: 'sw.js' });

/** @param {object|null} payload */
async function push(payload) {
    let pending;
    listeners.push({
        data: payload === null ? null : { json: () => payload },
        waitUntil: (p) => { pending = p; },
    });
    await pending;

    return shown.pop();
}

(async () => {
    const full = await push({ title: 'New reply', body: 'Hello', url: 'https://site.test/forum/1?p=2', icon: '/i.png' });
    assert.strictEqual(full.title, 'New reply');
    assert.strictEqual(full.options.body, 'Hello');
    assert.strictEqual(full.options.icon, '/i.png');
    assert.strictEqual(full.options.data.url, '/forum/1?p=2');

    const foreign = await push({ title: 'x', url: 'https://evil.test/a' });
    assert.strictEqual(foreign.options.data.url, '/');

    const empty = await push(null);
    assert.strictEqual(empty.title, 'Flute');
    assert.strictEqual(empty.options.data.url, '/');

    assert.strictEqual(full.options.actions.length, 0);
    assert.ok(full.options.tag.startsWith('flute-'));

    const rich = await push({
        title: 'Match found',
        tag: 'match-7',
        actions: [
            { action: 'accept', title: 'Accept', url: '/matches/7/accept' },
            { action: 'evil', title: 'Open', url: 'https://evil.test/a' },
            { action: 'third', title: 'Dropped' },
            { title: 'no id' },
        ],
    });
    assert.strictEqual(rich.options.tag, 'flute-match-7');
    assert.strictEqual(JSON.stringify(rich.options.actions), JSON.stringify([{ action: 'accept', title: 'Accept' }, { action: 'evil', title: 'Open' }]));

    const opened = [];
    self.clients = { matchAll: () => Promise.resolve([]), openWindow: (url) => { opened.push(url); return Promise.resolve(); } };
    for (const action of ['accept', 'evil', '']) {
        let pending;
        listeners.notificationclick({ action, notification: { close() {}, data: rich.options.data }, waitUntil: (p) => { pending = p; } });
        await pending;
    }
    assert.deepStrictEqual(opened, ['https://site.test/matches/7/accept', 'https://site.test/', 'https://site.test/']);

    assert.deepStrictEqual(fetched, []);
    console.log('sw-push: ok');
})().catch((e) => { console.error(e); process.exit(1); });
