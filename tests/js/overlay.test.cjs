'use strict';
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const listeners = {};
const timers = [];
const events = [];
const nodes = {};
// Minimal parent semantics: appendChild detaches from the previous parent, exactly like
// the DOM — the tooltip's rich-content copy relies on it (and used to skip nodes).
function holder(node) {
    node.kids = [];
    node.appendChild = function (child) {
        if (child.fragment) { child.kids.slice().forEach(kid => this.appendChild(kid)); return child; }
        if (child.parent) child.parent.removeChild(child);
        child.parent = this; this.kids.push(child); return child;
    };
    node.removeChild = function (child) { this.kids.splice(this.kids.indexOf(child), 1); child.parent = null; return child; };
    Object.defineProperty(node, 'firstChild', { get() { return this.kids[0] || null; } });
    return node;
}
const appended = [];
const body = { dispatchEvent(event) { events.push(event); }, appendChild(node) { appended.push(node); }, contains() { return true; }, addEventListener(type, fn) { (listeners['body:' + type] ||= []).push(fn); } };
const document = {
    activeElement: null, body,
    addEventListener(type, fn, capture) { (listeners[type] ||= []).push({fn, capture:!!capture}); },
    getElementById(id) { return nodes[id] || null; },
    createElement() { return holder({ className:'', style:{}, dataset:{}, attributes:{}, setAttribute(k,v){this.attributes[k]=v;}, getAttribute(k){return k in this.attributes ? this.attributes[k] : null;}, remove(){}, getBoundingClientRect(){return {width:20,height:10};} }); },
    createDocumentFragment() { return holder({ fragment:true }); },
    querySelectorAll() { return []; }, querySelector() { return null; },
};
const window = { document, innerWidth:300, innerHeight:200, addEventListener(){}, setTimeout(fn){timers.push(fn);return timers.length;}, clearTimeout(id){ if (id) timers[id-1] = function(){}; }, requestAnimationFrame(fn){fn();}, matchMedia(){return {matches:false};} };
const context = { window, document, HTMLTemplateElement: class {}, CustomEvent: class { constructor(type, init = {}) { this.type = type; this.detail = init.detail; } }, Object, console };
// Page order (ui::partials.overlay-scripts): the chunks, then the entry point.
for (const chunk of ['overlay-motion', 'overlay-dialog', 'overlay-tooltip', 'overlay-popover', 'overlay'])
    vm.runInNewContext(fs.readFileSync('app/Core/UI/Resources/assets/kit/' + chunk + '.js', 'utf8'), context);

