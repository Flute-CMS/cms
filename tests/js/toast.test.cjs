'use strict';

// Contract of app/Core/UI/Resources/assets/kit/toast*.js against a minimal fake DOM.
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

class Element {
    constructor(tag) {
        this.tagName = tag.toUpperCase(); this.className = ''; this.attributes = {}; this.children = [];
        this.parentNode = null; this.listeners = {}; this.textContent = ''; this.type = ''; this.style = {}; this.innerHTML = '';
    }
    get childNodes() { return this.children; }
    get isConnected() { for (let n = this; n; n = n.parentNode) if (n === body) return true; return false; }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    removeAttribute(name) { delete this.attributes[name]; }
    hasAttribute(name) { return name in this.attributes; }
    appendChild(child) { if (child.parentNode) child.parentNode.removeChild(child); child.parentNode = this; this.children.push(child); return child; }
    removeChild(child) { this.children.splice(this.children.indexOf(child), 1); child.parentNode = null; }
    replaceChildren(...nodes) { this.children.forEach((c) => { c.parentNode = null; }); this.children = []; nodes.forEach((n) => this.appendChild(n)); }
    contains(node) { for (let n = node; n; n = n.parentNode) if (n === this) return true; return false; }
    addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
    fire(type, extra) { for (const fn of this.listeners[type] || []) fn({ type, target: this, ...extra }); }
    classes() { return this.className.split(/\s+/); }
    matches(selector) { return selector.startsWith('.') && this.classes().includes(selector.slice(1)); }
    closest(selector) {
        const list = selector.split(',').map((s) => s.trim());
        for (let node = this; node; node = node.parentNode) if (node.matches && list.some((s) => node.matches(s))) return node;
        return null;
    }
    find(className) { if (this.classes().includes(className)) return this; for (const c of this.children) { const f = c.find(className); if (f) return f; } return null; }
    querySelector(selector) { return this.find(selector.slice(1)); }
}

const body = new Element('body');
const html = new Element('html');
const documentListeners = {};
const document = {
    body,
    documentElement: html,
    readyState: 'complete',
    visibilityState: 'visible',
    createElement(tag) { return new Element(tag); },
    addEventListener(type, fn) { (documentListeners[type] ||= []).push(fn); },
    dispatch(type, event) { for (const fn of documentListeners[type] || []) fn({ type, ...event }); },
    querySelectorAll() { return []; },
};
let nextTimer = 1;
const timers = new Map();
const window = {
    document,
    __fluteToasts: [{ message: 'Queued early', type: 'success', _once: 'b:0' }, { message: 'Queued early', type: 'success', _once: 'b:0' }],
    setTimeout(fn, delay) { const id = nextTimer++; timers.set(id, { fn, delay }); return id; },
    clearTimeout(id) { timers.delete(id); },
    addEventListener() {},
};
const delays = () => [...timers.values()].map((t) => t.delay);
const runDelay = (delay) => { for (const [id, t] of [...timers]) if (t.delay === delay) { timers.delete(id); t.fn(); } };
const context = { window, document, Promise, Object, Array, JSON, Math, Date, isFinite, String, Number };
vm.runInNewContext(['toast-card', 'toast-stack', 'toast'].map((name) => fs.readFileSync(`app/Core/UI/Resources/assets/kit/${name}.js`, 'utf8')).join(';\n'), context);
const { ToastKit } = window;
const regionOf = (placement) => body.children.find((n) => n.getAttribute('data-toast-region') === placement);
const live = (region) => region.children.filter((t) => t.getAttribute('data-hidden') !== 'true');
const reset = () => { ToastKit.dismiss(); runDelay(200); };

// Queue: pushes made before the module ran are flushed once; _once drops the replay.
const early = regionOf('bottom-end');
assert(early, 'default placement is bottom-end');
assert.strictEqual(live(early).length, 1, 'queued toast flushed once');
assert.strictEqual(early.getAttribute('popover'), 'manual', 'region joins the top layer');
assert.strictEqual(early.getAttribute('aria-live'), 'polite');
window.__fluteToasts.push({ message: 'Pushed later' });
assert.strictEqual(live(early).length, 2, 'after load a push shows at once');
reset();

