'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const listeners = {};
const document = {
    addEventListener(type, listener) { (listeners[type] ||= []).push(listener); },
    querySelectorAll() { return []; },
    querySelector() { return null; },
    getElementById() { return null; },
    body: { appendChild() {}, contains() { return true; }, classList: { add() {}, remove() {}, toggle() {} } },
};
const window = {
    document,
    setTimeout(fn) { fn(); return 1; },
    clearTimeout() {},
    requestAnimationFrame(fn) { fn(); },
    innerWidth: 300,
    innerHeight: 200,
    addEventListener() {},
    removeEventListener() {},
    matchMedia() { return { matches: false }; },
};
const context = { window, document, Element: class {}, HTMLElement: class {}, CustomEvent: class { constructor(type, init) { this.type = type; Object.assign(this, init); } } };
vm.runInNewContext(['menu-core', 'menu-submenu', 'menu-popover', 'menu'].map((name) => fs.readFileSync(`app/Core/UI/Resources/assets/kit/${name}.js`, 'utf8')).join(';\n') + '\nglobalThis.MenuKit = window.MenuKit;', context);

const first = { textContent: 'Apple', tabIndex: -1, focus() { document.activeElement = this; }, matches() { return true; }, closest() { return menu; }, getAttribute() { return null; } };
const second = { textContent: 'Banana', tabIndex: -1, focus() { document.activeElement = this; }, matches() { return true; }, closest() { return menu; }, getAttribute() { return null; } };
const menu = { querySelectorAll() { return [first, second]; }, contains() { return true; } };
context.MenuKit.rove(menu, 'End');
assert.strictEqual(document.activeElement, second, 'End focuses the final menu item');
context.MenuKit.rove(menu, 'Home');
assert.strictEqual(document.activeElement, first, 'Home focuses the first menu item');
context.MenuKit.typeahead(menu, 'b');
assert.strictEqual(document.activeElement, second, 'typeahead focuses matching menu item');

// open/close drive the vendor enter/exit keyframes: the hide must land on the animation's
// end (FluteMotion's done callback), never on a timer — window.setTimeout here is instant,
// so a timer-based close would hide the popover before done() ran.
const el = (attrs) => {
    const self = {
        attrs: { ...attrs }, hidden: true, style: { removeProperty() {} }, classes: new Set(),
        getAttribute(name) { return name in this.attrs ? this.attrs[name] : null; },
        setAttribute(name, value) { this.attrs[name] = String(value); },
        removeAttribute(name) { delete this.attrs[name]; },
        hasAttribute(name) { return name in this.attrs; },
        contains() { return false; },
        closest() { return null; },
        getBoundingClientRect() { return { top: 10, bottom: 30, left: 10, right: 60, width: 50, height: 40 }; },
    };
    self.classList = { add: (c) => self.classes.add(c), remove: (c) => self.classes.delete(c), contains: (c) => self.classes.has(c) };
    return self;
};
const home = { appendChild(node) { this.child = node; node.parentNode = this; }, insertBefore(node) { this.child = node; node.parentNode = this; }, contains() { return true; } };
const popover = el({ 'data-dropdown': 'm' });
popover.id = 'm';
popover.parentNode = home;
popover.nextSibling = null;
const trigger = el({ 'data-dropdown-open': 'm' });
const bodyChildren = [];
document.body.appendChild = (node) => { bodyChildren.push(node); node.parentNode = document.body; };
document.body.contains = (node) => node === home || bodyChildren.includes(node);
document.querySelectorAll = (selector) => {
    if (selector === '[data-dropdown-open]') return [trigger];
    if (!selector.startsWith('[data-dropdown]')) return [];
    return selector.includes(':not([hidden])') && popover.hidden ? [] : [popover];
};

const runs = [];
window.FluteMotion = { run(parts, attr, done) { parts.forEach((part) => part.setAttribute(attr, 'true')); runs.push({ parts, attr, done }); } };

context.MenuKit.open(trigger);
assert.strictEqual(popover.hidden, false, 'open unhides the popover');
assert.ok(popover.classList.contains('active'), 'open keeps the .active theme contract');
assert.strictEqual(trigger.getAttribute('aria-expanded'), 'true', 'open marks the trigger expanded');
assert.strictEqual(popover.getAttribute('data-portal'), '1', 'open portals the popover to body');
assert.strictEqual(popover.parentNode, document.body, 'portaled popover is under document.body');
assert.strictEqual(runs[0].parts.length, 1, 'enter is stamped on one node only');
assert.strictEqual(runs[0].parts[0], popover, 'enter is stamped on the animated popover node');
assert.strictEqual(runs[0].attr, 'data-entering', 'open runs the enter phase');
assert.strictEqual(popover.getAttribute('data-entering'), 'true', 'enter attribute survives past the first frame');

context.MenuKit.open(trigger);
assert.strictEqual(runs.length, 1, 'open on an already-open menu does not restart the enter');

context.MenuKit.close(popover);
assert.strictEqual(runs[1].attr, 'data-exiting', 'close runs the exit phase');
assert.strictEqual(trigger.getAttribute('aria-expanded'), 'false', 'close marks the trigger collapsed');
assert.ok(!popover.classList.contains('active'), 'close drops .active');
assert.strictEqual(popover.hidden, false, 'close waits for the exit animation instead of a timer');
runs[1].done();
assert.strictEqual(popover.hidden, true, 'the exit animation end hides the popover');
assert.strictEqual(popover.parentNode, home, 'close restores the popover to its home parent');
assert.ok(!popover.hasAttribute('data-portal'), 'close clears the portal marker');

// re-open mid-exit: the superseded exit leaves its attribute behind, open must clear it
popover.hidden = false;
popover.setAttribute('data-exiting', 'true');
context.MenuKit.open(trigger);
assert.ok(!popover.hasAttribute('data-exiting'), 'open clears a superseded exit attribute');
assert.strictEqual(popover.getAttribute('data-entering'), 'true', 're-open mid-exit stamps a fresh enter');

// without FluteMotion (no kit state.js) the motion is instant, never stuck open
delete window.FluteMotion;
context.MenuKit.close(popover);
assert.strictEqual(popover.hidden, true, 'close without FluteMotion hides immediately');
assert.strictEqual(popover.parentNode, home, 'instant close also unportals');

// inside an open modal dialog the popover is hosted by the dialog: <body> lies under the top layer
const dialog = { appendChild(node) { this.child = node; node.parentNode = this; } };
trigger.closest = (selector) => (selector === 'dialog[open]' ? dialog : null);
context.MenuKit.open(trigger);
assert.strictEqual(popover.parentNode, dialog, 'a menu opened from a modal dialog is portaled into that dialog');
context.MenuKit.close(popover);
assert.strictEqual(popover.parentNode, home, 'and returns home on close');

const fire = (type, event) => listeners[type].forEach((listener) => listener({ preventDefault() {}, ...event }));
const onTrigger = { closest: (selector) => (selector === '[data-dropdown-open]' ? trigger : null) };
fire('pointerdown', { pointerType: 'mouse', button: 0, target: onTrigger });
assert.strictEqual(popover.hidden, false, 'a mouse press opens the menu before the button is released');
fire('click', { target: onTrigger });
assert.strictEqual(popover.hidden, false, 'the click that ends the press does not toggle it back');
fire('pointerup', {});
fire('pointerdown', { pointerType: 'touch', button: 0, target: onTrigger });
assert.strictEqual(popover.hidden, false, 'a touch press is left to the click');
fire('click', { target: onTrigger });
assert.strictEqual(popover.hidden, true, 'a click without a press toggles as before');

console.log('menu: 30 assertions passed');