function dialog(id, modal = true) {
    return nodes[id] = { id, nodeName:'DIALOG', open:false, showModalCalls:0, dataset:{}, classList:{toggle(){},remove(){},contains(){return false;}}, attributes:{}, style:{},
        showModal: modal ? function(){ this.showModalCalls++; if(this.open) throw Error('InvalidStateError'); this.open=true; } : undefined,
        addEventListener(){},
        removeEventListener(){},
        // Mirror real HTMLDialogElement: close() drops open + fires the close event.
        close(){
            this.open=false;
            delete this.attributes.open;
            (listeners.close || []).forEach(({fn}) => fn({target:this}));
        },
        setAttribute(k,v){this.attributes[k]=v;if(k==='open')this.open=true;},
        getAttribute(k){return this.attributes[k]||null;},
        removeAttribute(k){delete this.attributes[k];if(k==='open')this.open=false;},
        hasAttribute(k){return k in this.attributes;},
        querySelector(){return null;}, matches(s){return s==='dialog[data-overlay]';} };
}
let first=dialog('first'), second=dialog('second');
window.openModal('first'); window.openModal('second');
assert.strictEqual(first.open,true,'nested open keeps prior dialog open (no force-close)');
assert.strictEqual(second.open,true,'nested open opens next dialog');
window.openModal('second');
assert.strictEqual(second.open,true,'reopening open dialog does not throw');
assert.strictEqual(second.showModalCalls,1,'reopening open dialog does not re-call showModal');
window.closeModal('second');
assert.strictEqual(second.open,false,'nested child closes');
assert.strictEqual(first.open,true,'parent stays open after nested child closes');
window.closeModal('first');
assert.strictEqual(first.open,false,'parent closes when requested');
let fallback=dialog('fallback',false); window.openModal('fallback');
assert.strictEqual(fallback.open,true,'showModal fallback exposes dialog');
window.closeModal('fallback');
assert.strictEqual(fallback.open,false,'fallback closes cleanly before next cases');
assert.strictEqual(window.OverlayKit.parseDelay('1.5s'), 1500, 'tooltip delay parses seconds');
assert.strictEqual(window.OverlayKit.parseDelay('bad'), 400, 'invalid tooltip delay falls back to the default 400ms intent delay');
const focusOwner = { focused:false, focus(){this.focused=true;} };
document.activeElement = focusOwner;
first.showModalCalls = 0;
events.length = 0;
const trigger = { focused:false, focus(){this.focused=true;}, getAttribute(name){return name === 'data-modal-open' ? 'first' : (name === 'data-auth-tab' ? 'register' : null);} };
let selectedTab = null;
listeners.click.unshift({capture:true, fn(event) { const source = event.target.closest('[data-modal-open="auth-modal"]'); if (source) selectedTab = source.getAttribute('data-auth-tab') || 'login'; }});
const click = { target:{closest(selector){return selector === '[data-modal-open]' || selector === '[data-modal-open="auth-modal"]' ? trigger : null;}}, preventDefault(){} };
listeners.click.filter(({capture}) => capture).forEach(({fn}) => fn(click));
listeners.click.filter(({capture}) => !capture).forEach(({fn}) => fn(click));
while (timers.length) timers.shift()();
assert.strictEqual(selectedTab, 'register', 'auth capture state is set before bubble open');
assert.strictEqual(first.showModalCalls, 1, 'OverlayKit opens the modal exactly once');
assert.strictEqual(events.length, 1, 'modalOpened fires exactly once');
assert.strictEqual(events[0].detail.modalId, 'first', 'modalOpened identifies the native dialog');
window.closeModal('first');
while (timers.length) timers.shift()();
listeners.close.forEach(({fn}) => fn({target:first}));
assert.strictEqual(trigger.focused, true, 'single open retains the trigger as focus owner');
const noNativeListeners = {};
const returned = { focused:false, focus(){this.focused=true;} };
document.activeElement = returned;
const noNative = nodes.plain = { id:'plain', nodeName:'DIALOG', dataset:{}, classList:{toggle(){},contains(){return false;},removed:false,remove(name){if(name==='bottom-sheet')this.removed=true;}}, attributes:{}, style:{},
    addEventListener(type,fn){noNativeListeners[type]=fn;}, removeEventListener(type,fn){if(noNativeListeners[type]===fn)delete noNativeListeners[type];}, setAttribute(k,v){this.attributes[k]=v;}, removeAttribute(k){delete this.attributes[k];}, hasAttribute(k){return k in this.attributes;}, getAttribute(k){return k in this.attributes ? this.attributes[k] : null;},
    querySelectorAll(){return [];}, querySelector(){return null;}, matches(){return true;} };
