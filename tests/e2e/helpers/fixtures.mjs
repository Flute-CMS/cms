import { spawnSync } from 'node:child_process';
import path from 'node:path';

import { BASE } from './base.mjs';
import { openLoginForm } from './auth.mjs';
import { ROOT, E2E_DIR } from './server.mjs';

// Runs tests/e2e/fixtures.php against the dev DB (DB_* come from the environment).
export function fixture(...args) {
  const r = spawnSync('php', [path.join(E2E_DIR, 'fixtures.php'), ...args.map(String)], {
    cwd: ROOT, encoding: 'utf8', env: process.env,
  });
  if (r.status !== 0) throw new Error(`fixtures.php ${args[0]} failed: ${r.stderr || r.stdout}`);
  return JSON.parse(r.stdout.trim().split('\n').pop());
}

export const sql = (query, ...params) => fixture('sql', query, ...params);

// Server-side truth about the browser's session: a guest gets 401 here, a signed-in user a redirect to the profile.
export async function isSignedIn(page) {
  const r = await page.request.get('/profile/settings', { maxRedirects: 0 });
  if (r.status() === 401) return false;
  if (r.status() >= 300 && r.status() < 400) return true;
  throw new Error(`/profile/settings answered ${r.status()}`);
}

// Resolves with the accepted (HTTP 200) answer of a wire action; a stale-CSRF 403 is replayed by the client.
export function wireAccepted(page, surface, action) {
  return page.waitForResponse((r) => r.request().method() === 'POST'
    && r.url().includes(`_surface=${surface}`) && r.url().includes(`_action=${action}`)
    && r.status() === 200, { timeout: 30000 });
}

// One sign-in attempt through the real login modal; resolves once the server has answered it.
export async function modalLogin(page, login, password) {
  await page.goto(BASE + '/', { waitUntil: 'load', timeout: 40000 });
  const form = await openLoginForm(page);
  await form.locator('input[name="_csrf_token"]').waitFor({ state: 'attached', timeout: 10000 });
  // The modal's form can be swapped in again right after it opens; refill until both values hold.
  const name = form.locator('input[name="loginOrEmail"]');
  const pass = form.locator('input[name="password"]');
  for (let i = 0; i < 3; i += 1) {
    await name.fill(login);
    await pass.fill(password);
    await page.waitForTimeout(300);
    if ((await name.inputValue()) === login && (await pass.inputValue()) === password) break;
  }
  const accepted = wireAccepted(page, 'auth.login', 'login');
  await form.locator('button[type="submit"]').first().click();
  await accepted;
}
