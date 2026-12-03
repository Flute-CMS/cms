import { expect, test } from '@playwright/test';
import {
  rid, shot, openSurface, submitForm, confirmDialog, passSudo, loadAdminPage,
} from '../../helpers/index.mjs';

const MARK = 'e2e-sweep-';

function fillerFor(name, type, marker) {
  const n = (name || '').toLowerCase();
  if (type === 'number') return '1';
  if (type === 'email') return `${marker}@test.local`;
  if (type === 'checkbox' || type === 'radio') return null;
  if (n.includes('redirect') || n.includes('callback') || n.includes('endpoint')
      || n.includes('hook') || n === 'url' || n.includes('website') || n.includes('site_url')) {
    return 'https://example.com/e2e-' + marker;
  }
  if (n.includes('route') || n.includes('path') || n.includes('slug') || n.includes('uri')
      || n.includes('from_url') || n.includes('to_url') || n.includes('link')) {
    return '/' + marker;
  }
  if (n.includes('email')) return `${marker}@test.local`;
  if (n.includes('code')) return 'E2E' + marker.slice(0, 4).toUpperCase();
  if (n.includes('password')) return 'E2ePass!2026';
  return `${MARK}${marker}`;
}

async function fillForm(page, overlay, marker) {
  const inputs = overlay.locator('form input, form select, form textarea');
  const count = await inputs.count();
  const filled = [];
  const values = {};
  for (let i = 0; i < count; i += 1) {
    const el = inputs.nth(i);
    if (!(await el.isVisible())) continue;
    const tag = await el.evaluate((e) => e.tagName.toLowerCase());
    const type = await el.evaluate((e) => e.type || '');
    const name = await el.getAttribute('name');
    if (!name) continue;
    if (tag === 'select') {
      // Keep a choice already made (the unused driver); else the first real option, in any interface language.
      const pick = await el.evaluate((e) => {
        if (e.value !== '') return null;
        const o = [...e.options].find((x) => x.value !== '');
        return o ? { value: o.value, label: o.text.trim() } : null;
      });
      if (pick) { await el.selectOption(pick.value, { timeout: 5000 }).catch(() => {}); filled.push(`${name}=${pick.label.slice(0, 20)}`); values[name] = pick.label; }
      continue;
    }
    if (type === 'radio') {
      // A segmented choice already has its default: checking every radio would leave the last one.
      const chosen = await el.evaluate((e) => [...(e.form?.elements || [])].some((x) => x.type === 'radio' && x.name === e.name && x.checked));
      if (chosen) continue;
    }
    if (type === 'checkbox' || type === 'radio') {
      await el.check({ force: true, timeout: 5000 }).catch(() => {});
      filled.push(`${name}=on`);
      continue;
    }
    if (tag === 'textarea') {
      const val = /redirect|uri|callback|url|hook|endpoint/i.test(name)
        ? 'https://example.com/e2e-' + marker
        : `E2E sweep content ${marker}`;
      await el.fill(val, { timeout: 5000 }).catch(() => {});
      filled.push(`${name}=${val.slice(0, 24)}`);
      values[name] = val;
      continue;
    }
    if (type === 'file') {
      // tiny valid PNG so file-required forms (avatar frames) can pass
      const png = Buffer.from(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        'base64',
      );
      await el.setInputFiles({ name: 'e2e-frame.png', mimeType: 'image/png', buffer: png }, { timeout: 5000 }).catch(() => {});
      filled.push(`${name}=file`);
      continue;
    }
    if (type === 'hidden' || type === 'submit' || type === 'button') continue;
    const val = fillerFor(name, type, marker);
    await el.fill(val, { timeout: 5000 }).catch(() => {});
    filled.push(`${name}=${val}`);
    values[name] = val;
  }
  // free-entry pickers (addresses kept as chips): type one value, Enter takes it as typed
  const pickers = overlay.locator('form [data-picker]');
  for (let i = 0; i < await pickers.count(); i += 1) {
    const picker = pickers.nth(i);
    const state = await picker.evaluate((p) => ({
      name: p.dataset.name || '',
      custom: JSON.parse(p.querySelector('[data-picker-config]')?.textContent || '{}').custom === true,
      empty: !p.querySelector('[data-picker-values] input[value]:not([value=""])'),
    }));
    if (!state.custom || !state.empty || !(await picker.isVisible())) continue;
    const val = /redirect|uri|callback|url|hook|endpoint/i.test(state.name) ? 'https://example.com/e2e-' + marker : '/' + marker;
    try {
      await picker.locator('[data-picker-trigger]').click({ timeout: 5000 });
      await picker.locator('[data-picker-search]').fill(val, { timeout: 5000 });
      await picker.locator('[data-picker-search]').press('Enter', { timeout: 5000 });
    } catch {
      continue;
    }
    filled.push(`${state.name}=${val.slice(0, 24)}`);
    values[state.name] = val;
  }
  // media fields: pick a file through the media library so hidden value gets set
  const media = overlay.locator('[data-flute-media]').first();
  // A media field under a collapsed "More options" is optional: leave it.
  if ((await media.count()) && (await media.locator('[data-flute-media-open]').first().isVisible())) {
    const val = media.locator('[data-flute-media-value]').first();
    if ((await val.inputValue({ timeout: 3000 }).catch(() => 'n/a')) === '') {
      await media.locator('[data-flute-media-open]').first().click({ timeout: 8000 });
      await page.waitForTimeout(1200);
      const fileInput = page.locator('input[type="file"]').last();
      if (await fileInput.count()) {
        const png = Buffer.from(
          'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
          'base64',
        );
        await fileInput.setInputFiles({ name: 'e2e-frame.png', mimeType: 'image/png', buffer: png }, { timeout: 8000 }).catch(() => {});
        const lib = page.locator('.flute-mlib').last();
        await lib.locator('.flute-mlib__tile').first().click({ timeout: 20000 }).catch(() => {});
        await lib.locator('.flute-mlib__foot .flute-mlib__btn--primary').first().click({ timeout: 8000 }).catch(() => {});
        await page.waitForFunction(
          () => document.querySelector('[data-flute-media-value]')?.value !== '',
          null,
          { timeout: 20000 },
        ).catch(() => {});
        filled.push('media=uploaded');
      }
    }
  }
  return { filled, values };
}