window.openModal('plain');
assert.strictEqual(noNative.attributes.open, '', 'fallback sets explicit open attribute');
const key = { key:'Tab', preventDefault(){} }; noNativeListeners.keydown(key); noNativeListeners.keydown(key);
assert.ok(noNativeListeners.keydown, 'fallback keyboard handler survives multiple Tabs');
noNativeListeners.keydown({key:'Escape',preventDefault(){}});
assert.strictEqual('open' in noNative.attributes, false, 'fallback close removes open attribute');
assert.strictEqual(noNative.classList.removed, true, 'fallback close removes bottom sheet class');
assert.strictEqual(returned.focused, true, 'fallback close restores trigger focus');
assert.strictEqual(noNativeListeners.keydown, undefined, 'fallback close removes keyboard handler');
const lazy = dialog('lazy');
lazy.contains = function (node) { return !!(node && node.owner === lazy); };
window.openModal('lazy');
const innerTarget = { owner: lazy };
(listeners['htmx:beforeSwap'] || []).forEach(({fn}) => fn({ target: innerTarget, detail: { target: innerTarget } }));
assert.strictEqual(lazy.open, true, 'swap inside the open dialog keeps it open');
// Background (non-boosted) swap elsewhere on the page — e.g. the notification-dot
// poll — must NOT close an open dialog.
(listeners['htmx:beforeSwap'] || []).forEach(({fn}) => fn({ target: { owner: null }, detail: { target: { owner: null } } }));
assert.strictEqual(lazy.open, true, 'background swap outside the dialog keeps it open');
// A swap that REPLACES the dialog host closes it (host about to be destroyed).
const hostTarget = { owner: null, contains: function (node) { return node === lazy; } };
(listeners['htmx:beforeSwap'] || []).forEach(({fn}) => fn({ target: hostTarget, detail: { target: hostTarget } }));
assert.strictEqual(lazy.open, false, 'swap replacing the dialog host closes it');
// Boosted navigation swap outside the dialog closes it too.
window.openModal('lazy');
(listeners['htmx:beforeSwap'] || []).forEach(({fn}) => fn({ target: { owner: null }, detail: { target: { owner: null }, boosted: true } }));
assert.strictEqual(lazy.open, false, 'boosted navigation swap closes the open dialog');
// Backdrop vs content click routing (nested kit anatomy: backdrop WRAPS the
// container, so closest('[data-overlay-backdrop]') also matches inside clicks —
// only a click whose target IS the backdrop counts as an overlay click).
const nested = dialog('nested');
window.openModal('nested');
const bubble = listeners.click.filter(({capture}) => !capture);
const contentEl = { hasAttribute(){ return false; }, closest(sel){ return sel === 'dialog[data-overlay]' ? nested : null; } };
bubble.forEach(({fn}) => fn({ target: contentEl, preventDefault(){} }));
while (timers.length) timers.shift()();
assert.strictEqual(nested.open, true, 'click on dialog content does not close it');
const backdropEl = { hasAttribute(name){ return name === 'data-overlay-backdrop'; }, closest(sel){ return sel === 'dialog[data-overlay]' ? nested : null; } };
bubble.forEach(({fn}) => fn({ target: backdropEl, preventDefault(){} }));
while (timers.length) timers.shift()();
assert.strictEqual(nested.open, false, 'click on the backdrop itself closes the dialog');
// Dismissal contract: alert-dialog is non-dismissable by default (data-keyboard-dismiss
// + data-close-on-overlay = 'false' → ESC and backdrop are no-ops); a modal carries
// 'true' for both and still closes on ESC (native `cancel`) and on a backdrop click.
const bubbleClicks = listeners.click.filter(({capture}) => !capture);
const alertD = dialog('alertD');
alertD.attributes['data-keyboard-dismiss'] = 'false';
alertD.attributes['data-close-on-overlay'] = 'false';
window.openModal('alertD');
listeners.cancel.forEach(({fn}) => fn({ target: alertD, preventDefault(){} }));
while (timers.length) timers.shift()();
assert.strictEqual(alertD.open, true, 'alert-dialog ignores ESC when keyboard dismiss is disabled');
const alertBackdrop = { hasAttribute(name){ return name === 'data-overlay-backdrop'; }, closest(sel){ return sel === 'dialog[data-overlay]' ? alertD : null; } };
bubbleClicks.forEach(({fn}) => fn({ target: alertBackdrop, preventDefault(){} }));
while (timers.length) timers.shift()();
assert.strictEqual(alertD.open, true, 'alert-dialog ignores backdrop click when close-on-overlay is disabled');
const modalD = dialog('modalD');
modalD.attributes['data-keyboard-dismiss'] = 'true';
modalD.attributes['data-close-on-overlay'] = 'true';
window.openModal('modalD');
listeners.cancel.forEach(({fn}) => fn({ target: modalD, preventDefault(){} }));
while (timers.length) timers.shift()();
assert.strictEqual(modalD.open, false, 'modal closes on ESC when keyboard dismiss is enabled');
window.openModal('modalD');
const modalBackdrop = { hasAttribute(name){ return name === 'data-overlay-backdrop'; }, closest(sel){ return sel === 'dialog[data-overlay]' ? modalD : null; } };
bubbleClicks.forEach(({fn}) => fn({ target: modalBackdrop, preventDefault(){} }));
while (timers.length) timers.shift()();
assert.strictEqual(modalD.open, false, 'modal closes on backdrop click');
const focusTrigger = { attributes:{ 'data-tooltip':'Hi', 'data-tooltip-trigger':'focus' },
    getAttribute(k){ return k in this.attributes ? this.attributes[k] : null; }, setAttribute(k,v){ this.attributes[k]=v; }, removeAttribute(k){ delete this.attributes[k]; },
    closest(sel){ return sel === '[data-tooltip]' ? this : null; }, getBoundingClientRect(){ return { top:50, bottom:60, left:50, right:70, width:20, height:10 }; } };
