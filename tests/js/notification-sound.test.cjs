'use strict';

const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { chromium } = require('./playwright.cjs');

const dir = path.join(__dirname, '../../app/Themes/standard/assets/scripts/runtime');
const scripts = ['notifications-lists.js', 'notifications-surfaces.js', 'notifications-state.js', 'notifications.js']
    .map((file) => fs.readFileSync(path.join(dir, file), 'utf8'));
const stubs = `window.u = (p) => '/' + String(p).replace(/^\\//, '');
window.FluteTheme = { csrfToken: () => 'token' };`;

const bell = (sound, mention) => `<!doctype html><body>
<button data-notification-toggle aria-label="Bell"><span id="notification-dot" data-newest-id="0"
  data-sound-enabled="true" data-sound="${sound}" data-mention-sound="${mention}"></span></button>
<div data-notification-dropdown></div>
</body>`;

async function boot(page, html, local) {
    await page.route('http://flute.test/**', (route) => {
        const url = route.request().url();
        if (url.includes('/api/')) return route.fulfill({ contentType: 'application/json', body: '{"success":true}' });
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    await page.goto('http://flute.test/');
    await page.evaluate((values) => {
        for (const [key, value] of Object.entries(values)) localStorage.setItem(key, value);
    }, local);
    await page.addScriptTag({ content: stubs });
    for (const content of scripts) await page.addScriptTag({ content });
    return page.evaluate(() => {
        const m = new window.NotificationManager({});
        return { sound: m.soundOn, mention: m.mentionOn };
    });
}

(async () => {
    const browser = await chromium.launch();
    try {
        let page = await browser.newPage();
        const local = { flute_notification_sound: 'true', flute_mention_sound: 'false' };
        assert.deepStrictEqual(await boot(page, bell('false', ''), local), { sound: false, mention: false },
            'the account choice wins; an unchosen one falls back to the device');
        await page.close();

        page = await browser.newPage();
        assert.deepStrictEqual(await boot(page, bell('true', 'true'), local), { sound: true, mention: true },
            'another device reads the account, not its own storage');
        const sent = page.waitForRequest((r) => r.url().includes('/api/notifications/settings/sound'));
        await page.evaluate(() => new window.NotificationManager({}).setMentionSound(false));
        const request = await sent;
        assert.strictEqual(request.method(), 'PUT');
        assert.ok(request.url().endsWith('mention_sound=0'), request.url());
        assert.strictEqual(request.headers()['x-csrf-token'], 'token');
        await page.close();

        page = await browser.newPage();
        const calls = [];
        page.on('request', (r) => { if (r.url().includes('/api/')) calls.push(r.url()); });
        assert.deepStrictEqual(await boot(page, '<!doctype html><body></body>', local), { sound: true, mention: false },
            'a guest keeps the device choice');
        await page.evaluate(() => new window.NotificationManager({}).setSound(false));
        assert.strictEqual(await page.evaluate(() => localStorage.getItem('flute_notification_sound')), 'false');
        assert.deepStrictEqual(calls, [], 'a guest saves nothing on the server');
        await page.close();
        console.log('notification-sound: 9 assertions passed');
    } finally {
        await browser.close();
    }
})().catch((e) => { console.error(e); process.exit(1); });
