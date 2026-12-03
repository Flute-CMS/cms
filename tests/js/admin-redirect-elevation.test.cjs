// Admin legacy delayed-redirect accepts only same-site paths; FluteElevation.ask stays out of the way without a header or a prompt host.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const runtime = fs.readFileSync('app/Core/Modules/Admin/Resources/assets/js/script/runtime.js', 'utf8');
const start = runtime.indexOf("window.addEventListener('delayed-redirect'");
assert.notEqual(start, -1, 'delayed-redirect listener exists');
const listener = runtime.slice(start, runtime.indexOf('\n});\n', start) + 4);

const handlers = {};
const timers = [];
const redirect = {
    window: {
        addEventListener: (name, fn) => { handlers[name] = fn; },
        location: { href: '' },
    },
    setTimeout: (fn) => { timers.push(fn); },
};
vm.runInNewContext(listener, redirect);

const scheduled = (url) => {
    timers.length = 0;
    handlers['delayed-redirect']({ detail: { url, delay: 10 } });
    return timers.length === 1;
};
assert.equal(scheduled('/admin/modules'), true, 'a site path redirects');
assert.equal(scheduled('https://example.com/x'), true, 'an absolute http(s) URL redirects');
assert.equal(scheduled('//evil.example'), false, 'protocol-relative host is refused');
assert.equal(scheduled('/\\evil.example'), false, 'backslash host is refused');
assert.equal(scheduled('javascript:alert(1)'), false, 'script URL is refused');

const elevation = fs.readFileSync('app/Core/Modules/Admin/UI/Resources/assets/admin-elevation.js', 'utf8');
const forbidden = { status: 403, url: 'https://site.test/admin/x', headers: { get: (n) => (n === 'X-Elevation-Required' ? 'password' : null) } };
const win = {
    document: { querySelector: () => null, addEventListener: () => {} },
    location: { href: 'https://site.test/admin', origin: 'https://site.test' },
    fetch: () => Promise.resolve(forbidden),
};
win.window = win;
vm.runInNewContext(elevation, { window: win, URL, URLSearchParams, Promise, Request });

assert.equal(win.FluteElevation.ask({ get: () => null }), null, 'no header, no prompt');
assert.equal(win.FluteElevation.ask(forbidden.headers), null, 'no prompt host (a guest page), no prompt');

win.fetch('/admin/x').then((response) => {
    assert.equal(response, forbidden, 'without a prompt host the 403 comes back untouched');
    console.log('admin-redirect-elevation: passed');
}).catch((e) => { console.error(e); process.exit(1); });