listeners.pointerover.forEach(({fn}) => fn({ target: focusTrigger, pointerType:'mouse' }));
while (timers.length) timers.shift()();
assert.strictEqual('aria-describedby' in focusTrigger.attributes, false, 'focus-only tooltip does not open on pointerover');
listeners.focusin.forEach(({fn}) => fn({ target: focusTrigger }));
assert.strictEqual(focusTrigger.attributes['aria-describedby'], 'flute-tooltip', 'focus-only tooltip opens on focusin');
listeners.focusout.forEach(({fn}) => fn({ target: focusTrigger }));
// A trigger already redrawn away (no box) opens nothing: the tip would sit in the corner.
const goneTrigger = { attributes:{ 'data-tooltip':'Gone' }, isConnected:false, getAttribute(k){ return k in this.attributes ? this.attributes[k] : null; }, setAttribute(k,v){ this.attributes[k]=v; }, removeAttribute(k){ delete this.attributes[k]; },
    closest(sel){ return sel === '[data-tooltip]' ? this : null; }, getBoundingClientRect(){ return { top:0, bottom:0, left:0, right:0, width:0, height:0 }; } };
window.OverlayKit.showTooltip(goneTrigger, true);
assert.strictEqual(goneTrigger.attributes['aria-describedby'] === 'flute-tooltip' && !!document.getElementById?.('flute-tooltip'), false, 'a detached trigger gets no tooltip');
const disabledTrigger = { attributes:{ 'data-tooltip-placement':'top' }, getAttribute(k){ return k in this.attributes ? this.attributes[k] : null; }, setAttribute(k,v){ this.attributes[k]=v; }, closest(){ return null; } };
listeners.pointerover.forEach(({fn}) => fn({ target: disabledTrigger, pointerType:'mouse' }));
while (timers.length) timers.shift()();
assert.strictEqual('aria-describedby' in disabledTrigger.attributes, false, 'disabled trigger (no data-tooltip) never opens a tooltip');
// A selector tooltip copies EVERY child of the source (a live childNodes list shrinks
// while it is being moved, which used to drop every other node — including the card).
const richKids = [{ tag:'text' }, { tag:'card' }, { tag:'text' }];
const richSource = { cloneNode(){ const clone = holder({}); richKids.forEach(kid => clone.appendChild(kid)); return clone; } };
document.querySelector = sel => sel === '#rich-tip' ? richSource : null;
const richTrigger = { attributes:{ 'data-tooltip':'#rich-tip', 'data-tooltip-rich':'', 'data-tooltip-placement':'bottom' },
    getAttribute(k){ return k in this.attributes ? this.attributes[k] : null; }, setAttribute(k,v){ this.attributes[k]=v; }, removeAttribute(k){ delete this.attributes[k]; },
    closest(sel){ return sel === '[data-tooltip]' ? this : null; }, getBoundingClientRect(){ return { top:50, bottom:60, left:50, right:70, width:20, height:10 }; } };
