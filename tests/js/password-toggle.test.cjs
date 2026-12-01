'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const password = { type: 'password', getAttribute(name) { return this[name]; }, setAttribute(name, value) { this[name] = value; } };
const eye = { style: {} };
const slash = { style: {} };
const button = { attrs: { 'aria-label': 'Показать или скрыть пароль' }, closest(selector) { assert.strictEqual(selector, '.input-group, .text-field__group'); return { querySelector(query) { assert.strictEqual(query, 'input[type="password"], input[type="text"]'); return password; } }; }, setAttribute(name, value) { this.attrs[name] = value; }, querySelector(selector) { return selector === '.icon-eye' ? eye : slash; } };
const context = { window: {}, document: { querySelectorAll() {}, body: { addEventListener() {} }, addEventListener() {} }, Element: class {}, FilePond: undefined };
vm.runInNewContext(fs.readFileSync('app/Themes/standard/assets/scripts/core/password-toggle.js', 'utf8'), context);
context.window.togglePassword({ currentTarget: button });
assert.strictEqual(password.type, 'text');
assert.strictEqual(button.attrs['aria-pressed'], 'true', 'shown password: the toggle reads as pressed');
assert.strictEqual(button.attrs['aria-label'], 'Показать или скрыть пароль', 'shown password: the translated label from the server stays, the state is in aria-pressed');
assert.deepStrictEqual([eye.style.display, slash.style.display], ['none', 'block'], 'shown password: the slashed eye is visible');
context.window.togglePassword({ currentTarget: button });
assert.strictEqual(password.type, 'password');
assert.strictEqual(button.attrs['aria-pressed'], 'false', 'hidden again: the toggle reads as not pressed');
assert.strictEqual(button.attrs['aria-label'], 'Показать или скрыть пароль', 'hidden again: the translated label still stays');
assert.deepStrictEqual([eye.style.display, slash.style.display], ['block', 'none'], 'hidden again: the open eye is visible');
assert.doesNotThrow(() => context.window.togglePassword({ currentTarget: { closest(selector) { assert.strictEqual(selector, '.input-group, .text-field__group'); return null; } } }));
console.log('password toggle: passed');
