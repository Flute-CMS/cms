// @ts-check
const assert = require('node:assert/strict');
const { chromium } = require('./playwright.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <div data-ui-tabs="demo">
      <div role="tablist">
        <a role="tab" aria-selected="true" data-selected="true" aria-controls="one" tabindex="0">One</a>
        <a role="tab" aria-selected="false" data-selected="false" aria-controls="two" data-tab-url="/two" data-reloadable="false" tabindex="-1">Two</a>
        <a role="tab" aria-selected="false" data-selected="false" aria-controls="three" data-tab-url="/three" data-reloadable="true" tabindex="-1">Three</a>
        <a role="tab" aria-disabled="true" aria-controls="disabled" tabindex="-1">Disabled</a>
      </div>
      <div id="one" class="tabs__panel" role="tabpanel">One panel</div><div id="two" class="tabs__panel" role="tabpanel" hidden></div><div id="three" class="tabs__panel" role="tabpanel" hidden></div>
    </div>
    <div role="listbox" aria-label="Actions">
      <div role="option" data-listbox-value="disabled" aria-selected="true" aria-disabled="true" tabindex="0">Disabled</div>
      <div role="option" data-listbox-value="edit" aria-selected="false" data-selected="false" tabindex="-1">Edit</div>
      <div role="option" data-listbox-value="delete" aria-selected="false" data-selected="false" tabindex="-1">Delete</div>
    </div>
    <section id="profile-shape">
      <nav><div data-ui-tabs="profile-tabs" data-tabs-id="tab__profile-tabs"><div role="tablist"><button role="tab" aria-selected="true" aria-controls="profile-main">Main</button><button role="tab" aria-selected="false" aria-controls="profile-settings">Settings</button></div></div></nav>
      <div class="tabs__content" data-name="tab__profile-tabs"><div id="profile-main" class="tabs__panel" role="tabpanel">Main panel</div><div id="profile-settings" class="tabs__panel" role="tabpanel" hidden>Settings panel</div></div>
    </section>
    <section><div class="tabs__content" data-name="tab__profile-tabs"><div id="collision" role="tabpanel">Other group</div></div></section>
  `);
  await page.evaluate(() => {
    window.__loads = [];
    window.htmx = { ajax(_method, url) { window.__loads.push(url); } };
    window.__tabClickListeners = 0;
    const add = EventTarget.prototype.addEventListener;
    EventTarget.prototype.addEventListener = function (type, ...rest) {
      if (type === 'click' && this instanceof Element && this.matches('[data-ui-tabs]')) window.__tabClickListeners++;
      return add.call(this, type, ...rest);
    };
  });
  for (const name of ['tabs-panels', 'tabs-listbox', 'tabs']) await page.addScriptTag({ path: `app/Core/UI/Resources/assets/kit/${name}.js` });

  await page.getByRole('tab', { name: 'Two' }).click();
  await page.getByRole('tab', { name: 'Two' }).click();
  assert.deepEqual(await page.evaluate(() => window.__loads), ['/two'], 'in-flight request is not duplicated');
  await page.evaluate(() => document.dispatchEvent(new CustomEvent('htmx:responseError', { detail: { target: document.querySelector('#two') } })));
  await page.getByRole('tab', { name: 'Two' }).click();
  assert.deepEqual(await page.evaluate(() => window.__loads), ['/two', '/two'], 'failed non-reloadable request can retry');
  await page.evaluate(() => document.dispatchEvent(new CustomEvent('htmx:afterSwap', { detail: { target: document.querySelector('#two') } })));
  await page.getByRole('tab', { name: 'Two' }).click();
  assert.deepEqual(await page.evaluate(() => window.__loads), ['/two', '/two'], 'successful non-reloadable request loads once');
  assert.equal(await page.getByRole('tab', { name: 'Two' }).getAttribute('data-selected'), 'true');
  assert.equal(await page.getByRole('tab', { name: 'One' }).getAttribute('data-selected'), 'false');
  assert.equal(await page.locator('#two').getAttribute('hidden'), null);

  await page.getByRole('tab', { name: 'Three' }).click();
  await page.evaluate(() => document.dispatchEvent(new CustomEvent('htmx:afterSwap', { detail: { target: document.querySelector('#three') } })));
  await page.getByRole('tab', { name: 'Three' }).click();
  assert.deepEqual(await page.evaluate(() => window.__loads), ['/two', '/two', '/three', '/three'], 'reloadable=true reloads after completion');
  // A morph swap drops the bound marker; the root must not get a second set of listeners.
  const before = await page.evaluate(() => window.__tabClickListeners);
  await page.evaluate(() => {
    document.querySelectorAll('[data-tabs-bound]').forEach((root) => root.removeAttribute('data-tabs-bound'));
    document.dispatchEvent(new CustomEvent('htmx:afterSwap', { detail: { target: document.body } }));
  });
  assert.equal(await page.evaluate(() => window.__tabClickListeners), before, 'a re-processed root gets no second set of listeners');

  assert.equal(await page.getByRole('option', { name: 'Disabled' }).getAttribute('tabindex'), '-1', 'disabled selected option is removed from roving focus');
  assert.equal(await page.getByRole('option', { name: 'Edit' }).getAttribute('tabindex'), '0', 'first enabled option becomes roving target');
  await page.getByRole('option', { name: 'Edit' }).focus();
  await page.keyboard.press('ArrowDown');
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'Delete', 'arrow skips disabled option');
  assert.equal(await page.getByRole('option', { name: 'Edit' }).getAttribute('aria-selected'), 'false', 'navigation does not select');
  await page.keyboard.press('Enter');
  assert.equal(await page.getByRole('option', { name: 'Delete' }).getAttribute('aria-selected'), 'true', 'Enter selects');
  await page.keyboard.press('Home');
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'Edit');
  await page.keyboard.press('End');
  assert.equal(await page.evaluate(() => document.activeElement?.textContent), 'Delete');

  await page.locator('#profile-shape [role="tab"]', { hasText: 'Settings' }).click();
  assert.equal(await page.locator('#profile-settings').getAttribute('hidden'), null, 'profile-shaped external panel activates');
  assert.equal(await page.locator('#profile-main').getAttribute('hidden'), '', 'profile-shaped sibling panel hides');
  assert.equal(await page.locator('#collision').getAttribute('hidden'), null, 'same-name content in another container is untouched');

  await page.evaluate(() => {
    const replacement = document.createElement('div');
    replacement.setAttribute('data-ui-tabs', 'swapped');
    const list = document.createElement('div');
    list.setAttribute('role', 'tablist');
    for (const [name, selected] of [['One', true], ['Two', false]]) {
      const tab = document.createElement('button');
      tab.setAttribute('role', 'tab');
      tab.setAttribute('aria-selected', String(selected));
      tab.setAttribute('aria-controls', `swap-${name.toLowerCase()}`);
      tab.textContent = name;
      list.append(tab);
      const panel = document.createElement('div');
      panel.id = `swap-${name.toLowerCase()}`;
      panel.hidden = !selected;
      replacement.append(panel);
    }
    replacement.prepend(list);
    document.body.append(replacement);
    document.dispatchEvent(new CustomEvent('htmx:afterSwap', { detail: { target: replacement } }));
  });
  await page.locator('[data-ui-tabs="swapped"] [role="tab"]', { hasText: 'Two' }).click();
  assert.equal(await page.locator('#swap-two').getAttribute('hidden'), null, 'outerHTML replacement root binds itself');

  // Chevrons page the scroller along its own orientation; vendor CSS keys their
  // visibility on the [data-*-scroll] that controls.js stamps from native scroll.
  for (const [orientation, axis, size] of [['horizontal', 'scrollLeft', 'width'], ['vertical', 'scrollTop', 'height']]) {
    await page.evaluate(([orientation, size]) => {
      document.body.innerHTML = `
        <div data-ui-tabs="scroll-${orientation}" data-orientation="${orientation}">
          <div class="tabs__list-container">
            <button type="button" class="tabs__list-container__scroll-prev" data-tabs-scroll="prev">prev</button>
            <div class="tabs__list-container__scroller" data-orientation="${orientation}" style="overflow:auto;${size}:100px">
              <div class="tabs__list" role="tablist" style="${size === 'width' ? 'width:600px;display:flex' : 'height:600px'}">
                <button role="tab" aria-controls="s-one" aria-selected="true">One</button>
              </div>
            </div>
            <button type="button" class="tabs__list-container__scroll-next" data-tabs-scroll="next">next</button>
          </div>
        </div>`;
      document.dispatchEvent(new CustomEvent('htmx:afterSwap', { detail: { target: document.body } }));
    }, [orientation, size]);
    const scroller = page.locator(`[data-ui-tabs="scroll-${orientation}"] .tabs__list-container__scroller`);
    const offset = () => scroller.evaluate((node, axis) => node[axis], axis);
    assert.equal(await offset(), 0, `${orientation} scroller starts at origin`);
    await page.locator(`[data-ui-tabs="scroll-${orientation}"] [data-tabs-scroll="next"]`).click();
    await page.waitForFunction(([selector, axis]) => document.querySelector(selector)[axis] === 80, [`[data-ui-tabs="scroll-${orientation}"] .tabs__list-container__scroller`, axis]);
    await page.locator(`[data-ui-tabs="scroll-${orientation}"] [data-tabs-scroll="prev"]`).click();
    await page.waitForFunction(([selector, axis]) => document.querySelector(selector)[axis] === 0, [`[data-ui-tabs="scroll-${orientation}"] .tabs__list-container__scroller`, axis]);
  }

  await browser.close();
  console.log('tabs/listbox DOM behavioural checks passed');
})().catch((error) => { console.error(error); process.exit(1); });