appended.length = 0;
listeners.focusin.forEach(({fn}) => fn({ target: richTrigger }));
const richTip = appended[appended.length - 1];
assert.strictEqual(richTip.kids.length, 3, 'selector tooltip copies every source child');
assert.strictEqual(richTip.attributes['data-rich'], 'true', 'selector tooltip is flagged rich for the CSS');
// Hovering the tip itself must not close it — rich content holds links and buttons.
listeners.pointerout.forEach(({fn}) => fn({ target: richTrigger, relatedTarget:null }));
listeners.pointerover.forEach(({fn}) => fn({ target: { closest(sel){ return sel === '.tooltip' ? richTip : null; } }, pointerType:'mouse' }));
while (timers.length) timers.shift()();
assert.strictEqual(richTrigger.attributes['aria-describedby'], 'flute-tooltip', 'pointer entering the tooltip keeps it open');
listeners.focusout.forEach(({fn}) => fn({ target: richTrigger }));
while (timers.length) timers.shift()();
document.querySelector = () => null;
// Motion contract (state.js present): the exit keyframes run fill-mode:none, so the
// dialog must close on the run's done() — a fixed timer either cuts the exit short or
// outlasts it and shows the modal snap back to rest before vanishing.
const runs = [];
window.FluteMotion = { reduced() { return false; }, run(parts, attr, done) { runs.push({ parts, attr, done }); } };
const timed = dialog('timed');
window.openModal('timed');
assert.strictEqual(runs.length, 1, 'open stamps exactly one motion run');
assert.strictEqual(runs[0].attr, 'data-entering', 'open runs the enter keyframes');
window.closeModal('timed');
assert.strictEqual(runs.length, 2, 'close stamps its own motion run');
assert.strictEqual(runs[1].attr, 'data-exiting', 'close runs the exit keyframes');
assert.strictEqual(timed.dataset.exiting, 'true', 'close stamps the bottom-sheet hook on the dialog');
assert.strictEqual(timed.open, true, 'dialog stays open while the exit animation plays');
runs[1].done();
assert.strictEqual(timed.open, false, 'dialog closes exactly when the exit animation ends');
const snap = dialog('snap');
window.openModal('snap');
runs.length = 0;
window.OverlayKit.close(snap, true);
assert.strictEqual(runs.length, 0, 'immediate close skips the exit animation');
assert.strictEqual(snap.open, false, 'immediate close closes the dialog at once');
// Drawer motion is a CSS TRANSITION, not FluteMotion keyframes. Opening pre-arms the
// off-screen data-entering while the <dialog> is still display:none, then releases it; it
// must NEVER enqueue a FluteMotion run (that path snaps transitions shut). Closing routes
// through the transition path too and still closes the dialog.
const dBackdrop = { attributes:{}, style:{}, setAttribute(k,v){this.attributes[k]=v;}, removeAttribute(k){delete this.attributes[k];} };
const dContent = { attributes:{}, style:{}, setAttribute(k,v){this.attributes[k]=v;}, removeAttribute(k){delete this.attributes[k];} };
const drawer = nodes.drawer = { id:'drawer', nodeName:'DIALOG', open:false, dataset:{}, classList:{toggle(){},remove(){},contains(){return false;}}, attributes:{'data-overlay':'drawer'}, style:{},
    showModal(){ this.open = true; }, addEventListener(){}, close(){ this.open = false; },
    setAttribute(k,v){this.attributes[k]=v;}, getAttribute(k){return this.attributes[k]||null;},
    querySelector(sel){ return sel === '[data-overlay-backdrop]' ? dBackdrop : (/content|container/.test(sel) ? dContent : null); }, matches(){return true;} };
