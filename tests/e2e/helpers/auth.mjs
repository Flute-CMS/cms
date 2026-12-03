import { BASE, ADMIN_LOGIN, ADMIN_PASSWORD, gotoPage } from './base.mjs';

// Removes dev-toolbar and banners by DOM: clicking toolbar links would navigate to the profiler.
export async function dismissPopups(page) {
  await page.evaluate(() => {
    const sels = [
      '.welcome-popup', '[data-cookie-consent]', '.cookie-consent',
      '[class*="promo"]', '[class*="announcement"]',
      '.notice-region', '[data-notice-region]',
      'flute-devbar', '.sf-toolbar', '.sf-toolbarreset', '[id^="sfToolbar"]',
    ];
    for (const sel of sels) {
      document.querySelectorAll(sel).forEach((el) => el.remove());
    }
  });

  const selectors = [
    '.welcome-popup [data-modal-close]',
    '.welcome-popup__close',
    '.modal[open] [data-modal-close]',
    'dialog[open] [data-modal-close]',
    'button:has-text("Буду знать!")',
  ];
  for (const sel of selectors) {
    try {
      const el = page.locator(sel).first();
      if ((await el.count()) && (await el.isVisible())) {
        await el.click({ timeout: 2500 });
        await page.waitForTimeout(350);
      }
    } catch {
    }
  }
  await page.waitForTimeout(300);
}

export async function clickLogin(page) {
  try {
    await page.locator('[data-modal-open="auth-modal"]').first().click({ force: true, timeout: 5000 });
    return;
  } catch {
  }
  await page.evaluate(() => {
    const el = document.querySelector('[data-modal-open="auth-modal"]');
    if (el) el.click();
  });
}

// Dismiss popups and open the login modal; returns the form locator.
export async function openLoginForm(page) {
  for (let i = 0; i < 3; i += 1) {
    await dismissPopups(page);
    await clickLogin(page);
    try {
      const form = page.locator('form[data-wire-surface="auth.login"]').first();
      await form.waitFor({ state: 'visible', timeout: 8000 });
      return form;
    } catch {
      await page.waitForTimeout(600);
    }
  }
  throw new Error('login modal did not open');
}

export async function shellUp(page) {
  try {
    await page.goto(BASE + '/admin', { waitUntil: 'domcontentloaded', timeout: 40000 });
    await page.locator('.flute-shell').first().waitFor({ state: 'visible', timeout: 20000 });
    return true;
  } catch {
    return false;
  }
}

// Log in via the real modal form; returns true when the admin shell is up.
export async function login(page, { login: name = ADMIN_LOGIN, password = ADMIN_PASSWORD } = {}) {
  await gotoPage(page, '/', { timeout: 40000 });
  await page.waitForTimeout(1200);
  await dismissPopups(page);
  try {
    await page.locator('[data-modal-open="auth-modal"]').first().waitFor({ state: 'visible', timeout: 3000 });
  } catch {
    return shellUp(page);
  }
  for (let i = 0; i < 4; i += 1) {
    try {
      const form = await openLoginForm(page);
      await form.locator('input[name="loginOrEmail"]').fill(name);
      await form.locator('input[name="password"]').fill(password);
      await form.locator('button[type="submit"]').first().click();
      await page.waitForTimeout(4000);
      if (await shellUp(page)) return true;
    } catch {
    }
  }
  return false;
}

// Authenticate an APIRequestContext through the wire endpoint (no browser).
// The resulting cookies can be persisted with ctx.storageState({ path }).
export async function wireLogin(request, { login = ADMIN_LOGIN, password = ADMIN_PASSWORD } = {}) {
  const loginPage = await request.get('/login', { headers: { 'HX-Request': 'true' } });
  const body = await loginPage.text();
  const token = body.match(/name="_csrf_token" value="([^"]+)"/);
  if (!token) throw new Error('login form CSRF token not found');

  const wire = await request.post('/wire?_surface=auth.login&_action=login', {
    headers: { 'X-Requested-With': 'XMLHttpRequest', 'HX-Request': 'true' },
    form: {
      _csrf_token: token[1],
      _surface: 'auth.login',
      _action: 'login',
      loginOrEmail: login,
      password,
      rememberMe: '1',
    },
  });
  if (wire.status() !== 200) {
    throw new Error(`wire login failed: HTTP ${wire.status()}`);
  }
}
