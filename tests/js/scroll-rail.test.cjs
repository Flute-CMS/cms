// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

// A horizontal scroll-shadow scrolls by wheel and by drag; at an end the wheel goes to the page,
// and the click that ends a drag never reaches the item under it.
(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 600, height: 400 } });
  await page.setContent(`
    <div style="height:1200px">
      <div class="scroll-shadow-rail" data-l-prev="Back" data-l-next="More">
        <div class="scroll-shadow scroll-shadow--horizontal scroll-shadow--fade" id="rail" style="overflow-x:auto;display:flex;gap:8px;width:400px">
          ${Array.from({ length: 12 }, (_, i) => `<button style="flex:none;width:120px;height:80px" onclick="window.hits=(window.hits||0)+1">${i}</button>`).join('')}
        </div>
      </div>
    </div>`);
  for (const chunk of ['-core', '-groups', '-fields', '-states', '-disclosure', '-menu', '-calendar', '-date-picker', '-table', '-data', '']) {
    await page.addScriptTag({ path: `app/Core/UI/Resources/assets/kit/controls${chunk}.js` });
  }
  const rail = page.locator('#rail');
  assert.equal(await rail.getAttribute('data-right-scroll'), 'true', 'init stamps the fade before any scroll');

  await page.mouse.move(200, 40);
  await page.waitForTimeout(250);
  await page.mouse.wheel(0, 300);
  await page.waitForTimeout(100);
  assert.ok((await rail.evaluate((n) => n.scrollLeft)) > 0, 'the wheel turns the rail');
  assert.equal(await page.evaluate(() => window.scrollY), 0, 'the page stays');
  assert.equal(await page.locator('.scroll-shadow-rail__step').count(), 2, 'prev / next are added');

  await rail.evaluate((n) => { n.scrollLeft = n.scrollWidth; });
  await page.waitForTimeout(250);
  await page.mouse.wheel(0, 200);
  await page.waitForTimeout(100);
  assert.ok((await page.evaluate(() => window.scrollY)) > 0, 'at the end the page scrolls');

  await page.evaluate(() => window.scrollTo(0, 0));
  await rail.evaluate((n) => { n.scrollLeft = 0; });
  await page.mouse.move(300, 40);
  await page.mouse.down();
  await page.mouse.move(150, 40, { steps: 5 });
  await page.mouse.up();
  assert.ok((await rail.evaluate((n) => n.scrollLeft)) >= 140, 'a drag moves the rail');
  assert.equal(await page.evaluate(() => window.hits || 0), 0, 'the click after a drag is swallowed');
  await page.mouse.click(60, 40);
  assert.equal(await page.evaluate(() => window.hits || 0), 1, 'a plain click still lands');

  await browser.close();
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