runs.length = 0;
window.openModal('drawer');
assert.strictEqual(runs.length, 0, 'drawer open uses the transition path, not a FluteMotion run');
assert.strictEqual(drawer.open, true, 'drawer opens');
assert.strictEqual('data-entering' in dContent.attributes, false, 'drawer enter releases the off-screen attr (sync rAF)');
window.closeModal('drawer');
assert.strictEqual(runs.length, 0, 'drawer close uses the transition path, not a FluteMotion run');
assert.strictEqual(drawer.open, false, 'drawer closes via the transition path');
// Page order: the kit (a module in <head>) runs first, the theme's legacy sheet (deferred bundle)
// after it. The kit stays the one owner of the modal globals; an id that is not a kit dialog is
// announced on the element, and the legacy runtime — still the owner of the right sidebar — opens it.
const kitOpen = window.openModal, kitClose = window.closeModal;
const LEGACY = 'app/Themes/standard/assets/scripts/ui/bottom-sheet.js';
body.classList = { set: new Set(), add(name) { this.set.add(name); }, remove(name) { this.set.delete(name); } };
Object.assign(context, {
    MutationObserver: class { observe() {} disconnect() {} },
    requestAnimationFrame(fn) { fn(); },
    isMobileDevice: () => false,
    A11yDialog: class {
        constructor(el) { this.el = el; this.handlers = {}; }
        on(type, fn) { this.handlers[type] = fn; return this; }
        show() { this.shown = true; if (this.handlers.show) this.handlers.show(); }
        hide() { this.shown = false; if (this.handlers.hide) this.handlers.hide(); }
    },
});
vm.runInNewContext(fs.readFileSync(LEGACY, 'utf8'), context);
assert.strictEqual(window.openModal, kitOpen, 'the legacy sheet does not take window.openModal from the kit');
assert.strictEqual(window.closeModal, kitClose, 'the legacy sheet does not take window.closeModal from the kit');
const legacyGlobals = ['initializeA11yDialog', 'scheduleA11yDialogInit', 'closeBottomSheet', 'calculateModalHeight', 'trapFocus', 'onModalShow', 'onModalHide'];
legacyGlobals.forEach(name => assert.strictEqual(typeof window[name], 'function', 'legacy global ' + name + ' is kept'));
const legacySource = fs.readFileSync(LEGACY, 'utf8');
assert.ok(legacySource.split('\n').length < 400, 'the legacy file stays a thin shim');
assert.strictEqual(/legacy-modal|drag-handle/.test(legacySource), false, 'the legacy file carries no generic modal or drag code');
const legacyCall = dialog('legacy-call');
window.openModal('legacy-call');
assert.strictEqual(legacyCall.open, true, 'a legacy-style openModal(id) opens the kit dialog');
window.closeBottomSheet(legacyCall);
runs[runs.length - 1].done();
assert.strictEqual(legacyCall.open, false, 'closeBottomSheet(dialog) is the kit close');
const asideListeners = {};
const aside = nodes['right-sidebar'] = { id:'right-sidebar', nodeName:'ASIDE', style:{}, attributes:{ 'aria-hidden':'true' },
    classList:{ set:new Set(), add(name){this.set.add(name);}, remove(name){this.set.delete(name);}, contains(name){return this.set.has(name);} },
    setAttribute(k,v){this.attributes[k]=v;}, removeAttribute(k){delete this.attributes[k];}, getAttribute(k){return k in this.attributes ? this.attributes[k] : null;},
    addEventListener(type,fn){(asideListeners[type] ||= []).push(fn);}, removeEventListener(type,fn){asideListeners[type]=(asideListeners[type]||[]).filter(f=>f!==fn);},
    matches(sel){ return sel.indexOf('.right_sidebar') !== -1; }, querySelectorAll(){ return []; }, querySelector(){ return null; },
    // bubbles to the document, like the DOM
    dispatchEvent(event){ event.target = this; (listeners[event.type] || []).forEach(({fn}) => fn(event)); } };
