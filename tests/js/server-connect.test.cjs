// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('./playwright.cjs');

const script = fs.readFileSync('app/Core/UI/Resources/assets/kit/server-connect.js', 'utf8');

/** @param {Array<Record<string, unknown>>|null} addresses */
const markup = (addresses) => {
    const primary = '10.0.0.1:27015';
    const attrs = addresses
        ? ` data-server-connect="7" data-country-url="/visitor/country" data-remember-own="2" data-check-ms="800" data-addresses='${JSON.stringify(addresses)}'`
        : '';
    const picks = (addresses || [])
        .map((a) => `<button type="button" class="menu-item" role="menuitem" data-selected="false" data-server-connect-pick="${a.address}" data-server-connect-for="7">${a.address}</button>`)
        .join('');
    return `<!doctype html><html lang="ru"><body>
        <div class="server-connect"${attrs}>
            <button type="button" class="copy-value" ${addresses ? 'data-server-connect-for="7"' : ''} data-copy-value="${primary}"><span class="copy-value__text">${primary}</span></button>
            <a href="steam://connect/${primary}" ${addresses ? 'data-server-connect-for="7"' : ''}>Connect</a>
        </div>
        <!-- a module's own markup elsewhere on the page: prefix and inner markup survive -->
        ${addresses ? `<button class="own" data-server-connect-for="7" data-copy-value="connect ${primary}" data-tooltip="Copy ${primary}"><span class="sr-only">${primary}</span></button>` : ''}
        <!-- the dropdown portals its menu out of the component -->
            ${addresses ? `<button type="button" class="menu-item" role="menuitem" data-selected="true" data-server-connect-pick="" data-server-connect-for="7">auto</button>${picks}` : ''}
        <script>${script}</script>
    </body></html>`;
};

const PRIMARY = { address: '10.0.0.1:27015', label: '', countries: [], check: '', primary: true };
const KZ = { address: 'kz.example.com:27015', label: 'Almaty', countries: ['KZ'], check: '', primary: false };
const EU = { address: 'eu.example.com:27015', label: 'EU', countries: [], check: 'https://eu.example.com/ping', primary: false };

/**
 * @param {import('playwright').Browser} browser
 * @param {string} html
 * @param {{locale?: string, country?: string|null, up?: string[], storage?: Record<string, string>}} [opts]
 */
const open = async (browser, html, opts = {}) => {
    const context = await browser.newContext({ locale: opts.locale || 'en-US' });
    const page = await context.newPage();
    const asked = { country: 0 };
    await page.route('**/*', (route) => {
        const url = new URL(route.request().url());
        if (url.host === 'flute.test' && url.pathname === '/visitor/country') {
            asked.country++;
            return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ country: opts.country ?? null }) });
        }
        if (url.host === 'flute.test') return route.fulfill({ contentType: 'text/html', body: html });
        return (opts.up || []).includes(url.host) ? route.fulfill({ body: 'ok' }) : route.abort('connectionrefused');
    });
    if (opts.storage) {
        await context.addInitScript((items) => {
            for (const [k, v] of Object.entries(items)) window.localStorage.setItem(k, v);
        }, opts.storage);
    }
    await page.goto('http://flute.test/');
    return { page, context, asked };
};

