'use strict';

const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { chromium } = require('./playwright.cjs');

const dir = path.join(__dirname, '../../app/Themes/standard/assets/scripts/runtime');
const scripts = ['notifications-lists.js', 'notifications-surfaces.js', 'notifications-state.js', 'notifications.js']
    .map((file) => fs.readFileSync(path.join(dir, file), 'utf8'));
const html = `<!doctype html><body><button data-notification-toggle aria-label="Bell"><span id="notification-dot" data-newest-id="0"></span></button>
<div data-notification-dropdown></div></body>`;

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage();
        await page.route('http://flute.test/**', (route) => route.fulfill({ contentType: 'text/html', body: html }));
        await page.goto('http://flute.test/');
        await page.addScriptTag({ content: "window.u = (p) => '/' + p; window.FluteTheme = { csrfToken: () => 'token' };" });
        for (const content of scripts) await page.addScriptTag({ content });
        const result = await page.evaluate(async () => {
            const m = new window.NotificationManager({});
            const shown = [];
            let chimes = 0;
            m.popupEnabled = true;
            m.refreshAll = () => {};
            m.playSound = () => { chimes++; };
            m.showNotificationPopup = (n) => shown.push(n.id);
            m.arrivals = async () => [{ id: 12, url: '/seen' }, { id: 11, url: '/other' }];
            document.addEventListener('flute:notification', (e) => { if (e.detail.url === '/seen') e.preventDefault(); });
            m.newest = 12;
            m.onArrival(10);
            await new Promise((r) => setTimeout(r, 50));
            return { shown, chimes };
        });
        assert.deepStrictEqual(result, { shown: [11], chimes: 1 }, 'the page keeps one card back, the chime stays');
        console.log('notification-popup: 1 assertion passed');
    } finally {
        await browser.close();
    }
})().catch((e) => { console.error(e); process.exit(1); });