// ui/translatable.js and the rich-text editor wrap these two hooks after this file has run.
const hooked = { show: [], hide: [] };
const baseShow = window.onModalShow, baseHide = window.onModalHide;
window.onModalShow = function (el) { baseShow(el); hooked.show.push(el); };
window.onModalHide = function (el) { baseHide(el); hooked.hide.push(el); };
events.length = 0;
window.openModal('right-sidebar');
assert.strictEqual(aside.dialogInstance && aside.dialogInstance.shown, true, 'an element that is not a kit dialog is opened by its own runtime');
assert.strictEqual(aside.classList.contains('is-open'), true, 'the right sidebar is shown');
assert.strictEqual('aria-hidden' in aside.attributes, false, 'and exposed to assistive tech');
assert.strictEqual(hooked.show[0], aside, 'onModalShow runs through a later wrapper');
assert.strictEqual(body.classList.set.has('no-scroll'), true, 'the page is locked while the sidebar is open');
assert.strictEqual(events.filter(event => event.type === 'modalOpened' && event.detail.modalId === 'right-sidebar').length, 1, 'modalOpened announces the sidebar');
const instance = aside.dialogInstance;
window.initializeA11yDialog(aside);
window.scheduleA11yDialogInit(aside);
assert.strictEqual(aside.dialogInstance, instance, 'initialising twice keeps one dialog instance');
window.calculateModalHeight(aside);
window.trapFocus(aside); window.trapFocus(aside);
assert.strictEqual((asideListeners.keydown || []).length, 1, 'trapFocus binds one key handler per element');
window.closeModal('right-sidebar');
assert.strictEqual(aside.dialogInstance.shown, false, 'and closed by it');
assert.strictEqual(aside.attributes['aria-hidden'], 'true', 'the closed sidebar is hidden from assistive tech');
assert.strictEqual(hooked.hide[0], aside, 'onModalHide runs through a later wrapper');
assert.strictEqual(body.classList.set.has('no-scroll'), false, 'the page is unlocked again');
(asideListeners.animationend || []).slice().forEach(fn => fn({ animationName: 'rightSidebarslideOut' }));
assert.strictEqual(aside.classList.contains('is-open'), false, 'the sidebar leaves the layout when its exit animation ends');
const sidebarTrigger = { focused:false, focus(){this.focused=true;}, getAttribute(name){ return name === 'data-modal-open' ? 'right-sidebar' : null; } };
const sidebarClick = { target:{ closest(sel){ return sel === '[data-modal-open]' ? sidebarTrigger : null; } }, preventDefault(){} };
listeners.click.forEach(({fn}) => fn(sidebarClick));
assert.strictEqual(aside.dialogInstance.shown, true, 'a data-modal-open trigger opens the sidebar');
window.closeBottomSheet(aside);
assert.strictEqual(aside.dialogInstance.shown, false, 'closeBottomSheet(sidebar) closes it');
assert.strictEqual(sidebarTrigger.focused, true, 'focus returns to the trigger that opened the sidebar');
assert.strictEqual(aside.classList.contains('is-open'), true, 'the sidebar stays laid out while its exit animation runs');
while (timers.length) timers.shift()();
assert.strictEqual(aside.classList.contains('is-open'), false, 'without an animationend the sidebar still leaves the layout');
console.log('overlay: 83 assertions passed');
