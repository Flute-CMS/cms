// @ts-check
/**
 * Forms of authored components: one POST to the block's address, answers next to the fields, values kept on a failure.
 *
 *     node tests/js/component-forms.test.cjs
 */
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('./playwright.cjs');

const FILE = path.join(__dirname, '../../app/Core/Modules/Studio/Resources/assets/site/studio-component-forms.js');
const URL = 'http://forms.test/page';
const HTML = `<!doctype html><html><head><meta charset="utf-8"></head><body>
<template data-lx-form-text>{"done":"Готово","failed":"Не отправилось","busy":"Подождите","sending":"Отправка"}</template>
<main data-fs-page="7"><section data-fs-id="c_form01">
  <form data-lx-form="contact" method="post">
    <label for="f-name">Имя</label><input id="f-name" name="name" required>
    <label><input type="checkbox" name="agree" required> Согласен</label>
    <button data-lx-submit type="submit">Отправить</button>
  </form>
</section></main></body></html>`;

(async () => {
    const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME || undefined });
    const page = await browser.newPage();
    /** @type {{url: string, body: string, csrf: string | undefined}[]} */
    const posts = [];
    /** @type {() => {status: number, body?: object, abort?: boolean}} */
    let answer = () => ({ status: 200, body: { ok: true, message: 'Заявка отправлена' } });

    await page.route('http://forms.test/**', async (route) => {
        const request = route.request();
        if (request.method() === 'GET') return route.fulfill({ contentType: 'text/html', body: HTML });
        posts.push({ url: request.url(), body: request.postData() || '', csrf: request.headers()['x-csrf-token'] });
        const next = answer();
        if (next.abort) return route.abort('failed');
        return route.fulfill({ status: next.status, contentType: 'application/json', body: JSON.stringify(next.body) });
    });
    await page.goto(URL);
    await page.addScriptTag({ path: FILE });

    const form = page.locator('form');
    const line = page.locator('[data-lx-form-line]');
    assert.equal(await form.evaluate((f) => /** @type {HTMLFormElement} */ (f).noValidate), true);
    assert.equal(await page.locator('[data-lx-form-trap]').count(), 1, 'the trap field is added');

    // A field error from the server sits by its field and takes the focus.
    answer = () => ({ status: 422, body: { ok: false, message: 'Проверьте поля', errors: { name: 'Заполните поле', ghost: 'x' } } });
    await page.click('button');
    await page.waitForSelector('[data-lx-field-error]');
    assert.equal(posts.length, 1);
    assert.equal(posts[0].url, 'http://forms.test/_sections/form/page/7/c_form01/contact');
    assert.equal(await page.locator('#f-name').getAttribute('aria-invalid'), 'true');
    assert.equal(await page.evaluate(() => document.activeElement?.id), 'f-name');
    assert.equal(await line.textContent(), 'Проверьте поля');
    assert.equal(await page.locator('[data-lx-field-error]').count(), 1, 'an unknown field gets no note');

    await page.fill('#f-name', 'Артём');
    assert.equal(await page.locator('[data-lx-field-error]').count(), 0, 'typing clears the note');

    // The network failing keeps what the visitor typed.
    answer = () => ({ status: 0, abort: true });
    await page.check('input[name=agree]');
    await page.click('button');
    await page.waitForSelector('form[data-lx-state=error]');
    assert.equal(await line.textContent(), 'Не отправилось');
    assert.equal(await page.inputValue('#f-name'), 'Артём');
    assert.equal(await page.locator('button').isDisabled(), false);

    // Success empties the form and says so.
    answer = () => ({ status: 200, body: { ok: true, message: 'Заявка отправлена' } });
    await page.click('button');
    await page.waitForSelector('form[data-lx-state=done]');
    assert.equal(posts.length, 3, 'one request per submit, no page post');
    assert.match(posts[2].body, /name=%D0%90%D1%80%D1%82%D1%91%D0%BC/);
    assert.match(posts[2].body, /agree=on/);
    assert.match(posts[2].body, /_lx_trap=/);
    assert.equal(await line.textContent(), 'Заявка отправлена');
    assert.equal(await page.inputValue('#f-name'), '');
    assert.equal(page.url(), URL, 'no navigation');

    // A stale token is refreshed once from the 403 answer.
    await page.unroute('http://forms.test/**');
    let tries = 0;
    await page.route('http://forms.test/**', async (route) => {
        posts.push({ url: route.request().url(), body: '', csrf: route.request().headers()['x-csrf-token'] });
        tries++;
        if (tries === 1) return route.fulfill({ status: 403, headers: { 'X-CSRF-Token': 'fresh' }, body: '' });
        return route.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true,"message":"Ок"}' });
    });
    await page.fill('#f-name', 'Б');
    await page.click('button');
    await page.waitForFunction(() => document.querySelector('[data-lx-form-line]')?.textContent === 'Ок');
    assert.equal(tries, 2);
    assert.equal(posts[posts.length - 1].csrf, 'fresh');

    await browser.close();
    console.log('component forms: ok');
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
