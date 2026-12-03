import { gotoPage } from './base.mjs';

// Click a [data-modal-open] trigger and wait for the dialog to be visible.
// Returns the dialog locator. `modalName` is the element id (e.g. 'auth-modal').
// Falls back to a synthetic JS click when a dev overlay (e.g. the Symfony
// toolbar) intercepts the pointer event at the trigger's coordinates.
export async function openModal(page, modalName) {
  const trigger = page.locator(`[data-modal-open="${modalName}"]`).first();
  const dialog = page.locator(`#${modalName}`).first();

  try {
    await trigger.click({ force: true, timeout: 8000 });
  } catch {
  }
  try {
    await dialog.waitFor({ state: 'visible', timeout: 4000 });
    return dialog;
  } catch {
    // clicked but nothing happened (event landed on a covering overlay)
  }

  await page.evaluate((name) => {
    const el = document.querySelector(`[data-modal-open="${name}"]`);
    if (el) el.click();
  }, modalName);
  await dialog.waitFor({ state: 'visible', timeout: 10000 });
  return dialog;
}

// Close a modal via its [data-modal-close] button and wait until hidden.
export async function closeModal(page, modalName) {
  const dialog = page.locator(`#${modalName}`).first();
  const close = dialog.locator('[data-modal-close]').first();
  if (await close.count()) {
    await close.click({ timeout: 5000 });
  }
  await dialog.waitFor({ state: 'hidden', timeout: 8000 });
}

export async function modalIsOpen(page, modalName) {
  return page.locator(`#${modalName}`).first().isVisible();
}

// Switch the site theme through the navbar theme switcher; waits for
// <html data-theme="..."> to match.
export async function switchTheme(page, theme) {
  await page.locator('[data-theme-pref]').first().click({ timeout: 8000 });
  const item = page.locator(`[data-theme-set="${theme}"]:visible`).first();
  await item.waitFor({ state: 'visible', timeout: 8000 });
  await item.click();
  await page.waitForFunction(
    (t) => document.documentElement.getAttribute('data-theme') === t,
    theme,
    { timeout: 10000 },
  );
}

export async function currentTheme(page) {
  return page.evaluate(() => document.documentElement.getAttribute('data-theme'));
}

// Open the mobile navigation on a narrow viewport. The default theme uses a
// hybrid mobile nav: a bottom tabbar whose "more" item opens the tabbar-more
// dialog with the full menu. Returns the opened dialog.
export async function openMobileMenu(page) {
  return openModal(page, 'tabbar-more');
}

// Assert the main template chrome is present (navbar + footer + content).
export async function expectMainTemplate(page) {
  await page.waitForSelector('.navbar', { timeout: 20000 });
  await page.waitForSelector('footer:not(.legacy-modal__footer):not(.global-search__footer)', { timeout: 20000 });
  await page.waitForSelector('#main, main', { timeout: 20000 });
}

// Navigate to a public page and make sure no error/exception markers leak.
export async function openPublicPage(page, path) {
  await gotoPage(page, path);
  const content = await page.content();
  if (content.includes('ViewException') || content.includes('ParseError')
      || content.includes('flute-admin-error')) {
    throw new Error(`page ${path} rendered with an error marker`);
  }
  return content;
}
