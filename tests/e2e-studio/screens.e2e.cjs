'use strict';
// Run from the repo root: DESIGN_PHASE=before node tests/e2e-studio/screens.e2e.cjs
// → tmp/e2e-studio/design/<phase>/<state>-<width>-<scheme>.png. A state the UI cannot reach is skipped, never failed.
const { run, outline, painted, shot } = require('./harness.cjs');

const PREVIEW_WAIT = 4000;

async function states({ page, canvas, seed }) {
    await seed(['hero', 'faq', 'cta-banner']);
    const key = await page.evaluate(() => 'page:' + FluteStudio.boot.page.id);
    const ids = Object.fromEntries((await outline(page)).map((b) => [b.type, b.id]));
    const settle = () => page.waitForTimeout(350); // let enter transitions finish before the shot
    const reset = async () => {
        await page.evaluate(() => {
            document.querySelectorAll(':popover-open').forEach((p) => p.hidePopover());
            document.querySelectorAll('dialog[open]').forEach((d) => d.close('cancel'));
            // The picker is a panel mode, not a popover.
            FluteStudio.palette.close();
        });
        await page.mouse.move(0, 0);
    };
    const deselect = () => page.evaluate(() => FluteStudio.app.select(null, null));
    const select = (id) => page.evaluate(([k, i]) => FluteStudio.app.select(k, i, true), [key, id]);
    const step = async (name, fn) => {
        try {
            if ((await fn()) === false) return console.log('skip', name);
            await settle();
            await shot(page, name);
        } catch (e) {
            console.log('skip', name, '—', String(e.message || e).split('\n')[0]);
        } finally {
            await reset().catch(() => {});
        }
    };

    await step('structure', async () => { await deselect(); await page.click('[data-studio-tab="structure"]'); });
    // The seed has no container: a temporary layout.stack with one child gives the tree a group.
    const before = new Set(Object.values(ids));
    await page.evaluate(async (k) => {
        const made = await FluteStudio.ops.apply(k, 'add', { type: 'layout.stack' }, { record: false });
        const parent = made.blocks.find((b) => b.type === 'layout.stack').id;
        await FluteStudio.ops.apply(k, 'add', Object.assign({ type: 'ui.text' }, FluteStudio.ops.place(k, { doc: k, parent })), { record: false });
    }, key).catch((e) => console.log('  no group seeded:', String(e).split('\n')[0]));
    await painted(page).catch(() => {});
    await step('structure-collapsed', async () => {
        await page.click('[data-studio-tab="structure"]');
        const group = page.locator('[data-studio-panel] [role="treeitem"][aria-expanded="true"]').first();
        if (!(await group.count())) return false;
        await group.focus();
        await page.keyboard.press('ArrowLeft');
    });
    for (const b of await outline(page)) {
        if (!before.has(b.id)) await page.evaluate(([k, id]) => FluteStudio.ops.apply(k, 'remove', { section: id }, { record: false }), [key, b.id]);
    }
    await painted(page);
    await step('style', async () => {
        await page.click('[data-studio-tab="style"]');
        await page.locator('[data-studio-style] .studio-style__section').first().waitFor();
    });
    await step('style-scrolled', async () => {
        await page.click('[data-studio-tab="style"]');
        const frame = page.locator('[data-studio-style] .studio-style__section').nth(1);
        if (!(await frame.count())) return false;
        await frame.evaluate((n) => n.scrollIntoView({ block: 'start' }));
    });
    await step('color-open', async () => {
        await page.click('[data-studio-tab="style"]');
        const kit = page.locator('[data-studio-style] [data-color-picker-trigger]').first();
        if (await kit.count()) return kit.click();
        const native = page.locator('[data-studio-style] input[type="color"]').first();
        if (!(await native.count())) return false;
        await native.focus(); // the native picker is OS chrome: headless shows only the focused input
    });
    await page.click('[data-studio-tab="structure"]');

    await step('inspector-settings', async () => {
        await select(ids.hero);
        await page.locator('[data-studio-inspector-tab="settings"]').click();
    });
    await step('inspector-look', async () => {
        await select(ids.hero);
        await page.locator('[data-studio-inspector-tab="look"]').click();
    });
    await step('select-open', async () => {
        await select(ids.hero);
        await page.locator('[data-studio-inspector-tab="look"]').click();
        const field = page.locator('[data-studio-inspector] [data-studio-field="variant"]');
        await field.waitFor();
        const trigger = field.locator('[data-choice-trigger]');
        if (await trigger.count()) return trigger.click();
        await field.locator('select').focus();
    });
    await step('inspector-code', async () => {
        if (!(await page.evaluate(() => !!(FluteStudio.boot.can && FluteStudio.boot.can.css)))) return false;
        await select(ids.hero);
        // «Код блока» lives in the block menu until someone opens it once.
        await page.evaluate(() => FluteStudio.inspector.open('code'));
        await page.locator('[data-studio-inspector-tab="code"][aria-selected="true"]').waitFor();
    });
    await page.locator('[data-studio-inspector-tab="settings"]').click().catch(() => {});

    await step('canvas-selected', async () => {
        await deselect();
        await canvas.locator('[data-fs-id="' + ids.hero + '"]').click({ position: { x: 40, y: 40 } });
    });
    await deselect();
    await step('canvas-hover', () => canvas.locator('[data-fs-id="' + ids.faq + '"]').hover());
    await step('canvas-plus', async () => {
        const faq = canvas.locator('[data-fs-id="' + ids.faq + '"]');
        const box = await faq.boundingBox();
        if (!box) return false;
        await faq.hover({ position: { x: box.width / 2, y: box.height - 4 } });
    });

    await step('palette', async () => {
        await page.evaluate((doc) => FluteStudio.palette.open({ doc }), key);
        await page.waitForFunction(() => {
            return !document.querySelector('.studio-palette__ghost') && !!document.querySelector('#studio-palette-rows .studio-palette__row');
        }, null, { timeout: PREVIEW_WAIT }).catch(() => {});
    });
    await step('palette-shell', async () => {
        const zone = await page.evaluate(() => FluteStudio.store.get().order.find((k) => k.indexOf('zone:shell.header') === 0) || null);
        if (!zone) return false;
        await page.evaluate((doc) => FluteStudio.palette.open({ doc }), zone);
        await page.waitForFunction(() => {
            return !document.querySelector('.studio-palette__ghost') && !!document.querySelector('#studio-palette-rows .studio-palette__row');
        }, null, { timeout: PREVIEW_WAIT }).catch(() => {});
    });

    await step('pages-menu', () => page.click('[data-studio-pages]'));
    await step('versions-menu', async () => {
        await page.click('[data-studio-versions]');
        await page.waitForFunction(() => !document.querySelector('.studio-versions__list[aria-busy]'));
    });
    await step('publish-dialog', async () => {
        await page.click('[data-studio-publish]');
        await page.locator('[data-studio-dialog="publish"]').waitFor({ state: 'visible' });
        await page.waitForTimeout(500);
    });
    await step('confirm-dialog', async () => {
        await page.click('[data-studio-versions]');
        await page.waitForFunction(() => !document.querySelector('.studio-versions__list[aria-busy]'));
        const restore = page.locator('[data-studio-versions-menu] [data-studio-version-restore]').first();
        if (!(await restore.count())) return false;
        await restore.click();
        await page.locator('[data-studio-dialog="confirm"]').waitFor({ state: 'visible' });
    });
}

(async () => {
    for (const width of [1440, 1280]) {
        for (const colorScheme of ['light', 'dark']) {
            await run('screens ' + width + ' ' + colorScheme, states, { ownPage: true, viewport: { width, height: 900 }, colorScheme });
        }
    }
})().catch((e) => { console.error(e); process.exitCode = 1; });
