// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent('<div class="input-otp otp-input-wrapper"><div class="input-otp__group otp-input"><input class="input-otp__slot otp-input__field"><input class="input-otp__slot otp-input__field"></div><input type="hidden" name="code"></div>');
  await page.addScriptTag({ path: 'app/Themes/standard/assets/scripts/ui/otp-input.js' });
  await page.evaluate(() => initOtpInputs());
  const slots = page.locator('.input-otp__slot');
  await slots.nth(0).fill('1');
  await slots.nth(1).fill('2');
  assert.equal(await page.locator('input[name="code"]').inputValue(), '12');
  await page.evaluate(() => {
    const data = new DataTransfer();
    data.setData('text', '98');
    document.querySelector('.input-otp__slot').dispatchEvent(new ClipboardEvent('paste', { bubbles: true, clipboardData: data }));
  });
  assert.equal(await page.locator('input[name="code"]').inputValue(), '98');

  // grouped markup: slots are collected from the wrapper, so a separator between
  // two groups must not break typing/paste continuity across the boundary.
  await page.setContent('<div class="input-otp otp-input-wrapper"><div class="input-otp__group otp-input"><input class="input-otp__slot otp-input__field"><input class="input-otp__slot otp-input__field"></div><div class="input-otp__separator"></div><div class="input-otp__group otp-input"><input class="input-otp__slot otp-input__field"><input class="input-otp__slot otp-input__field"></div><input type="hidden" name="grouped"></div>');
  await page.addScriptTag({ path: 'app/Themes/standard/assets/scripts/ui/otp-input.js' });
  await page.evaluate(() => initOtpInputs());
  const grouped = page.locator('.input-otp__slot');
  assert.equal(await grouped.count(), 4);
  await grouped.nth(3).fill('4');
  assert.equal(await page.locator('input[name="grouped"]').inputValue(), '4', 'slot past the separator feeds the hidden input');
  await page.evaluate(() => {
    const data = new DataTransfer();
    data.setData('text', '1234');
    document.querySelector('.input-otp__slot').dispatchEvent(new ClipboardEvent('paste', { bubbles: true, clipboardData: data }));
  });
  assert.equal(await page.locator('input[name="grouped"]').inputValue(), '1234', 'paste spans both groups');

  await browser.close();
  console.log('exact input otp: typing, paste and grouped slots passed');
})().catch((error) => { console.error(error); process.exit(1); });
