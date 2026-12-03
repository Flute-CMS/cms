// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await page.setContent(`<form>
    <input id="fallback" name="fallback" list="fallback-list"><datalist id="fallback-list"><option value="Native"></option></datalist>
    <div data-ui-choice="autocomplete" data-disabled="false"><div data-choice-trigger><input id="server-field" data-choice-input role="combobox" aria-expanded="false" aria-activedescendant=""><input type="hidden" name="server" value="" data-choice-key><span data-choice-indicator></span></div><div data-choice-popover hidden><div role="listbox"><button type="button" id="server-a" data-choice-option data-value="a" role="option">Alpha</button><button type="button" id="server-b" data-choice-option data-value="b" role="option" disabled data-disabled="true">Bravo</button><button type="button" id="server-c" data-choice-option data-value="c" role="option">Charlie</button><p data-choice-empty hidden>No results</p></div></div></div>
    <div data-ui-choice="combo-box" data-disabled="false"><div><input data-choice-input role="combobox" aria-expanded="false" aria-activedescendant=""><input type="hidden" name="region" value="" data-choice-key><button type="button" data-choice-trigger>Show options</button></div><div data-choice-popover hidden><div role="listbox"><button type="button" id="region-eu" data-choice-option data-value="eu" role="option">Europe</button><button type="button" id="region-us" data-choice-option data-value="us" role="option" disabled data-disabled="true">United States</button><button type="button" id="region-ap" data-choice-option data-value="ap" role="option">Asia Pacific</button><p data-choice-empty hidden>No results</p></div></div></div>
    <div id="disabled" data-ui-choice="combo-box" data-disabled="true"><input data-choice-input disabled><button type="button" data-choice-trigger disabled>Disabled</button><div data-choice-popover hidden></div></div>
    <input id="outside">
  </form>`);
  for (const chunk of ['choice-core', 'choice']) await page.addScriptTag({ path: `app/Core/UI/Resources/assets/kit/${chunk}.js` });

  await page.locator('#fallback').fill('Native');
  assert.equal(await page.locator('#fallback').getAttribute('list'), 'fallback-list');

  const autocomplete = page.locator('[data-ui-choice="autocomplete"]');
  const input = autocomplete.locator('[data-choice-input]');
  await input.focus();
  assert.equal(await input.getAttribute('aria-expanded'), 'true');
  await input.click();
  assert.equal(await input.getAttribute('aria-expanded'), 'true', 'clicking the input does not toggle its trigger closed');
  await input.fill('zzz');
  assert.equal(await autocomplete.getByText('No results').isHidden(), false);
  await input.fill('');
  assert.equal(await autocomplete.getByText('No results').isHidden(), true);
  await page.keyboard.press('End');
  assert.equal(await input.getAttribute('aria-activedescendant'), 'server-c');
  assert.equal(await page.evaluate(() => document.activeElement?.hasAttribute('data-choice-input')), true);
  await page.keyboard.press('Home');
  await autocomplete.locator('#server-c').hover();
  assert.equal(await input.getAttribute('aria-activedescendant'), 'server-c', 'the pointer moves the highlight');
  assert.equal(await autocomplete.locator('[data-focused="true"]').count(), 1, 'one highlighted row');
  await page.keyboard.press('Home');
  await page.keyboard.press('ArrowDown');
  assert.equal(await input.getAttribute('aria-activedescendant'), 'server-c');
  await page.keyboard.press('Enter');
  assert.equal(await input.inputValue(), 'Charlie', 'the visible input shows the option label');
  assert.equal(await autocomplete.locator('[data-choice-key]').inputValue(), 'c', 'the hidden key input submits the option value');
  assert.equal(await autocomplete.locator('#server-c').getAttribute('data-selected'), 'true');
  assert.equal(await autocomplete.locator('[data-choice-popover]').isHidden(), true);

  await input.fill('c'); await input.focus();
  await page.keyboard.press('Escape');
  assert.equal(await input.inputValue(), 'c');
  assert.equal(await page.evaluate(() => document.activeElement?.hasAttribute('data-choice-input')), true);
  await input.focus(); await page.locator('#outside').click();
  assert.equal(await autocomplete.locator('[data-choice-popover]').isHidden(), true);

  const combo = page.locator('[data-ui-choice="combo-box"]').first();
  await combo.getByRole('button', { name: 'Show options' }).click();
  await combo.locator('#region-ap').click();
  assert.equal(await combo.locator('[data-choice-input]').inputValue(), 'Asia Pacific', 'the visible input shows the option label');
  assert.equal(await combo.locator('[data-choice-key]').inputValue(), 'ap', 'the hidden key input submits the option value');
  const comboInput = combo.locator('[data-choice-input]');
  const shown = () => combo.locator('[data-choice-option]:not([hidden])').evaluateAll((items) => items.map((item) => item.id));
  await combo.getByRole('button', { name: 'Show options' }).click();
  assert.deepEqual(await shown(), ['region-eu', 'region-us', 'region-ap'], 'the chevron opens the whole list');
  assert.equal(await comboInput.getAttribute('aria-activedescendant'), 'region-ap', 'the chosen option is highlighted');
  await page.keyboard.press('Escape');
  await comboInput.focus();
  await page.keyboard.press('Escape');
  await page.keyboard.press('ArrowDown');
  assert.deepEqual(await shown(), ['region-eu', 'region-us', 'region-ap'], 'ArrowDown over the chosen label opens the whole list');
  await comboInput.fill('eu');
  assert.deepEqual(await shown(), ['region-eu'], 'typing filters');
  await page.keyboard.press('Escape');
  await page.keyboard.press('ArrowDown');
  assert.deepEqual(await shown(), ['region-eu'], 'a typed query keeps filtering when the list reopens');
  await page.keyboard.press('Escape');
  await combo.getByRole('button', { name: 'Show options' }).click();
  assert.deepEqual(await shown(), ['region-eu', 'region-us', 'region-ap'], 'the chevron ignores the typed query');
  await combo.locator('#region-ap').click();
  await combo.getByRole('button', { name: 'Show options' }).click();
  await combo.locator('#region-us').dispatchEvent('click');
  assert.equal(await combo.locator('[data-choice-key]').inputValue(), 'ap');
  await page.locator('#disabled button').click({ force: true });
  assert.equal(await page.locator('#disabled [data-choice-popover]').isHidden(), true);

  await page.evaluate(() => {
    const wrapper = document.createElement('div');
    wrapper.innerHTML = '<div data-ui-choice="combo-box" data-open="true"><input data-choice-input aria-expanded="true"><button data-choice-trigger></button><div data-choice-popover></div></div>';
    const root = wrapper.firstElementChild;
    window.UIKitChoice.init(root);
    if (root.dataset.open !== 'false') throw new Error('direct-root init failed');
    root.dataset.open = 'true';
    document.dispatchEvent(new CustomEvent('htmx:afterSettle', { detail: { target: wrapper } }));
    if (root.dataset.open !== 'false') throw new Error('HTMX detail target init failed');
  });

  // A fragment htmx brought: parsed with scripting off, its no-script select is a live field of the same name.
  const posted = await page.evaluate(() => {
    const parsed = new DOMParser().parseFromString('<form id="swapped"><div data-ui-choice="select"><input type="hidden" name="scope" value="group" data-choice-input><noscript><select name="scope"><option value="server" selected>Server</option><option value="group">Group</option></select></noscript><button type="button" data-choice-trigger>Group</button><div data-choice-popover hidden></div></div></form>', 'text/html');
    const form = /** @type {HTMLFormElement} */ (document.body.appendChild(document.adoptNode(/** @type {HTMLFormElement} */ (parsed.getElementById('swapped')))));
    const before = new FormData(form).getAll('scope');
    document.dispatchEvent(new CustomEvent('htmx:afterSettle', { detail: { target: form } }));
    const after = new FormData(form).getAll('scope');
    form.remove();
    return { before, after };
  });
  assert.deepEqual(posted, { before: ['group', 'server'], after: ['group'] }, 'only the value picked in the list is posted');

  const data = await page.locator('form').evaluate((form) => Object.fromEntries(new FormData(form).entries()));
  assert.deepEqual(data, { fallback: 'Native', server: 'c', region: 'ap' });
  assert.deepEqual(errors, []);
  await browser.close();
  console.log('choice controls DOM behavioural checks passed');
})().catch((error) => { console.error(error); process.exit(1); });