async function classifyOutcome(page, drawer) {
  // Poll up to 60s: success = drawer closed OR reopened in edit mode (pages
  // flow reopens the surface with the new record's id); failure = visible
  // validation error; anything else at the deadline is a stuck drawer.
  const deadline = Date.now() + 60000;
  while (Date.now() < deadline) {
    const err = page.locator('[data-form-error][data-has-error], [data-field-error][data-has-error], [data-has-error]').first();
    if ((await err.count()) && (await err.isVisible())) {
      return { outcome: 'VALIDATION', detail: (await err.innerText()).trim().slice(0, 160) };
    }
    if (!(await page.locator('#flute-admin-overlay.is-open').count())) {
      return { outcome: 'OK' };
    }
    const idVal = await drawer.locator('input[name="id"]').first().inputValue({ timeout: 1000 }).catch(() => '');
    if (idVal && idVal !== '0') {
      return { outcome: 'OK', detail: 'drawer reopened in edit mode (id=' + idVal + ')' };
    }
    await page.waitForTimeout(2000);
  }
  const content = await page.content();
  if (content.includes('ViewException') || content.includes('ParseError')) {
    return { outcome: 'CRASH', detail: 'exception marker in DOM' };
  }
  const ovText = (await page.locator('#flute-admin-overlay').count())
    ? (await page.locator('#flute-admin-overlay').innerText()).slice(0, 160).replace(/\s+/g, ' ')
    : '';
  return { outcome: 'STUCK', detail: ovText };
}

async function findAndDelete(page, marker, deleteAction, rowSelectors) {
  for (const sel of rowSelectors) {
    const row = page.locator(`${sel}:has-text("${marker}")`).first();
    if (await row.count()) {
      const del = row.locator(`[data-flute-action="${deleteAction}"]`).first();
      if (await del.count()) {
        await del.dispatchEvent('click');
        await confirmDialog(page);
        await passSudo(page);
        await loadAdminPage(page);
        // A catalogue card (login providers) stays after delete, only without its delete action.
        return (await page.locator(`${sel}:has-text("${marker}") [data-flute-action="${deleteAction}"]`).count()) === 0;
      }
      throw new Error(`row ${marker} has no ${deleteAction} action`);
    }
  }
  throw new Error(`row ${marker} not found to delete`);
}

// case: { name, page, create, del?, rows?, displayField?, tab?, perPage? }
const CASES = [
  { name: 'pages', page: '/admin/pages', create: 'createPage', del: 'deletePage', rows: ['tr'] },
  { name: 'socials', page: '/admin/socials', create: 'createSocial', del: 'deleteSocial', rows: ['article.flute-provider', 'tr', 'li'], displayField: 'driverKey', unusedDriver: true },
  { name: 'oauth-clients', page: '/admin/oauth-clients', create: 'openCreateOAuthClient', del: 'deleteOAuthClient', rows: ['tr', '.flute-card', 'li'] },
  { name: 'webhooks', page: '/admin/webhooks', create: 'openCreateWebhook', del: null, rows: ['tr', '.flute-card', 'li'] },
  { name: 'server-groups', page: '/admin/servers', create: 'openCreateServerGroup', del: null, rows: ['tr', '.flute-card', 'li'] },
  { name: 'avatar-frames', page: '/admin/avatar-frames', create: 'openCreateAvatarFrame', del: 'deleteAvatarFrame', rows: ['tr', '.flute-card', 'li'], perPage: '50' },
  { name: 'promo-codes', page: '/admin/payment/promo-codes', create: 'openCreatePromoCode', del: 'deletePromoCode', rows: ['.flute-card', 'tr', 'li'], displayField: 'code' },
];

