'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

class Input {
    constructor(type, cls) { this.type = type; this.className = cls; this.value = ''; this.listeners = {}; this.style = {}; this.dataset = {}; }
    addEventListener(type, listener) { (this.listeners[type] ||= []).push(listener); }
    dispatch(type, extra = {}) { for (const listener of this.listeners[type] || []) listener({ target: this, ...extra }); }
    dispatchEvent() { return true; }
    focus() { focused = this; this.dispatch('focus'); }
    select() { this.selected = true; }
}
let focused = null;
const hidden = new Input('hidden', '');
const digits = [0, 1, 2, 3].map(() => new Input('text', 'otp-input__field'));
const wrapper = {
    dataset: {},
    querySelector(selector) { return selector === '.otp-input' ? {} : selector === 'input[type="hidden"]' ? hidden : null; },
    querySelectorAll(selector) { return selector === '.otp-input__field' ? digits : []; },
};
const document = { addEventListener() {}, querySelectorAll() { return []; } };
const context = { document, HTMLElement: class {}, Element: class {}, Event: class { constructor(type, init) { this.type = type; Object.assign(this, init); } }, window: {} };
vm.runInNewContext(fs.readFileSync('app/Themes/standard/assets/scripts/ui/otp-input.js', 'utf8') + '\nglobalThis.OtpInput = window.OtpInput;', context);
new context.OtpInput(wrapper);
digits[0].value = '1'; digits[0].dispatch('input');
digits[1].value = '2'; digits[1].dispatch('input');
digits[2].value = '3'; digits[2].dispatch('input');
digits[3].value = '4'; digits[3].dispatch('input');
assert.strictEqual(hidden.value, '1234', 'OTP digits update the hidden submitted field');

digits[1].value = 'a7b'; digits[1].dispatch('input');
assert.strictEqual(digits[1].value, '7', 'non-digits are stripped from a cell');
digits[1].value = 'x'; digits[1].dispatch('input');
assert.strictEqual(digits[1].value, '', 'a cell refuses a lone non-digit');
assert.strictEqual(hidden.value, '134', 'the refused character never reaches the submitted value');

focused = null; digits[0].selected = false;
digits[1].dispatch('keydown', { key: 'Backspace', preventDefault() {} });
assert.strictEqual(focused, digits[0], 'Backspace in an empty cell moves to the previous one');
assert.strictEqual(digits[0].selected, true, 'the previous digit is selected, so the next key replaces it');
focused = null;
digits[2].dispatch('keydown', { key: 'Backspace', preventDefault() {} });
assert.strictEqual(focused, null, 'Backspace in a filled cell stays (the browser deletes its digit)');
focused = null;
digits[0].value = ''; digits[0].dispatch('keydown', { key: 'Backspace', preventDefault() {} });
assert.strictEqual(focused, null, 'Backspace in the first cell has nowhere to go');
console.log('otp input: passed');
