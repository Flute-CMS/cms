import { test, expect } from '@playwright/test';

// Live browser gate for the UI kit at /_dev/ui-kit (FLUTE_URL, default http://localhost:8080; use localhost, not 127.0.0.1: HTMX boost needs the same origin).

const BASE = process.env.FLUTE_URL || 'http://localhost:8080';
const CATALOG = '/_dev/ui-kit';
const SHOTS = '../../.playwright-mcp';

// Known stand noise (prefetch /pricing and /meet 404s, guest /api/translate 403) is filtered by exact URL only, so other errors still fail.
const KNOWN_STAND_NOISE = [/\/pricing$/, /\/meet$/, /\/api\/translate$/];
const isStandNoise = (url) => KNOWN_STAND_NOISE.some((re) => re.test(url || ''));

function watch(page) {
  const errors = { console: [], page: [], responses: [], requests: [] };
  page.on('console', (m) => {
    if (m.type() !== 'error') return;
    const text = m.text();
    const url = m.location()?.url || '';
    if (text.includes('Failed to load resource') && isStandNoise(url)) return;
    if (text.startsWith('TRANSLATE ERROR') && url.endsWith('/assets/js/app/i18n.js')) return;
    errors.console.push(`${text} (${url})`);
  });
  page.on('pageerror', (e) => errors.page.push(String(e)));
  page.on('response', (r) => {
    if (r.status() >= 400 && !isStandNoise(r.url())) errors.responses.push(`${r.status()} ${r.url()}`);
  });
  page.on('requestfailed', (r) => errors.requests.push(`${r.failure()?.errorText} ${r.url()}`));
  return errors;
}

function expectZeroErrors(errors) {
  expect(errors.console, 'console errors').toEqual([]);
  expect(errors.page, 'page errors').toEqual([]);
  expect(errors.responses, 'HTTP >=400 responses').toEqual([]);
  expect(errors.requests, 'failed requests').toEqual([]);
}

async function gotoCatalog(page) {
  await page.goto(CATALOG, { waitUntil: 'load' });
  await page.waitForSelector('.ui-catalog');
  await expect(page.locator('html')).toHaveAttribute('data-theme', /light|dark/);
}

async function expectAllProbesRendered(page) {
  const probes = page.locator('[data-catalog-rendered-component]');
  await expect(probes).toHaveCount(82);
  const empty = await probes.evaluateAll((els) =>
    els
      .filter((el) => el.children.length === 0 && (el.textContent || '').trim() === '')
      .map((el) => el.getAttribute('data-catalog-rendered-component')),
  );
  expect(empty, 'probes rendered empty').toEqual([]);
  // Manifest lists every registered alias; upstream probes are a subset.
  const manifestCount = await page.locator('[data-catalog-component]').count();
  expect(manifestCount).toBeGreaterThanOrEqual(82);
}

async function setThemeCookie(context, theme) {
  await context.addCookies([{ name: 'theme', value: theme, url: BASE }]);
}

