// Module admin pages are tested in their module, not here.
import { expect, test } from '@playwright/test';
import { BASE, shot } from '../../helpers/index.mjs';

// Dynamic routes ({player}, {id}, {dialog}) need parameters and are not nav links.
const CORE_PATHS = new Set([
  '/admin', '/admin/about-system', '/admin/ai', '/admin/oauth-clients',
  '/admin/webhooks', '/admin/api-keys', '/admin/avatar-frames', '/admin/backups',
  '/admin/cosmetic-packs', '/admin/currency', '/admin/diagnostics/errors',
  '/admin/audit', '/admin/journal', '/admin/logs', '/admin/main-settings',
  '/admin/marketplace', '/admin/modules', '/admin/notification-templates',
  '/admin/pages', '/admin/payment/gateways', '/admin/players', '/admin/redirects',
  '/admin/roles', '/admin/servers', '/admin/servers/groups',
  '/admin/servers/import', '/admin/servers/panels', '/admin/socials',
  '/admin/structure', '/admin/themes', '/admin/update', '/admin/users',
]);

function pathOf(href) {
  return href.includes('://') ? new URL(href).pathname : href;
}

async function collectNav(page) {
  await page.goto(BASE + '/admin', { waitUntil: 'domcontentloaded', timeout: 120000 });
  await page.waitForTimeout(1500);
  let links = await page.$$eval(
    'a.flute-shell__menu-item[href]',
    (els) => els.map((e) => e.getAttribute('href')),
  );
  const modules = page.locator('[data-nav-to="modules"]').first();
  if (await modules.isVisible()) {
    await modules.click({ timeout: 10000 });
    await page.waitForTimeout(500);
    links = links.concat(await page.$$eval(
      'a.flute-shell__menu-item[href]',
      (els) => els.map((e) => e.getAttribute('href')),
    ));
  }
  return [...new Set(links.filter(Boolean))];
}

test('every core admin page renders', async ({ page }) => {
  test.setTimeout(600_000); // 23 slow admin pages on the dev server
  const hrefs = await collectNav(page);
  expect(hrefs.length).toBeGreaterThanOrEqual(20);

  const core = hrefs.filter((h) => CORE_PATHS.has(pathOf(h)));
  const moduleHrefs = hrefs.filter((h) => !CORE_PATHS.has(pathOf(h)));
  console.log(`nav links: ${hrefs.length} total, ${core.length} core, ` +
    `${moduleHrefs.length} module (covered by module-local PHPUnit tests)`);

  const failures = [];
  for (const href of core) {
    let ok = false;
    for (let i = 0; i < 3; i += 1) {
      try {
        await page.goto(BASE + href, { waitUntil: 'domcontentloaded', timeout: 120000 });
        await page.waitForTimeout(1200);
        ok = true;
        break;
      } catch {
        await page.waitForTimeout(2000);
      }
    }
    let content = await page.content();
    let bad = !ok || content.includes('flute-admin-error') ||
      (await page.locator('#screen-container').count()) === 0;
    if (bad) {
      // transient server slowness under load: retry once before failing
      try {
        await page.goto(BASE + href, { waitUntil: 'domcontentloaded', timeout: 120000 });
        await page.waitForTimeout(2500);
        content = await page.content();
        bad = content.includes('flute-admin-error') ||
          (await page.locator('#screen-container').count()) === 0;
      } catch {
        bad = true;
      }
    }
    if (bad) {
      failures.push(href);
      await shot(page, 'nav_bad_' + pathOf(href).replaceAll('/', '_').slice(0, 40) + '.png');
    }
  }

  expect(failures, `core pages failing to render: ${failures.join(', ')}`).toEqual([]);
});