// Pick a social driver that is NOT already in the list so create->verify->delete
// is unambiguous (the list displays the driver key, not a generated name).
async function pickUnusedDriver(page) {
  const existing = await page.$$eval('tr, .flute-card, li', (els) =>
    els.map((e) => (e.innerText || '').trim().slice(0, 60)));
  const text = existing.join('\n');
  const select = page.locator('#flute-admin-overlay select[name="driverKey"]').first();
  const options = await select.locator('option').evaluateAll((els) =>
    els.filter((o) => o.value !== '').map((o) => ({ value: o.value, label: o.text.trim() })));
  return options.find((o) => !text.includes(o.label)) || options[0];
}

for (const c of CASES) {
  test(`crud sweep: ${c.name}`, async ({ page }, testInfo) => {
    test.setTimeout(300_000); // create + verify + delete on a slow dev server
    const marker = rid(6);
    const results = [];
    const consoleErrors = [];
    let displaySearch = marker;
    let displayDriver = '';
    page.on('console', (m) => {
      if (m.type() === 'error') consoleErrors.push(m.text().slice(0, 200));
    });
    page.on('pageerror', (e) => consoleErrors.push('PAGEERROR: ' + String(e).slice(0, 200)));
    try {
      const drawer = await openSurface(page, c.create, c.page);
      if (c.unusedDriver) {
        const driver = await pickUnusedDriver(page);
        if (driver) {
          await drawer.locator('select[name="driverKey"]').first().selectOption(driver.value, { timeout: 8000 });
          displayDriver = driver.label;
        }
      }
      const { filled, values } = await fillForm(page, drawer, marker);
      displaySearch = displayDriver || (c.displayField && values[c.displayField]) || marker;
      results.push(['create', 'filled ' + filled.join(', ')].join(': '));
      await submitForm(page, drawer);
      await passSudo(page);
      const r = await classifyOutcome(page, drawer);
      results.push(`create -> ${r.outcome}${r.detail ? ' | ' + r.detail : ''}`);
      if (r.outcome !== 'OK') {
        await shot(page, `sweep_${c.name}_create_${r.outcome}.png`);
        console.log(`[${c.name}] ${results.join('\n  ')}`);
        // a real bug unless it is a legit validation we did not anticipate
        expect(r.outcome, `[${c.name}] create ${r.outcome}: ${r.detail}`).toBe('OK');
        return;
      }
      const stillOpen = await page.locator('#flute-admin-overlay.is-open').count();
      if (stillOpen) {
        await page.locator('#flute-admin-overlay [data-overlay-close], #flute-admin-overlay [data-modal-close], #flute-admin-overlay .flute-overlay__close').first()
          .click({ timeout: 5000 }).catch(() => {});
        await page.waitForTimeout(800);
      }
      await loadAdminPage(page);
      if (c.perPage) {
        const per = page.locator('.flute-pagination select[data-flute-per-page]').first();
        if (await per.count()) await per.selectOption(c.perPage, { timeout: 5000 }).catch(() => {});
        await page.waitForTimeout(800);
      }
      if (c.tab) {
        const tab = page.locator(`[data-tab="${c.tab}"], [data-tabs-target="${c.tab}"], button:has-text("${c.tab}")`).first();
        if (await tab.count()) { await tab.click({ timeout: 5000 }); await page.waitForTimeout(800); }
      }
      let found = false;
      const search = async () => {
        for (const sel of c.rows) {
          if (await page.locator(`${sel}:has-text("${displaySearch}")`).count()) return true;
        }
        return false;
      };
      found = await search();
      if (!found) {
        // asc-sorted tables put new records on the last page — try it
        const last = page.locator('.flute-pagination__link[href]').filter({ hasText: /^\d+$/ }).last();
        if (await last.count()) {
          const pages = await page.$$eval('.flute-pagination__link[href]', (els) =>
            els.map((e) => parseInt((e.innerText || '').trim(), 10)).filter((n) => Number.isFinite(n)));
          const maxPage = Math.max(...pages);
          if (maxPage > 1) {
            await loadAdminPage(page, await last.getAttribute('href'));
            found = await search();
          }
        }
      }
      results.push(`verify -> ${found ? 'row found' : 'row NOT found'}`);
      expect(found, `[${c.name}] created record ${displaySearch} is listed`).toBe(true);
      if (c.del) {
        const deleted = await findAndDelete(page, displaySearch, c.del, c.rows);
        results.push(`delete -> ${deleted ? 'gone' : 'STILL PRESENT'}`);
        expect(deleted, `[${c.name}] deleted record ${displaySearch} is gone`).toBe(true);
      }
      const realErrors = consoleErrors.filter((t) => !/404|Failed to load resource|translate/i.test(t));
      if (realErrors.length) {
        results.push('console errors: ' + realErrors.join(' | '));
        await shot(page, `sweep_${c.name}_console.png`);
        throw new Error(`[${c.name}] unexpected console errors: ${realErrors.join(' | ')}`);
      }
      console.log(`[${c.name}]\n  ` + results.join('\n  '));
    } catch (e) {
      await shot(page, `sweep_${c.name}_error.png`);
      throw e;
    }
  });
}