test.describe('ui-kit catalog gate', () => {
  test.describe.configure({ mode: 'serial' });

  test('desktop light: probes, keyboard/focus, state, choice, dates, overlays, toast, htmx swap', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await setThemeCookie(context, 'light');
    const page = await context.newPage();
    const errors = watch(page);

    await gotoCatalog(page);
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await expect(page.locator('#main .ui-catalog')).toHaveCount(1);
    await expectAllProbesRendered(page);

    // Tab until a kit .button owns focus; keyboard-driven focus must match
    // :focus-visible and show a visible ring (outline or box-shadow).
    let focused = null;
    for (let i = 0; i < 60; i++) {
      await page.keyboard.press('Tab');
      focused = await page.evaluate(() => {
        const el = document.activeElement;
        if (!el || !el.classList || !el.classList.contains('button')) return null;
        const cs = getComputedStyle(el);
        return {
          focusVisible: el.matches(':focus-visible'),
          outlineWidth: cs.outlineWidth,
          outlineStyle: cs.outlineStyle,
          boxShadow: cs.boxShadow,
        };
      });
      if (focused) break;
    }
    expect(focused, 'no .button reached via Tab').not.toBeNull();
    expect(focused.focusVisible, 'kit button must match :focus-visible after keyboard nav').toBe(true);
    const hasRing =
      (focused.outlineStyle !== 'none' && focused.outlineWidth !== '0px') ||
      (focused.boxShadow && focused.boxShadow !== 'none');
    expect(hasRing, `focus ring missing: ${JSON.stringify(focused)}`).toBe(true);

    const autoInput = page.locator('#autocomplete-catalog_server');
    const autoHost = page.locator('.autocomplete[data-ui]').first();
    await autoInput.focus(); // keyboard flag is set from the Tab presses above
    await expect(autoHost).toHaveAttribute('data-focus-visible', 'true');
    await autoInput.blur();
    await expect(autoHost).not.toHaveAttribute('data-focus-visible', 'true');
    await autoInput.dispatchEvent('pointerdown');
    await expect(autoHost).toHaveAttribute('data-pressed', 'true');
    await autoInput.dispatchEvent('pointerup');
    await expect(autoHost).not.toHaveAttribute('data-pressed', 'true');

    const toggleHost = page.locator('label.switch', { has: page.locator('#catalog_online') });
    await expect(toggleHost).toHaveAttribute('data-selected', 'true');
    await expect(toggleHost).toHaveAttribute('aria-checked', 'true');
    await toggleHost.click();
    await expect(toggleHost).toHaveAttribute('data-selected', 'false');
    await expect(toggleHost).toHaveAttribute('aria-checked', 'false');
    await expect(page.locator('#catalog_online')).not.toBeChecked();
    await toggleHost.click();
    await expect(toggleHost).toHaveAttribute('data-selected', 'true');
    await expect(page.locator('#catalog_online')).toBeChecked();

    const combo = page.locator('[data-catalog-rendered-component="combo-box"] [data-ui-choice]');
    const comboInput = combo.locator('[data-choice-input]');
    await comboInput.click();
    await expect(combo).toHaveAttribute('data-open', 'true');
    await expect(combo.locator('[data-choice-popover]')).toBeVisible();
    await expect(combo.locator('[data-choice-option]').first()).toBeVisible();
    await expect(comboInput).toHaveAttribute('aria-expanded', 'true');
    await comboInput.fill('zzz');
    await expect(combo.locator('[data-choice-empty]')).toBeVisible();
    await comboInput.press('ArrowDown'); // must not blow up on an empty list
    await comboInput.fill('');
    await comboInput.press('Escape');
    await expect(combo).toHaveAttribute('data-open', 'false');
    await expect(combo.locator('[data-choice-popover]')).toBeHidden();

    await expect(page.locator('input[name="catalog_date"]')).toHaveValue('2026-07-14');
    await expect(page.locator('[data-ui-calendar] [data-selected]').first()).toHaveCount(1);
    expect(await page.locator('[data-ui-range-calendar] [data-selected]').count()).toBeGreaterThanOrEqual(2);

    for (const alias of ['color-area', 'color-picker', 'color-slider', 'color-swatch', 'color-swatch-picker', 'color-input-group', 'color-field']) {
      const probe = page.locator(`[data-catalog-rendered-component="${alias}"]`);
      await expect(probe).toHaveCount(1);
      expect((await probe.innerHTML()).trim().length, `${alias} empty`).toBeGreaterThan(0);
    }

    // The drawer <dialog> has zero intrinsic box (its content is position:fixed),
    // so visibility is asserted on the panel element for that one.
    const panels = {
      'catalog-modal': 'dialog#catalog-modal',
      'catalog-alert': 'dialog#catalog-alert',
      'catalog-drawer': 'dialog#catalog-drawer .drawer__dialog',
    };
    for (const id of ['catalog-modal', 'catalog-alert', 'catalog-drawer']) {
      const dialog = page.locator(`dialog#${id}`);
      await page.locator(`[data-modal-open="${id}"]`).first().click();
      await expect(dialog).toHaveAttribute('open', '', { timeout: 3000 });
      await expect(page.locator(panels[id])).toBeVisible();
      await page.keyboard.press('Escape');
      await expect(dialog).not.toHaveAttribute('open', '', { timeout: 3000 });
    }

    await page.locator('[data-catalog-toast]').click();
    const toast = page.locator('[data-toast-region] .toast').first();
    await expect(toast).toBeVisible();
    await expect(toast).toContainText('Saved successfully.');
    // Vendor UX contract: the close button is pointer-inert/transparent until
    // the toast itself is hovered, then it reveals and becomes clickable.
    const closeButton = toast.locator('.toast__close-button');
    expect(await closeButton.evaluate((b) => getComputedStyle(b).pointerEvents)).toBe('none');
    await toast.hover();
    await expect(closeButton).toBeVisible();
    expect(await closeButton.evaluate((b) => getComputedStyle(b).pointerEvents)).toBe('auto');
    await closeButton.click();
    await expect(page.locator('[data-toast-region] .toast')).toHaveCount(0, { timeout: 5000 });

    await page.screenshot({ path: `${SHOTS}/prk-gate-desktop-light.png`, fullPage: true });

    await page.evaluate(() => {
      window.__gate = { swapped: 0 };
      document.addEventListener('htmx:afterSwap', () => {
        window.__gate.swapped += 1;
      });
    });
    // The header has per-theme logo variants; click whichever one is visible.
    await page.locator('nav.navbar a:visible').first().click();
    await expect
      .poll(() => page.evaluate(() => window.__gate && window.__gate.swapped), { timeout: 10_000 })
      .toBeGreaterThan(0);
    expect(await page.evaluate(() => Boolean(window.__gate)), 'full reload wiped the marker').toBe(true);
    await expect(page).toHaveURL(new URL('/', BASE).href);
    await expect(page.locator('.ui-catalog')).toHaveCount(0);

    expectZeroErrors(errors);
    await context.close();
  });

  test('desktop dark: probes, theme toggle flips both ways', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await setThemeCookie(context, 'dark');
    const page = await context.newPage();
    const errors = watch(page);

    await gotoCatalog(page);
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await expectAllProbesRendered(page);

    const bodyBg = () => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    const bgDark = await bodyBg();
    await page.locator('[data-catalog-theme]').click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    // The body background cross-fades via CSS transition; poll through it.
    await expect.poll(bodyBg, { timeout: 5000 }).not.toEqual(bgDark);
    const bgLight = await bodyBg();
    await page.locator('[data-catalog-theme]').click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await expect.poll(bodyBg, { timeout: 5000 }).toEqual(bgDark);
    expect(await page.evaluate(() => document.cookie)).toContain('theme=dark');

    await page.screenshot({ path: `${SHOTS}/prk-gate-desktop-dark.png`, fullPage: true });
    expectZeroErrors(errors);
    await context.close();
  });

  test('mobile light: probes, drawer overlay, tabbar', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    await setThemeCookie(context, 'light');
    const page = await context.newPage();
    const errors = watch(page);

    await gotoCatalog(page);
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await expectAllProbesRendered(page);
    await expect(page.locator('nav.tabbar')).toBeVisible();

    const dialog = page.locator('dialog#catalog-drawer');
    await page.locator('[data-modal-open="catalog-drawer"]').first().click();
    await expect(dialog).toHaveAttribute('open', '', { timeout: 3000 });
    await page.keyboard.press('Escape');
    await expect(dialog).not.toHaveAttribute('open', '', { timeout: 3000 });

    await page.screenshot({ path: `${SHOTS}/prk-gate-mobile-light.png`, fullPage: true });
    expectZeroErrors(errors);
    await context.close();
  });

  test('mobile dark: probes', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    await setThemeCookie(context, 'dark');
    const page = await context.newPage();
    const errors = watch(page);

    await gotoCatalog(page);
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await expectAllProbesRendered(page);

    await page.screenshot({ path: `${SHOTS}/prk-gate-mobile-dark.png`, fullPage: true });
    expectZeroErrors(errors);
    await context.close();
  });
});