// create(): escaped text, status role, no region side effects, unsafe hrefs refused.
const created = ToastKit.create({ title: '<b>Safe</b>', description: '<i>Text</i>', type: 'error', placement: 'top-end' });
assert.strictEqual(created.className, 'toast toast--danger toast--top-end');
assert.strictEqual(created.getAttribute('role'), 'alert');
assert.strictEqual(created.find('toast__title').textContent, '<b>Safe</b>');
assert.strictEqual(created.find('toast__description').textContent, '<i>Text</i>');
assert(created.find('toast__indicator'), 'status glyph');
assert.strictEqual(created.parentNode, null);
const evil = ToastKit.create({ message: 'x', action: { label: 'Go', href: 'java\nscript:alert(1)' } });
assert.strictEqual(evil.find('toast__action').tagName, 'BUTTON', 'unsafe href becomes a plain button');
assert.strictEqual(ToastKit.create({ message: 'x', type: 'info' }).className.includes('toast--accent'), true, 'info aliases accent');
assert.strictEqual(ToastKit.create({ message: 'x' }).find('toast__indicator'), null, 'default toast has no glyph');

// Legacy position → placement.
const topStart = ToastKit.show({ message: 'Top', position: { x: 'left', y: 'top' } });
assert.strictEqual(topStart.parentNode.getAttribute('data-toast-region'), 'top-start');
reset();

// Durations: 4 s default, 8 s for errors and for a toast that offers an action, sticky with duration 0.
timers.clear();
ToastKit.show({ message: 'a' });
ToastKit.show({ message: 'b', type: 'error' });
ToastKit.show({ message: 'c', action: { label: 'Open', href: '/x' } });
assert.deepStrictEqual(delays().filter((d) => d !== 200).sort(), [4000, 8000, 8000], 'an action toast lives 8 s');
reset();

// Two actions: a link and a wire action the page's delegated handler posts.
const pair = ToastKit.create({ message: 'Taken', actions: [
    { label: 'Mine', href: '/staff?view=mine' },
    { label: 'Release', wire: { surface: 'moderation.inbox', action: 'staff.release', params: { item: '7', 'bad-key': 'x' } } },
] });
const offered = pair.childNodes.filter((node) => node.className === 'toast__action');
assert.strictEqual(offered.length, 2, 'both actions are drawn');
assert.strictEqual(offered[0].tagName, 'A');
assert.strictEqual(offered[1].getAttribute('data-wire-action'), 'staff.release');
assert.strictEqual(offered[1].getAttribute('data-wire-param-item'), '7');
assert.strictEqual(offered[1].getAttribute('data-wire-param-bad-key'), null, 'an odd param name is dropped');

// Dedupe: identical live messages collapse into one card with a counter.
const first = ToastKit.show({ message: 'Saved', type: 'success' });
const again = ToastKit.show({ message: 'Saved', type: 'success' });
assert.strictEqual(first, again, 'same element returned');
assert.strictEqual(first.find('toast__count').textContent, '×2');
reset();

// Stack: at most 3 live, oldest leaves; newest in front, older compress behind.
const deck = [1, 2, 3, 4].map((n) => ToastKit.show({ message: 'Deck ' + n, placement: 'bottom' }));
assert.strictEqual(deck[0].getAttribute('data-hidden'), 'true', 'fourth toast evicts the oldest');
const region = deck[3].parentNode;
assert.strictEqual(live(region).length, 3);
assert.strictEqual(deck[3].getAttribute('data-frontmost'), 'true');
assert.strictEqual(deck[3].style.transform, 'translateY(0px) scale(1)');
assert.strictEqual(deck[2].style.transform, 'translateY(-10px) scale(0.95)', 'next card peeks above, smaller');
assert(Number(deck[3].style.zIndex) > Number(deck[2].style.zIndex));

// Hover expands (fan out, unscaled) and pauses every timer; leave resumes.
runDelay(200); // the evicted card leaves
timers.clear();
region.fire('pointerenter');
assert.strictEqual(region.getAttribute('data-expanded'), 'true');
assert.strictEqual(deck[2].style.transform.endsWith('scale(1)'), true);
region.fire('pointerleave');
assert.strictEqual(region.getAttribute('data-expanded'), null);
assert(delays().includes(4000) || delays().some((d) => d > 3000), 'timers re-armed on leave');
region.fire('pointerenter');
assert.strictEqual(delays().filter((d) => d !== 200).length, 0, 'hover pauses timers');
region.fire('pointerleave');
reset();
assert.strictEqual(region.children.length, 0, 'dismissed cards are removed after the exit');