/** @param {import('playwright').Page} page */
const shown = async (page) => {
    await page.waitForFunction(() => document.querySelector('[data-server-connect]')?.getAttribute('data-server-connect-address'));
    return page.evaluate(() => ({
        text: document.querySelector('.copy-value__text')?.textContent,
        copy: document.querySelector('.copy-value')?.getAttribute('data-copy-value'),
        href: document.querySelector('a')?.getAttribute('href'),
    }));
};

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        // Pure rule: the country rule leads, a failed check yields to a passed one, else no-check, else first.
        {
            const { page, context } = await open(browser, markup(null));
            const r = await page.evaluate(
                ([P, K, E]) => {
                    const S = /** @type {any} */ (window).FluteServerConnect;
                    return [
                        S.choose([P, K, E], 'KZ', {}).address,
                        S.choose([P, K, E], 'DE', {}).address,
                        S.choose([{ ...P, check: 'https://p/' }, K, E], '', { [P.address]: false, [E.address]: true }).address,
                        S.choose([{ ...P, check: 'https://p/' }, K, E], '', { [P.address]: false, [E.address]: false }).address,
                        S.choose([{ ...P, check: 'https://p/' }, E], '', { [P.address]: false, [E.address]: false }).address,
                    ];
                },
                [PRIMARY, KZ, EU],
            );
            assert.deepEqual(r, [KZ.address, PRIMARY.address, EU.address, KZ.address, PRIMARY.address]);
            await context.close();
        }

        // Empty list = the old markup: nothing is touched, no country is asked.
        {
            const { page, context, asked } = await open(browser, markup(null));
            await page.waitForTimeout(150);
            assert.equal(await page.locator('a').getAttribute('href'), 'steam://connect/10.0.0.1:27015');
            assert.equal(asked.country, 0);
            await context.close();
        }

        // Country: the edge's header wins; without it the browser language decides.
        {
            const { page, context, asked } = await open(browser, markup([PRIMARY, KZ]), { country: 'KZ' });
            assert.deepEqual(await shown(page), { text: KZ.address, copy: KZ.address, href: 'steam://connect/' + KZ.address });
            assert.equal(asked.country, 1);
            assert.deepEqual(
                await page.evaluate(() => {
                    const own = document.querySelector('.own');
                    return [own?.getAttribute('data-copy-value'), own?.getAttribute('data-tooltip'), own?.innerHTML];
                }),
                ['connect ' + KZ.address, 'Copy ' + KZ.address, `<span class="sr-only">${KZ.address}</span>`],
            );
            await context.close();
        }
        {
            const { page, context } = await open(browser, markup([PRIMARY, KZ]), { locale: 'kk-KZ', country: null });
            assert.equal((await shown(page)).text, KZ.address);
            await context.close();
        }
        {
            const { page, context } = await open(browser, markup([PRIMARY, KZ]), { locale: 'de-DE', country: null });
            assert.equal((await shown(page)).text, PRIMARY.address);
            await context.close();
        }

        {
            const p = { ...PRIMARY, check: 'https://main.example.com/ping' };
            const down = await open(browser, markup([p, EU]), { up: ['eu.example.com'] });
            assert.equal((await shown(down.page)).text, EU.address);
            const remembered = await down.page.evaluate(() => JSON.parse(localStorage.getItem('flute.server-connect.7') || '{}'));
            assert.equal(remembered.a, EU.address);
            assert.equal(remembered.own, false);
            await down.context.close();

            const up = await open(browser, markup([p, EU]), { up: ['eu.example.com', 'main.example.com'] });
            assert.equal((await shown(up.page)).text, PRIMARY.address);
            await up.context.close();
        }

        // Own choice: taken at once, remembered, outranks the rules; "auto" hands back to them.
        {
            const { page, context } = await open(browser, markup([PRIMARY, KZ, EU]), { country: 'KZ' });
            assert.equal((await shown(page)).text, KZ.address);
            await page.locator(`[data-server-connect-pick="${EU.address}"]`).click();
            assert.equal((await shown(page)).text, EU.address);
            assert.equal(await page.locator(`[data-server-connect-pick="${EU.address}"]`).getAttribute('data-selected'), 'true');
            const own = await page.evaluate(() => JSON.parse(localStorage.getItem('flute.server-connect.7') || '{}'));
            const left = own.t - Date.now();
            assert.ok(own.own && left > 86400e3 && left <= 2 * 86400e3, 'the own pick lives as long as the site says (2 days here)');
            assert.equal(await page.locator('[data-server-connect-pick=""]').getAttribute('data-selected'), 'false');
            // Copying the address is not a choice: the own pick stays.
            await page.locator('.copy-value').click();
            assert.equal((await shown(page)).text, EU.address);
            assert.ok(JSON.parse(await page.evaluate(() => localStorage.getItem('flute.server-connect.7') || '{}')).own, 'still the own pick after a copy');
            await page.reload();
            assert.equal((await shown(page)).text, EU.address);
            await page.locator('[data-server-connect-pick=""]').click();
            await page.waitForFunction((a) => document.querySelector('.copy-value__text')?.textContent === a, KZ.address);
            assert.equal(await page.locator('[data-server-connect-pick=""]').getAttribute('data-selected'), 'true');
            await context.close();
        }

        {
            const stale = JSON.stringify({ a: 'gone.example.com:27015', own: true, t: Date.now() + 1e6 });
            const { page, context } = await open(browser, markup([PRIMARY, KZ]), { storage: { 'flute.server-connect.7': stale } });
            assert.equal((await shown(page)).text, PRIMARY.address);
            await context.close();
        }
        console.log('server-connect: ok');
    } finally {
        await browser.close();
    }
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
