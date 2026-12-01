export const BASE = process.env.FLUTE_URL || 'http://localhost:8088';
export const ADMIN_LOGIN = 'e2e_admin';
export const ADMIN_PASSWORD = 'E2ePass!2026';

const CHARS = 'abcdefghijklmnopqrstuvwxyz0123456789';

// Random lowercase+digit id for test records (kept short and unique).
export function rid(n = 6) {
  let out = '';
  for (let i = 0; i < n; i += 1) {
    out += CHARS[Math.floor(Math.random() * CHARS.length)];
  }
  return out;
}

// Full-page screenshot into tests/e2e/screenshots/.
export async function shot(page, name) {
  await page.screenshot({ path: `screenshots/${name}`, fullPage: true });
}

// Path part of a nav href (handles absolute and relative hrefs).
export function pathOf(href) {
  return href.includes('://') ? new URL(href).pathname : href;
}

// Navigate to a site path with the suite's standard relaxed settings.
export async function gotoPage(page, path, { waitUntil = 'domcontentloaded', timeout = 60000 } = {}) {
  await page.goto(BASE + path, { waitUntil, timeout });
  return page;
}
