// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <button data-ui-toggle data-value="yes" data-selected="false" aria-pressed="false">Toggle</button><input data-toggle-value name="toggle">
    <div data-ui-calendar><div role="grid"><div data-calendar-grid-body><button role="gridcell" data-value="1" aria-selected="true" data-selected="true" tabindex="0">1</button><button role="gridcell" data-value="2" aria-selected="false" data-selected="false" tabindex="-1">2</button></div></div><input data-calendar-value name="day" value="1"></div>
    <div data-ui-range-calendar data-calendar-month="2026-07" data-range-start="" data-range-end=""><div role="grid"><div data-calendar-grid-body><button role="gridcell" data-value="2026-07-01" tabindex="0">1</button><button role="gridcell" data-value="2026-07-02" tabindex="-1">2</button><button role="gridcell" data-value="2026-07-03" tabindex="-1">3</button></div></div><input data-range-start><input data-range-end></div>
    <div data-ui-calendar data-calendar-month="2026-07" data-selected-value=""><div data-ui-calendar-year-picker><button data-calendar-year-trigger aria-expanded="false"><span data-calendar-year-label>2026</span></button><div data-calendar-year-grid data-open="false"><button role="gridcell" data-year="2025" aria-selected="false" tabindex="-1">2025</button><button role="gridcell" data-year="2026" aria-selected="true" tabindex="0">2026</button><button role="gridcell" data-year="2027" aria-selected="false" tabindex="-1">2027</button></div></div><strong data-calendar-heading>July 2026</strong><table><tbody data-calendar-grid-body></tbody></table></div>
    <div data-ui-date-picker><input class="date-input-group__input" data-date-input="date" data-date-pattern="dd.mm.yyyy" data-date-message="Bad date"><input type="hidden" name="day" data-date-value><button data-date-picker-trigger aria-expanded="false">Open date</button><div data-date-picker-popover hidden><div data-ui-calendar data-calendar-month="2026-07" data-selected-value=""><span data-calendar-year-label>July 2026</span><table><tbody data-calendar-grid-body><tr><td><button role="gridcell" data-value="2026-07-04" tabindex="0">4</button></td></tr></tbody></table><input data-calendar-value></div></div></div>
    <div data-ui-date-range-picker><input class="date-input-group__input" data-date-input="date" data-date-pattern="dd.mm.yyyy"><input type="hidden" name="stay[start]" data-date-value><input class="date-input-group__input" data-date-input="date" data-date-pattern="dd.mm.yyyy"><input type="hidden" name="stay[end]" data-date-value><button data-date-range-picker-trigger aria-expanded="false">Open range</button><div data-date-range-picker-popover hidden><div data-ui-range-calendar data-range-start="" data-range-end=""><div role="grid"><div data-calendar-grid-body><button role="gridcell" data-value="2026-07-04" tabindex="0">4</button><button role="gridcell" data-value="2026-07-05" tabindex="-1">5</button></div></div><input data-range-start><input data-range-end></div></div></div>
    <div data-ui-menu><button data-menu-trigger aria-haspopup="menu" aria-expanded="false">Menu</button><div role="menu" hidden><button role="menuitem">First</button><button role="menuitem">Second</button></div></div>
    <div role="grid"><button role="gridcell" data-value="outside">Outside cell</button></div>
    <div role="menu"><button role="menuitem">Outside item</button></div>
    <!-- The vendor preflight border-boxes everything; this page loads no CSS, so mirror it or
         offsetWidth (border-box) and style.width (content-box) disagree and the column creeps. -->
    <style>.table__content, .table__content * { box-sizing: border-box }</style>
    <table class="table__content" style="width:400px"><thead class="table__header"><tr><th class="table__column" style="width:200px">A<div class="table__column-resizer" role="separator" aria-orientation="vertical" tabindex="0" aria-label="Resize"></div></th><th class="table__column">B</th></tr></thead><tbody class="table__body"><tr class="table__row"><td class="table__cell">1</td><td class="table__cell">2</td></tr></tbody></table>
  `);
  for (const chunk of ['-core', '-groups', '-fields', '-states', '-disclosure', '-menu', '-calendar', '-date-picker', '-table', '-data', '']) {
    await page.addScriptTag({ path: `app/Core/UI/Resources/assets/kit/controls${chunk}.js` });
  }

  await page.getByText('Toggle', { exact: true }).click();
  assert.equal(await page.getByText('Toggle', { exact: true }).getAttribute('aria-pressed'), 'true');
  assert.equal(await page.locator('[data-toggle-value]').inputValue(), 'yes');

  const calendar = page.locator('[data-ui-calendar]').first();
  await calendar.getByRole('gridcell', { name: '1' }).focus();
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Space');
  assert.equal(await calendar.locator('[data-calendar-value]').inputValue(), '2');
  assert.equal(await calendar.getByRole('gridcell', { name: '2' }).getAttribute('aria-selected'), 'true');

  const range = page.locator('[data-ui-range-calendar]').first();
  await range.getByRole('gridcell', { name: '3' }).click();
  await range.getByRole('gridcell', { name: '1' }).click();
  assert.equal(await range.locator('[data-range-start]').inputValue(), '2026-07-01');
  assert.equal(await range.locator('[data-range-end]').inputValue(), '2026-07-03');
  assert.equal(await range.getByRole('gridcell', { name: '2' }).getAttribute('data-selected'), 'true');

  const years = page.locator('[data-ui-calendar]').nth(1);
  await years.getByRole('button', { name: '2026' }).click();
  assert.equal(await years.locator('[data-calendar-year-grid]').getAttribute('data-open'), 'true');
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Enter');
  assert.equal(await years.getAttribute('data-calendar-month'), '2027-07');
  assert.equal(await years.locator('[data-calendar-grid-body] [role="gridcell"]').count(), 42);
  assert.equal(await years.locator('[data-calendar-year-grid]').getAttribute('data-open'), 'false');

  const picker = page.locator('[data-ui-date-picker]');
  await picker.getByRole('button', { name: 'Open date' }).click();
  assert.equal(await picker.locator('[data-date-picker-popover]').isHidden(), false);
  await page.keyboard.press('Escape');
  assert.equal(await picker.locator('[data-date-picker-popover]').isHidden(), true);
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'Open date');
  await picker.getByRole('button', { name: 'Open date' }).click();
  await picker.getByRole('gridcell', { name: '4' }).click();
  assert.equal(await picker.locator('[data-date-value]').inputValue(), '2026-07-04');
  assert.equal(await picker.locator('[data-date-input]').inputValue(), '04.07.2026');
  await page.waitForFunction(() => document.querySelector('[data-date-picker-popover]')?.hasAttribute('hidden'));
  await picker.locator('[data-date-input]').fill('');
  await picker.locator('[data-date-input]').pressSequentially('1208');
  assert.equal(await picker.locator('[data-date-input]').inputValue(), '12.08.');
  await picker.locator('[data-date-input]').pressSequentially('2026');
  assert.equal(await picker.locator('[data-date-value]').inputValue(), '2026-08-12');
  await picker.locator('[data-date-input]').dispatchEvent('change');
  assert.equal(await picker.locator('[data-calendar-year-label]').textContent(), 'August 2026');
  await picker.getByRole('button', { name: 'Open date' }).click();
  await picker.getByRole('gridcell', { name: '13' }).click();
  assert.equal(await picker.locator('[data-date-value]').inputValue(), '2026-08-13');
  await picker.locator('[data-date-input]').fill('31.02.2026');
  await picker.locator('[data-date-input]').dispatchEvent('change');
  assert.equal(await picker.locator('[data-date-value]').inputValue(), '');
  assert.equal(await picker.locator('[data-date-input]').evaluate((input) => /** @type {HTMLInputElement} */ (input).validationMessage), 'Bad date');

  const rangePicker = page.locator('[data-ui-date-range-picker]');
  await rangePicker.getByRole('button', { name: 'Open range' }).click();
  await rangePicker.getByRole('gridcell', { name: '4' }).click();
  await rangePicker.getByRole('gridcell', { name: '5' }).click();
  assert.deepEqual(await rangePicker.locator('[data-date-value]').evaluateAll((inputs) => inputs.map((input) => /** @type {HTMLInputElement} */ (input).value)), ['2026-07-04', '2026-07-05']);
  await rangePicker.locator('[data-date-input]').evaluateAll((inputs) => { inputs.forEach((input) => { /** @type {HTMLInputElement} */ (input).value = ''; input.dispatchEvent(new Event('change', { bubbles: true })); }); });
  assert.equal(await rangePicker.locator('[data-calendar-grid-body] [aria-selected="true"]').count(), 0);

  await page.getByText('Menu', { exact: true }).focus();
  await page.keyboard.press('ArrowDown');
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'First');
  await page.keyboard.press('End');
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'Second');
  await page.keyboard.press('Escape');
  // no state.js on this page, so FluteMotion is undefined: the motion is instant, never stuck open
  assert.equal(await page.locator('[role="menu"][hidden]').getAttribute('hidden'), '');
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'Menu');

  // With FluteMotion the vendor keyframes drive the popover: stamp the phase, and hide only
  // once the exit animation has actually ended (fill-mode is none — an early hide snaps back).
  const menuPopover = page.locator('[data-ui-menu] [role="menu"]');
  await page.evaluate(() => {
    window.__runs = [];
    // Only the menu's runs: the click also outside-dismisses the still-open date pickers.
    const menu = document.querySelector('[data-ui-menu] [role="menu"]');
    window.FluteMotion = { run: (parts, attr, done) => { parts.forEach((part) => part.setAttribute(attr, 'true')); if (parts.includes(menu)) window.__runs.push({ attr, done }); else done(); } };
  });
  await page.getByText('Menu', { exact: true }).click();
  assert.deepEqual(await page.evaluate(() => window.__runs.map((run) => run.attr)), ['data-entering'], 'open runs the enter phase');
  assert.equal(await menuPopover.getAttribute('data-entering'), 'true');
  await page.keyboard.press('Escape');
  assert.deepEqual(await page.evaluate(() => window.__runs.map((run) => run.attr)), ['data-entering', 'data-exiting'], 'close runs the exit phase');
  assert.equal(await menuPopover.getAttribute('data-exiting'), 'true');
  assert.equal(await menuPopover.evaluate((node) => node.hidden), false, 'hide waits for the exit animation to end');
  await page.evaluate(() => window.__runs.pop().done());
  assert.equal(await menuPopover.evaluate((node) => node.hidden), true, 'the exit animation end hides the popover');
  await page.evaluate(() => { delete window.FluteMotion; });

  const resizer = page.locator('.table__column-resizer');
  const columnWidth = () => page.locator('th.table__column').first().evaluate((node) => node.offsetWidth);
  const neighbourWidth = () => page.locator('th.table__column').nth(1).evaluate((node) => node.offsetWidth);
  const neighbourBefore = await neighbourWidth();
  await resizer.dispatchEvent('pointerdown', { pointerId: 11, clientX: 200 });
  assert.equal(await resizer.getAttribute('data-resizing'), 'true');
  assert.equal(await columnWidth(), 200, 'pinning the columns must not shift the one being grabbed');
  await page.dispatchEvent('body', 'pointermove', { pointerId: 11, clientX: 260 });
  assert.equal(await columnWidth(), 260, 'the drag delta widens the column it belongs to');
  assert.equal(await neighbourWidth(), neighbourBefore, 'the neighbour keeps its width instead of being squeezed');
  await page.dispatchEvent('body', 'pointermove', { pointerId: 99, clientX: 500 });
  assert.equal(await columnWidth(), 260, 'a move from another pointer is ignored');
  await page.dispatchEvent('body', 'pointermove', { pointerId: 11, clientX: 0 });
  assert.equal(await columnWidth(), 48, 'the width clamps at the minimum');
  await page.dispatchEvent('body', 'pointerup', { pointerId: 11 });
  assert.equal(await resizer.getAttribute('data-resizing'), null);
  await page.dispatchEvent('body', 'pointermove', { pointerId: 11, clientX: 400 });
  assert.equal(await columnWidth(), 48, 'moves after pointerup no longer resize');
  await resizer.focus();
  await page.keyboard.press('ArrowRight');
  assert.equal(await columnWidth(), 64, 'ArrowRight grows the column');
  assert.equal(await resizer.getAttribute('aria-valuenow'), '64');
  await page.keyboard.press('ArrowLeft');
  assert.equal(await columnWidth(), 48, 'ArrowLeft shrinks the column');

  const pageErrors = [];
  page.on('pageerror', (error) => pageErrors.push(error.message));
  await page.getByText('Outside cell', { exact: true }).click();
  await page.getByText('Outside cell', { exact: true }).focus();
  await page.keyboard.press('ArrowRight');
  await page.getByText('Outside item', { exact: true }).focus();
  await page.keyboard.press('ArrowDown');
  assert.deepEqual(pageErrors, []);
  assert.equal(await page.getByText('Outside cell', { exact: true }).getAttribute('aria-selected'), null);
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'Outside item');

  // Fixtures for the three fixes are injected after every existing assertion has run so their
  // extra [role="menu"]/[data-ui-*] nodes cannot break the broad strict-mode locators above.
  await page.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend', `
      <div data-ui-range-calendar id="range-nav" data-calendar-month="2026-07" data-range-start="" data-range-end=""><header><button type="button" data-calendar-nav="next" aria-label="Next month">›</button></header><strong data-calendar-heading>July 2026</strong><table><tbody data-calendar-grid-body></tbody></table></div>
      <div data-ui-menu data-name="fruit" id="menu-single"><button type="button" data-menu-trigger aria-haspopup="menu" aria-expanded="false">Fruit</button><div role="menu" hidden><button type="button" role="menuitem" data-menu-value="a" data-selection-mode="single" data-selected="true" aria-selected="true">Apple</button><button type="button" role="menuitem" data-menu-value="b" data-selection-mode="single" data-selected="false">Berry</button></div><input type="hidden" name="fruit" data-menu-input></div>
      <div data-ui-menu data-name="tags" id="menu-multi"><button type="button" data-menu-trigger aria-haspopup="menu" aria-expanded="false">Tags</button><div role="menu" hidden><button type="button" role="menuitem" data-menu-value="x" data-selection-mode="multiple" data-selected="false">Xtag</button><button type="button" role="menuitem" data-menu-value="y" data-selection-mode="multiple" data-selected="false">Ytag</button></div><input type="hidden" name="tags" data-menu-input></div>
      <table id="flat-sort"><thead><tr><th data-allows-sorting aria-sort="none"><button data-table-sort="0">Name<span class="table__sortable-column-indicator" hidden></span></button></th></tr></thead><tbody><tr><td>Charlie</td></tr><tr><td>Alpha</td></tr><tr><td>Bravo</td></tr></tbody></table>
      <table id="tree-sort"><thead><tr><th data-allows-sorting aria-sort="none"><button data-table-sort="0">Name<span class="table__sortable-column-indicator" hidden></span></button></th></tr></thead><tbody><tr><td data-tree-column>Root C</td></tr><tr style="--table-row-level: 2"><td data-tree-column>Child A</td></tr><tr style="--table-row-level: 2"><td data-tree-column>Child B</td></tr></tbody></table>
    `);
  });

  // Range-calendar month re-render: SSR anatomy puts a day-number span inside the cell button, with no indicator.
  await page.locator('#range-nav [data-calendar-nav]').click();
  const rangeCellAnatomy = await page.evaluate(() => {
    const cell = document.querySelector('#range-nav .range-calendar__cell');
    const button = cell && cell.querySelector(':scope > .range-calendar__cell-button');
    const indicator = cell && cell.querySelector(':scope > .range-calendar__cell-indicator');
    return {
      hasButton: !!button,
      hasIndicator: !!indicator,
      nested: !!(indicator && indicator.querySelector('.range-calendar__cell-button')),
      indicatorEmpty: !!indicator && indicator.childElementCount === 0,
      indicatorHidden: indicator && indicator.getAttribute('aria-hidden'),
      indicatorSlot: indicator && indicator.getAttribute('data-slot'),
      buttonText: button && button.textContent,
    };
  });
  assert.equal(rangeCellAnatomy.hasButton, true, 'the re-rendered range cell has a .range-calendar__cell-button child');
  assert.equal(rangeCellAnatomy.hasIndicator, false, 'the re-rendered range cell has no indicator, like the server markup');
  assert.ok(/^\d+$/.test(rangeCellAnatomy.buttonText), 'the day-number span carries the day number');

  await page.locator('#menu-single [data-menu-trigger]').click();
  await page.locator('#menu-single [data-menu-value="b"]').click();
  assert.equal(await page.locator('#menu-single [data-menu-value="b"]').getAttribute('data-selected'), 'true', 'single-select marks the clicked item');
  assert.equal(await page.locator('#menu-single [data-menu-value="a"]').getAttribute('data-selected'), 'false', 'single-select clears the previously selected item');
  assert.equal(await page.locator('#menu-single [data-menu-input]').inputValue(), 'b', 'single-select submits the clicked value');
  assert.equal(await page.locator('#menu-single [role="menu"]').isHidden(), true, 'single-select closes the menu');

  await page.locator('#menu-multi [data-menu-trigger]').click();
  await page.locator('#menu-multi [data-menu-value="x"]').click();
  await page.locator('#menu-multi [data-menu-value="y"]').click();
  assert.equal(await page.locator('#menu-multi [data-menu-value="x"]').getAttribute('data-selected'), 'true', 'multi-select keeps the first item selected');
  assert.equal(await page.locator('#menu-multi [data-menu-value="y"]').getAttribute('data-selected'), 'true', 'multi-select selects the second item too');
  assert.equal(await page.locator('#menu-multi [role="menu"]').isHidden(), false, 'multi-select keeps the menu open');
  const multiValues = await page.locator('#menu-multi input[name="tags[]"]').evaluateAll((inputs) => inputs.map((input) => input.value).sort());
  assert.deepEqual(multiValues, ['x', 'y'], 'multi-select submits one array input per selected value');

  await page.locator('#flat-sort [data-table-sort]').click();
  assert.deepEqual(await page.locator('#flat-sort tbody td').allTextContents(), ['Alpha', 'Bravo', 'Charlie'], 'a flat table sorts its rows');
  await page.locator('#tree-sort [data-table-sort]').click();
  assert.deepEqual(await page.locator('#tree-sort tbody td').allTextContents(), ['Root C', 'Child A', 'Child B'], 'a tree table does not reorder its rows');
  assert.equal(await page.locator('#tree-sort th[data-allows-sorting]').getAttribute('aria-sort'), 'ascending', 'the tree header still reflects the sort intent');

  await page.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend', `
      <div class="search-field" data-empty="true"><div data-field-group><input id="q"><button type="button" data-slot="search-field-clear-button">x</button></div></div>
      <form id="cond"><select name="kind"><option value="a">a</option><option value="b">b</option></select><div id="only-b" data-field-if='{"kind": "b"}'>B only</div></form>
      <table><tbody id="tree"><tr data-row-level="1" data-tree-parent data-expanded="true"><td><button type="button" data-table-tree-toggle aria-expanded="true">Root</button></td></tr><tr data-row-level="2"><td>Leaf</td></tr></tbody></table>
      <div id="shadow" class="scroll-shadow" style="height:40px;overflow:auto"><div style="height:200px"></div></div>`);
    window.UIKitControls.init(document.getElementById('shadow'));
  });
  await page.locator('#q').fill('abc');
  assert.equal(await page.locator('.search-field').getAttribute('data-empty'), 'false', 'a typed search field is not empty');
  await page.locator('[data-slot="search-field-clear-button"]').click();
  assert.equal(await page.locator('#q').inputValue(), '', 'the clear button empties the search field');
  assert.equal(await page.locator('.search-field').getAttribute('data-empty'), 'true', 'and marks it empty');
  await page.locator('#cond select').selectOption('a');
  await page.waitForFunction(() => document.getElementById('only-b').hidden, null, { timeout: 2000 });
  await page.locator('#cond select').selectOption('b');
  await page.waitForFunction(() => !document.getElementById('only-b').hidden, null, { timeout: 2000 });
  await page.locator('[data-table-tree-toggle]').click();
  assert.equal(await page.locator('#tree tr').nth(1).evaluate((row) => row.hidden), true, 'collapsing a tree parent hides its rows');
  assert.equal(await page.locator('[data-table-tree-toggle]').getAttribute('aria-expanded'), 'false');
  assert.equal(await page.locator('#shadow').getAttribute('data-bottom-scroll'), 'true', 'init stamps the scroll-shadow edge');
  await page.locator('#shadow').evaluate((host) => { host.scrollTop = 60; });
  await page.waitForFunction(() => document.getElementById('shadow').hasAttribute('data-top-bottom-scroll'), null, { timeout: 2000 });

  await page.evaluate(() => {
    const past = new Date(Date.now() - 3 * 3600 * 1000).toISOString();
    const soon = new Date(Date.now() + (2 * 86400 + 4 * 3600 + 600) * 1000).toISOString();
    document.documentElement.lang = 'en';
    document.body.insertAdjacentHTML('beforeend', `
      <div id="data-kit">
        <time id="ago" datetime="${past}" data-relative-time="relative">server text</time>
        <time id="left" datetime="${soon}" data-relative-time="remaining" data-left=":time left" data-expired="Expired">server text</time>
        <time id="gone" datetime="${past}" data-relative-time="remaining" data-left=":time left" data-expired="Expired">server text</time>
        <button type="button" id="copy" data-copy-value="STEAM_0:1:42" data-copied-label="Copied"><span class="copy-value__text">STEAM_0:1:42</span><span class="copy-value__status" role="status"></span></button>
        <div id="term" data-duration-field data-max-seconds="604800" data-max-message="No longer than 1 week">
          <div data-duration-presets hidden><button type="button" data-duration-preset="3600" data-amount="1" data-unit="hours">1 hour</button><button type="button" data-duration-preset="0" data-amount="0" data-unit="forever">Forever</button></div>
          <input type="number" data-duration-amount name="term_amount" value="3">
          <select data-duration-unit name="term_unit"><option value="hours">hours</option><option value="days" selected>days</option><option value="forever">forever</option></select>
          <input type="hidden" name="term" data-duration-value disabled>
          <span data-slot="field-error"></span>
        </div>
      </div>`);
    window.UIKitControls.init(document.getElementById('data-kit'));
  });
  assert.equal(await page.locator('#ago').textContent(), '3 hours ago', 'relative time is rewritten in the page language');
  assert.equal(await page.locator('#left').textContent(), '2d 4h left', 'remaining time keeps two leading parts');
  assert.equal(await page.locator('#gone').textContent(), 'Expired');
  assert.equal(await page.locator('[data-duration-presets]').evaluate((node) => node.hidden), false, 'presets appear once the script runs');
  assert.equal(await page.locator('[data-duration-value]').evaluate((input) => `${input.disabled}:${input.value}`), 'false:259200', 'the field submits seconds');
  await page.locator('[data-duration-amount]').fill('8');
  assert.equal(await page.locator('#term').getAttribute('data-invalid'), 'true', 'a value over the limit is refused');
  assert.equal(await page.locator('#term [data-slot="field-error"]').textContent(), 'No longer than 1 week');
  assert.equal(await page.locator('[data-duration-amount]').evaluate((input) => input.validity.customError), true);
  await page.locator('[data-duration-preset="3600"]').click();
  assert.equal(await page.locator('[data-duration-value]').inputValue(), '3600', 'a preset fills amount and unit');
  assert.equal(await page.locator('#term').getAttribute('data-invalid'), null, 'and clears the limit error');
  assert.equal(await page.locator('[data-duration-preset="3600"]').getAttribute('aria-pressed'), 'true');
  await page.locator('[data-duration-preset="0"]').click();
  assert.equal(await page.locator('[data-duration-value]').inputValue(), '0', 'forever is zero seconds');
  assert.equal(await page.locator('[data-duration-amount]').isDisabled(), true);
  await page.locator('#copy').click();
  assert.equal(await page.locator('#copy').getAttribute('data-copied'), 'true', 'copying is confirmed on the control');
  assert.equal(await page.locator('#copy .copy-value__status').textContent(), 'Copied', 'and announced');

  // A shell with its own controls (the admin) loads the core, one family and the entry.
  const lean = await browser.newPage();
  const errors = [];
  lean.on('pageerror', (error) => errors.push(String(error)));
  await lean.setContent(`
    <time id="ago" datetime="${new Date(Date.now() - 3 * 3600 * 1000).toISOString()}" data-relative-time="relative">server text</time>
    <button type="button" id="copy" data-copy-value="42" data-copied-label="Copied"><span class="copy-value__text">42</span><span class="copy-value__status" role="status"></span></button>
    <div data-ui-menu><button id="foreign" data-menu-trigger aria-expanded="false">Menu</button><div role="menu" hidden></div></div>
  `);
  for (const chunk of ['-core', '-data', '']) {
    await lean.addScriptTag({ path: `app/Core/UI/Resources/assets/kit/controls${chunk}.js` });
  }
  assert.notEqual(await lean.locator('#ago').textContent(), 'server text', 'the loaded family runs');
  await lean.locator('#copy').click();
  assert.equal(await lean.locator('#copy .copy-value__status').textContent(), 'Copied');
  await lean.locator('#foreign').click();
  await lean.keyboard.press('Escape');
  assert.equal(await lean.locator('#foreign').getAttribute('aria-expanded'), 'false', 'a family that was not loaded claims nothing');
  // The busy mark of a `withLoading` button lives in the core: only the button that started the request carries it.
  const busy = await lean.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend', '<form id="f"><button type="submit" data-loading-own id="own">Save</button></form><button data-loading-own id="other">Other</button>');
    const fire = (name) => document.getElementById('f').dispatchEvent(new CustomEvent(name, { bubbles: true, detail: { elt: document.getElementById('f') } }));
    fire('htmx:beforeRequest');
    const during = [document.getElementById('own').getAttribute('aria-busy'), document.getElementById('other').getAttribute('aria-busy')];
    fire('htmx:afterRequest');
    return during.concat(document.getElementById('own').getAttribute('aria-busy'));
  });
  assert.deepEqual(busy, ['true', null, null]);
  /** @type {string[]} */
  const reported = [];
  lean.on('console', (message) => { if (message.type() === 'error') reported.push(message.text()); });
  await lean.evaluate(() => { console.error('htmx:sendAbort'); console.error('htmx:sendError'); });
  assert.deepEqual(reported, ['htmx:sendError'], 'a request htmx aborted itself is not an error in the console');
  assert.deepEqual(errors, []);

  await browser.close();
  console.log('native controls DOM behavioural checks passed');
})().catch((error) => { console.error(error); process.exit(1); });
