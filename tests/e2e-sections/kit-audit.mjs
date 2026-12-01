// Audits every UI-kit component page (console errors, overflow, unresolved icons, empty stages, identical variants). Run: node tests/e2e-sections/kit-audit.mjs
import { chromium } from 'playwright';

const BASE = process.env.BASE || 'http://localhost:8080';
const ALIASES = [
  'button','button-group','toggle-button','toggle-button-group','close-button',
  'fields.input','textfield','search-field','fields.textarea','number-field','input-group',
  'fields.otp-input','fields.select','autocomplete','combo-box','fields.checkbox','checkbox-group',
  'radio-group','fields.toggle','slider','forms.field','fieldset','forms.label','description','field-error',
  'alert','avatar','badge','chip','dropdown','kbd','listbox','popover','skeleton','spinner','table','tag-group','toast','tooltip','typography',
  'accordion','alert-dialog','card','disclosure','drawer','modal','separator','surface','tabs','toolbar',
  'breadcrumbs','link','pagination',
  'calendar','range-calendar','date-picker','date-range-picker','date-field','time-field',
  'color-area','color-field','color-picker','color-slider','color-swatch','color-swatch-picker',
];

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1280, height: 1000 }, colorScheme: 'dark' });
const page = await ctx.newPage();
await page.route('**/*', (r) => { const u = r.request().url(); if (/pricing|meet|notification|_debugbar|favicon/i.test(u)) return r.abort(); return r.continue(); });

const report = [];
for (const alias of ALIASES) {
  const errors = [];
  const onErr = (e) => errors.push(String(e).slice(0, 140));
  // Ignore asset 404s (fonts/favicon/prefetch) — they fire on every themed page and drown real errors.
  const onConsole = (m) => { if (m.type() === 'error' && !/Failed to load resource|404/.test(m.text())) errors.push('console: ' + m.text().slice(0, 140)); };
  page.on('pageerror', onErr); page.on('console', onConsole);
  let issues = [];
  try {
    const resp = await page.goto(`${BASE}/_dev/ui-kit/c/${alias}`, { waitUntil: 'domcontentloaded', timeout: 40000 });
    if (resp && resp.status() !== 200) issues.push(`HTTP ${resp.status()}`);
    await page.waitForTimeout(1400); // let icon geometry + JS init settle
    const found = await page.evaluate(() => {
      const out = [];
      if (document.documentElement.scrollWidth > window.innerWidth + 2) out.push('h-overflow');
      // unresolved icons: <svg> that declares a `path=` source attr but drew no geometry
      const broken = [...document.querySelectorAll('svg[path]')].filter((s) => !s.querySelector('path,polyline,circle,rect,line,polygon,use')).length;
      if (broken) out.push(`icons-unresolved:${broken}`);
      const empties = [...document.querySelectorAll('.cd-example__stage')].filter((st) => st.textContent.trim() === '' && !st.querySelector('svg,input,button,img,canvas,[class]')).length;
      if (empties) out.push(`empty-stages:${empties}`);
      // primary vs secondary sameness: pair stages by preceding title text
      const secs = [...document.querySelectorAll('.cd-example')];
      const byTitle = {};
      secs.forEach((s) => { const t = (s.querySelector('.cd-example__title')?.textContent || '').toLowerCase(); byTitle[t] = s.querySelector('.cd-example__stage'); });
      const sig = (el) => { if (!el) return null; const c = getComputedStyle(el); return [c.backgroundColor, c.borderColor, c.borderWidth, c.color, c.boxShadow].join('|'); };
      const findCtl = (st) => st && (st.querySelector('.input-group,.text-field,.button,.textfield,.select,.chip,.badge,.card,.alert,.tabs') || st.firstElementChild);
      for (const [pk, sk] of [['primary','secondary'],['primary variant','secondary variant']]) {
        const ps = byTitle[pk], ss = byTitle[sk];
        if (ps && ss) { const a = sig(findCtl(ps)), b = sig(findCtl(ss)); if (a && a === b) out.push('variant-identical:primary=secondary'); }
      }
      return out;
    });
    issues = issues.concat(found);
    // Pixel diff: if a "primary" and a "secondary" example stage screenshot identically,
    // the variant is a visual no-op (class applied but tokens make it indistinguishable).
    const stages = await page.$$('.cd-example');
    const shots = {};
    for (const st of stages) {
      const title = (await st.evaluate((e) => (e.querySelector('.cd-example__title')?.textContent || '').toLowerCase().trim())) || '';
      const key = title.includes('primary') ? 'primary' : title.includes('secondary') ? 'secondary' : null;
      if (key && !shots[key]) { const stage = await st.$('.cd-example__stage'); if (stage) shots[key] = await stage.screenshot(); }
    }
    if (shots.primary && shots.secondary && shots.primary.equals(shots.secondary)) issues.push('variant-identical:primary==secondary(pixel)');
  } catch (e) { issues.push('LOAD:' + e.name); }
  page.off('pageerror', onErr); page.off('console', onConsole);
  if (errors.length) issues.push(...errors.slice(0, 3).map((e) => 'ERR ' + e));
  if (issues.length) report.push({ alias, issues });
}
await browser.close();

console.log(JSON.stringify(report, null, 1));
console.log(`\n${report.length}/${ALIASES.length} pages with issues`);
