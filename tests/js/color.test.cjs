// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <form>
      <div data-ui-color-field data-value="#aabbcc"><input data-color-native type="color" name="tone" value="#aabbcc"><input data-color-text value="#aabbcc"></div>
      <div data-ui-color-area data-hue="210" data-saturation="50" data-lightness="50" data-initial-saturation="50" data-initial-lightness="50" tabindex="0" role="slider" style="width:100px;height:100px"><span class="color-area__thumb"></span></div>
      <div data-ui-color-slider data-value="180" data-initial-value="180" data-min="0" data-max="360" data-step="1" tabindex="0" role="slider" style="width:100px;height:20px"><div data-slider-track style="width:100px;height:20px"><span data-slider-thumb></span></div><output>180</output><input data-color-native type="color" name="hue" value="#00ffff"></div>
      <div data-ui-slider data-value="25" data-min="0" data-max="100" data-step="5" data-orientation="horizontal" tabindex="0" role="slider"><div data-slider-track style="width:100px;height:20px"><span data-slider-fill></span><span data-slider-thumb></span></div><input data-slider-value type="range" name="volume" value="25" min="0" max="100" step="5"></div>
      <div data-ui-slider data-value="0" data-min="0" data-max="100" data-step="1" data-orientation="vertical" tabindex="0" role="slider"><div data-slider-track style="width:20px;height:100px"><span data-slider-fill></span><span data-slider-thumb></span></div><input data-slider-value type="range" name="vertical" value="0"></div>
      <div data-ui-slider data-value="10" data-min="0" data-max="100" data-step="1" data-readonly="true" tabindex="-1" role="slider"><div data-slider-track style="width:100px;height:20px"></div><input data-slider-value type="range" name="readonly" value="10"></div>
      <div data-ui-color-swatch-picker role="radiogroup"><label data-color-swatch-item style="--color-swatch-current:#ff0000"><input id="preset-red" type="radio" name="preset" value="#ff0000"><span></span></label><label data-color-swatch-item style="--color-swatch-current:#00ff00"><input id="preset-green" type="radio" name="preset" value="#00ff00"><span></span></label></div>
      <div data-ui-color-picker data-value="#123456"><button type="button" data-color-picker-trigger aria-expanded="false">Pick</button><div data-color-picker-popover hidden tabindex="-1"><input data-color-native type="color" name="picked" value="#123456"><input data-color-text value="#123456"></div></div>
    </form>`);
  for (const chunk of ['-model', '-popover', '-input', '']) {
    await page.addScriptTag({ path: `app/Core/UI/Resources/assets/kit/color${chunk}.js` });
  }

  const field = page.locator('[data-ui-color-field]');
  await field.locator('[data-color-text]').fill('#ABC');
  await field.locator('[data-color-text]').dispatchEvent('change');
  assert.equal(await field.locator('[data-color-native]').inputValue(), '#aabbcc');
  assert.equal(await field.locator('[data-color-text]').inputValue(), '#aabbcc');
  await field.locator('[data-color-text]').fill('nope');
  await field.locator('[data-color-text]').dispatchEvent('change');
  assert.equal(await field.locator('[data-color-text]').inputValue(), '#aabbcc');

  const area = page.locator('[data-ui-color-area]');
  await area.focus();
  await page.keyboard.press('ArrowRight');
  assert.equal(await area.getAttribute('aria-valuenow'), '51');
  await area.dispatchEvent('pointerdown', { pointerId: 7, clientX: 50, clientY: 25 });
  await area.dispatchEvent('pointerup', { pointerId: 8 });
  assert.equal(await area.locator('.color-area__thumb').getAttribute('data-dragging'), 'true');
  await area.dispatchEvent('pointerup', { pointerId: 7 });
  assert.equal(await area.locator('.color-area__thumb').getAttribute('data-dragging'), null);
  await area.focus(); await page.keyboard.press('ArrowRight');

  const colorSlider = page.locator('[data-ui-color-slider]');
  await colorSlider.focus();
  await page.keyboard.press('Home');
  assert.equal(await colorSlider.getAttribute('data-value'), '0');
  assert.equal(await colorSlider.locator('[data-color-native]').inputValue(), '#ff0000');
  await colorSlider.locator('[data-slider-track]').click({ position: { x: 75, y: 5 } });
  assert.equal(await colorSlider.getAttribute('data-value'), '270');

  const slider = page.locator('[data-ui-slider]').nth(0);
  await slider.focus();
  await page.keyboard.press('End');
  assert.equal(await slider.locator('[data-slider-value]').inputValue(), '100');
  // The vendor paints the track's reserved 12px caps from these; the end one only at max.
  assert.deepEqual(await slider.locator('[data-slider-track]').evaluate((t) => [t.dataset.fillStart, t.dataset.fillEnd]), ['true', 'true']);
  await slider.locator('[data-slider-value]').fill('45');
  await slider.locator('[data-slider-value]').dispatchEvent('input');
  assert.equal(await slider.getAttribute('aria-valuenow'), '45');
  await page.locator('form').evaluate((form) => form.reset());
  // The kit resets on a page timer after the native reset; one more page timer runs after it.
  await page.evaluate(() => new Promise((resolve) => setTimeout(resolve, 0)));
  assert.equal(await slider.locator('[data-slider-value]').inputValue(), '25');
  assert.equal(await slider.getAttribute('aria-valuenow'), '25');
  assert.equal(await area.getAttribute('data-saturation'), '50');
  assert.equal(await colorSlider.getAttribute('data-value'), '#00ffff');
  const vertical = page.locator('[data-ui-slider]').nth(1);
  assert.deepEqual(await vertical.locator('[data-slider-track]').evaluate((t) => [t.dataset.fillStart, t.dataset.fillEnd]), ['false', 'false']);
  await vertical.locator('[data-slider-track]').click({ position: { x: 5, y: 25 } });
  assert.equal(await vertical.locator('[data-slider-value]').inputValue(), '75');
  assert.deepEqual(await vertical.locator('[data-slider-track]').evaluate((t) => [t.dataset.fillStart, t.dataset.fillEnd]), ['true', 'false']);
  assert.equal(await vertical.locator('[data-slider-fill]').evaluate((f) => f.style.bottom), '0px');
  assert.equal(await vertical.locator('[data-slider-thumb]').evaluate((t) => t.style.translate), '-50% -50%');
  const readOnly = page.locator('[data-ui-slider]').nth(2);
  await readOnly.locator('[data-slider-track]').click({ position: { x: 90, y: 5 } });
  assert.equal(await readOnly.locator('[data-slider-value]').inputValue(), '10');

  const radios = page.locator('[data-ui-color-swatch-picker] input');
  await radios.nth(1).check();
  assert.equal(await radios.nth(1).locator('xpath=..').getAttribute('data-selected'), 'true');
  assert.equal(await radios.nth(1).locator('xpath=..').evaluate((el) => el.style.getPropertyValue('--color-swatch-current')), '#00ff00');

  const picker = page.locator('[data-ui-color-picker]');
  assert.equal(await picker.locator('[data-color-native]').inputValue(), '#123456');
  await picker.locator('[data-color-picker-trigger]').click();
  assert.equal(await picker.locator('[data-color-picker-trigger]').getAttribute('aria-expanded'), 'true');
  // Open state: native :popover-open and/or data-open (top-layer Popover API).
  const popoverVisible = async () =>
    page.evaluate(() => {
      const el = document.querySelector('[data-color-picker-popover]');
      if (!el) return false;
      try {
        if (el.matches(':popover-open')) return true;
      } catch (_) {}
      return el.getAttribute('data-open') === 'true';
    });
  assert.equal(await popoverVisible(), true);
  await page.keyboard.press('Escape');
  assert.equal(await popoverVisible(), false);
  assert.equal(await page.evaluate(() => document.activeElement?.textContent?.includes('Pick')), true);
  await picker.locator('[data-color-picker-trigger]').click();
  assert.equal(await popoverVisible(), true);
  await page.locator('body').click({ position: { x: 1, y: 1 } });
  assert.equal(await popoverVisible(), false);

  const data = await page.locator('form').evaluate((form) => Object.fromEntries(new FormData(form).entries()));
  assert.deepEqual(data, { tone: '#aabbcc', hue: '#00ffff', volume: '25', vertical: '75', readonly: '10', preset: '#00ff00', picked: '#123456' });
  await browser.close();
  console.log('color controls DOM behavioural checks passed');
})().catch((error) => { console.error(error); process.exit(1); });