// Close button and action, through the document click delegation.
let acted = 0;
const actionable = ToastKit.show({ message: 'Undo me', action: { label: 'Undo', callback() { acted++; return true; } } });
document.dispatch('click', { target: actionable.find('toast__action') });
assert.strictEqual(acted, 1);
assert.strictEqual(actionable.getAttribute('data-hidden'), 'true', 'callback returning true dismisses');
const closable = ToastKit.show({ message: 'Close me' });
let dismissed = 0;
closable.on('dismiss', () => { dismissed++; });
document.dispatch('click', { target: closable.find('toast__close-button') });
assert.strictEqual(dismissed, 1);
assert.strictEqual(ToastKit.show({ message: 'Fixed', dismissible: false }).find('toast__close-button'), null);
reset();

// update / promise: a loading card turns into the result in place.
const loading = ToastKit.show({ id: 'job', type: 'loading', message: 'Saving…' });
assert(loading.className.includes('toast--loading'));
ToastKit.update('job', { type: 'success', message: 'Saved' });
assert(loading.className.includes('toast--success'), 'same card, new variant');
assert.strictEqual(loading.find('toast__description').textContent, 'Saved');
assert.strictEqual(ToastKit.show({ id: 'job', message: 'Again' }), loading, 'same id updates instead of stacking');
reset();

// Server X-Toasts on htmx responses: shown once even when a second reader sees the xhr.
const xhr = { getResponseHeader: (name) => (name === 'X-Toasts' ? JSON.stringify([{ type: 'success', message: 'From header' }]) : null) };
document.dispatch('htmx:afterRequest', { detail: { xhr } });
document.dispatch('htmx:afterRequest', { detail: { xhr } });
const headerRegion = regionOf('bottom-end');
assert.strictEqual(live(headerRegion).length, 1);
assert.strictEqual(headerRegion.children[0].find('toast__count'), null, 'no ×2 from a double read');
reset();

// A click handler named by the server is a page function, never a browser built-in.
const clicks = [];
window.openDetails = function () { clicks.push('page'); };
window.builtIn = new Proxy(function () { clicks.push('native'); }, {}); // reads as [native code]
ToastKit.show({ message: 'Own', events: { click: 'openDetails' } }).fire('click');
ToastKit.show({ message: 'Native', events: { click: 'builtIn', dismiss: 'builtIn' } }).fire('click');
ToastKit.show({ message: 'Missing', events: { click: 'toString' } }).fire('click');
assert.deepStrictEqual(clicks, ['page'], 'only the page function runs');
reset();

// notyf-compatible API.
assert.strictEqual(window.notyf, ToastKit.api);
for (const method of ['open', 'success', 'error', 'warning', 'info', 'loading', 'promise', 'dismiss']) assert.strictEqual(typeof window.notyf[method], 'function');
assert(window.notyf.error('No').className.includes('toast--danger'));
reset();

// Legacy admin screens (script/runtime.js) delegate to the kit instead of Notyf.
const adminRuntime = fs.readFileSync('app/Core/Modules/Admin/Resources/assets/js/script/runtime.js', 'utf8');
assert(!/new Notyf\(/.test(adminRuntime), 'no second toast engine in the admin');
const legacyStart = adminRuntime.indexOf('function displayToast(');
const legacy = adminRuntime.slice(legacyStart, adminRuntime.indexOf('\n}\n', legacyStart) + 2);
const shown = [];
const legacyContext = { window: { ToastKit: { show: (t) => { shown.push(t); return 'el'; } } } };
vm.runInNewContext(legacy + '\nglobalThis.displayToast = displayToast;', legacyContext);
assert.strictEqual(legacyContext.displayToast({ message: 'Legacy', title: 'T' }), 'el');
assert.deepStrictEqual(shown[0], { message: 'Legacy', title: 'T' }, 'full payload reaches the kit');

console.log('toast: DOM and compatibility contract passed');
