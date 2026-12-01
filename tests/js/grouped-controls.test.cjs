'use strict';

const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <div class="toggle-button-group toggle-button-group--horizontal" data-ui-toggle-group data-name="view" data-selection-mode="single" data-required="true">
      <button data-ui-toggle data-value="grid" aria-pressed="true" data-selected="true">Grid</button>
      <button data-ui-toggle data-value="disabled" aria-pressed="false" disabled>Disabled</button>
      <button data-ui-toggle data-value="list" aria-pressed="false">List</button>
    </div><span data-toggle-group-values hidden></span>
    <div data-ui-toggle-group data-name="locked" data-selection-mode="single" data-disabled="true"><button data-ui-toggle data-value="x" aria-pressed="true">Locked toggle</button></div><span data-toggle-group-values hidden></span>
    <div data-ui-tag-group data-name="labels" data-selection-mode="multiple" data-required="true"><div role="listbox">
      <span data-ui-tag data-value="php" data-selected="true"><button data-tag-select aria-pressed="true">PHP</button><button data-tag-remove>Remove PHP</button></span>
      <span data-ui-tag data-value="js" data-selected="false"><button data-tag-select aria-pressed="false">JS</button><button data-tag-remove>Remove JS</button></span>
    </div><span data-tag-group-values></span></div>
    <div data-ui-tag-group data-name="requiredDisabled" data-selection-mode="multiple" data-required="true"><span data-ui-tag data-value="disabled-selected" data-selected="true" data-disabled="true"><button data-tag-select disabled>Disabled selected tag</button></span><span data-ui-tag data-value="enabled-selected" data-selected="true"><button data-tag-select>Enabled selected tag</button><button data-tag-remove>Remove enabled selected tag</button></span><span data-tag-group-values></span></div>
    <div data-ui-tag-group data-name="lockedTags" data-selection-mode="single" data-disabled="true"><span data-ui-tag data-value="locked" data-selected="true"><button data-tag-select>Locked tag</button><button data-tag-remove>Remove locked tag</button></span><span data-tag-group-values></span></div>
    <span data-ui-tag data-value="solo" data-selected="false"><button data-tag-select>Solo</button><button data-tag-remove>Remove solo</button></span>
    <fieldset class="checkbox-group" data-required="true"><label><input type="checkbox" name="topics" value="disabled" disabled checked>Disabled checked</label><label data-slot="checkbox"><input type="checkbox" name="topics" value="a">A</label><label data-slot="checkbox"><input type="checkbox" name="topics" value="b">B</label></fieldset>
    <fieldset class="checkbox-group" data-required="true"><input type="checkbox" name="none" disabled></fieldset>
    <details data-ui-disclosure data-expanded="false"><summary class="disclosure__trigger">Details</summary><span class="disclosure__indicator" data-expanded="false"></span><div class="disclosure__body" data-expanded="false"><div class="disclosure__content" data-expanded="false">Body</div></div></details>
    <details data-ui-disclosure data-expanded="false"><summary class="disclosure__trigger" aria-disabled="true">Locked details</summary><p>Locked body</p></details>
    <div data-ui-menu data-name="action"><button data-menu-trigger aria-haspopup="menu" aria-expanded="false">Actions</button><div role="menu" hidden>
      <button role="menuitem" data-menu-value="edit">Edit</button><button role="menuitem" aria-disabled="true">Disabled</button><button role="menuitem" data-menu-value="delete">Delete</button>
    </div><input data-menu-input></div>
  `);
  for (const chunk of ['-core', '-groups', '-fields', '-states', '-disclosure', '-menu', '-calendar', '-date-picker', '-table', '-data', '']) {
    await page.addScriptTag({ path: `app/Core/UI/Resources/assets/kit/controls${chunk}.js` });
  }

  assert.deepEqual(await page.locator('[data-toggle-group-values] input').first().evaluateAll((inputs) => inputs.map((input) => [input.name, input.value])), [['view', 'grid']], 'initial toggle values synchronize');
  assert.deepEqual(await page.locator('[data-tag-group-values]').first().locator('input').evaluateAll((inputs) => inputs.map((input) => [input.name, input.value])), [['labels[]', 'php']], 'initial tag values synchronize');
  assert.equal(await page.getByText('Locked toggle', { exact: true }).isDisabled(), true);
  assert.equal(await page.getByText('Locked tag', { exact: true }).isDisabled(), true);
  assert.equal(await page.getByText('Remove locked tag', { exact: true }).isDisabled(), true);
  assert.deepEqual(await page.locator('[data-ui-tag-group][data-name="requiredDisabled"] [data-tag-group-values] input').evaluateAll((inputs) => inputs.map((input) => input.value)), ['enabled-selected'], 'disabled selected tag is not serialized');
  await page.getByText('Remove enabled selected tag', { exact: true }).click();
  assert.equal(await page.locator('[data-ui-tag][data-value="enabled-selected"]').count(), 1, 'disabled selected tag does not satisfy required removal guard');
  assert.equal(await page.locator('.checkbox-group').first().locator('input').nth(0).evaluate((input) => input.validationMessage), '', 'disabled first checkbox carries no validity');
  assert.equal(await page.locator('.checkbox-group').first().locator('input').nth(1).evaluate((input) => input.validationMessage), 'Select at least one option.', 'disabled checked checkbox does not satisfy required group');
  assert.equal(await page.locator('.checkbox-group').nth(1).locator('input').evaluate((input) => input.validationMessage), '', 'zero enabled checkbox group is safe');
  await page.locator('.checkbox-group').first().locator('input').nth(2).check();
  assert.equal(await page.locator('.checkbox-group').first().locator('input').nth(1).evaluate((input) => input.validationMessage), '');

  await page.getByText('Grid', { exact: true }).focus();
  await page.keyboard.press('ArrowRight');
  assert.equal(await page.evaluate(() => document.activeElement.textContent), 'List', 'roving focus skips disabled toggles');
  await page.keyboard.press('Space');
  assert.equal(await page.getByText('List', { exact: true }).getAttribute('aria-pressed'), 'true');
  assert.deepEqual(await page.locator('[data-toggle-group-values] input').evaluateAll((inputs) => inputs.map((input) => [input.name, input.value])), [['view', 'list']]);

  await page.getByText('JS', { exact: true }).click();
  assert.equal(await page.getByText('JS', { exact: true }).getAttribute('aria-pressed'), 'true');
  assert.equal(await page.locator('[data-ui-tag][data-value="js"]').getAttribute('data-focus-visible'), null, 'a click draws no focus ring');
  await page.keyboard.press('Tab');
  assert.equal(await page.evaluate(() => document.activeElement.textContent), 'Remove JS');
  assert.equal(await page.locator('[data-ui-tag][data-value="js"]').getAttribute('data-focus-visible'), 'true', 'tag root receives keyboard focus state');
  await page.keyboard.press('Shift+Tab');
  assert.equal(await page.locator('[data-ui-tag][data-value="js"]').getAttribute('data-focus-visible'), 'true', 'tag root retains select focus state');
  assert.deepEqual(await page.locator('[data-tag-group-values]').first().locator('input').evaluateAll((inputs) => inputs.map((input) => [input.name, input.value])), [['labels[]', 'php'], ['labels[]', 'js']]);
  await page.getByText('Remove JS', { exact: true }).click();
  assert.equal(await page.locator('[data-ui-tag][data-value="js"]').count(), 0);
  await page.getByText('Remove PHP', { exact: true }).click();
  assert.equal(await page.locator('[data-ui-tag][data-value="php"]').count(), 1, 'required group rejects removal of last selected enabled tag');
  await page.getByText('Remove solo', { exact: true }).click();
  assert.equal(await page.getByText('Solo', { exact: true }).count(), 0, 'standalone removable tag is null-safe');

  await page.getByText('Details', { exact: true }).click();
  await page.waitForFunction(() => document.querySelector('[data-ui-disclosure]').dataset.expanded === 'true');
  assert.equal(await page.locator('[data-ui-disclosure]').first().getAttribute('data-expanded'), 'true');
  assert.equal(await page.locator('.disclosure__indicator').getAttribute('data-expanded'), 'true');
  assert.equal(await page.locator('.disclosure__body').getAttribute('data-expanded'), 'true');
  assert.equal(await page.locator('.disclosure__content').getAttribute('data-expanded'), 'true');
  assert.match(await page.locator('.disclosure__content').evaluate((el) => el.style.getPropertyValue('--disclosure-panel-height')), /^[1-9][\d.]*px$/, 'disclosure panel height is measured on open');
  // click() runs the handler synchronously, so the collapse state is readable before the close timer can fire.
  assert.deepEqual(await page.locator('summary.disclosure__trigger').first().evaluate((el) => { el.click(); const item = el.closest('details'); return [item.open, item.querySelector('.disclosure__content').dataset.expanded, item.querySelector('.disclosure__content').style.getPropertyValue('--disclosure-panel-height')]; }), [true, 'false', '0px'], 'disclosure collapses before native details drops the panel');
  await page.waitForFunction(() => !document.querySelector('[data-ui-disclosure]').open);
  await page.getByText('Locked details', { exact: true }).click();
  assert.equal(await page.getByText('Locked details', { exact: true }).locator('..').getAttribute('open'), null, 'disabled disclosure blocks click');
  await page.getByText('Locked details', { exact: true }).focus();
  await page.keyboard.press('Enter');
  await page.keyboard.press('Space');
  assert.equal(await page.getByText('Locked details', { exact: true }).locator('..').getAttribute('open'), null, 'disabled disclosure blocks keyboard');

  await page.getByText('Actions', { exact: true }).focus();
  await page.keyboard.press('ArrowDown');
  await page.keyboard.press('ArrowDown');
  assert.equal(await page.evaluate(() => document.activeElement.textContent), 'Delete', 'menu navigation skips disabled items');
  await page.keyboard.press('Enter');
  assert.equal(await page.locator('[data-menu-input]').inputValue(), 'delete');
  assert.equal(await page.evaluate(() => document.activeElement.textContent), 'Actions', 'menu selection restores trigger focus');

  await page.evaluate(() => {
    // htmx swaps the component's whole fragment: the group plus the value carrier trailing it
    // (the carrier cannot live inside the group without stealing :last-child from the last button).
    const swapped = document.createElement('div');
    swapped.innerHTML = '<div data-ui-toggle-group data-name="swap"><button data-ui-toggle data-value="fresh" aria-pressed="true">Fresh</button></div><span data-toggle-group-values hidden></span>';
    document.dispatchEvent(new CustomEvent('htmx:afterSwap', { detail: { target: swapped } }));
    const input = swapped.querySelector('[data-toggle-group-values] input');
    if (!input || input.name !== 'swap' || input.value !== 'fresh') throw new Error('swapped root was not initialized');
  });

  await browser.close();
  console.log('grouped controls DOM behavioural checks passed');
})().catch((error) => { console.error(error); process.exit(1); });
