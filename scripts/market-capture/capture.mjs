#!/usr/bin/env node
// Shoots a module's or theme's catalog media on the market stand from app/Modules/<Name>/market/capture.json (or
// app/Themes/<key>/market/) and checks market.json the way the platform will.
// Usage: node scripts/market-capture/capture.mjs <Module|theme> [--only=a,b] [--fresh] [--check]
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../../tests/e2e/node_modules/playwright/index.mjs';
import { ADMIN_PASSWORD } from '../../tests/e2e/helpers/base.mjs';
import { wireLogin } from '../../tests/e2e/helpers/auth.mjs';
import { checkMarket } from './check.mjs';
import { writeClip, writeWebp } from './media.mjs';

const WIDTH = 1440;
const HEIGHT = 900;
const DPR = 2;
const RATIO = 16 / 10;
// Letters bound the words, not \b: an underscore is a word character, so e2e_admin or builder_test would slip by.
const LEAK = /(?<![a-z])(phpunit|e2e|demo_\d+|tester|test|qa)(?![a-z])/i;
// Real projects the dev data borrowed names from, and addresses that only make sense on the author's machine.
const FOREIGN = /crazypub|cybershoke|nixware|funtime|mineland|cubecraft|Эпоха 00|localhost|127\.0\.0\.1|192\.168\./i;
// stand.sql renames the e2e admin, whose login would show in admin lists.
const ADMIN_LOGIN = 'artyom';

const here = dirname(fileURLToPath(import.meta.url));
const args = process.argv.slice(2);
const moduleName = args.find((a) => !a.startsWith('--'));
const only = args.find((a) => a.startsWith('--only='))?.slice(7).split(',');
if (!moduleName) {
  console.error('usage: node scripts/market-capture/capture.mjs <Module|theme> [--only=a,b] [--fresh] [--check]');
  process.exit(2);
}
const root = resolve(here, '../..');
const dir = join(root, existsSync(join(root, 'app/Modules', moduleName)) ? 'app/Modules' : 'app/Themes', moduleName, 'market');

const BARS = ['flute-devbar', '.sf-toolbar', '.chat-float', '[data-cookie-consent]', '.studio-launcher'];

// Runs before the page's own scripts: the docked chat starts folded, so the page keeps its full width.
const INIT = ({ cursor, hide }) => {
  try {
    localStorage.setItem('chat:float', JSON.stringify({ open: false }));
  } catch {
    // blocked storage leaves the chat docked
  }
  const style = `html{scrollbar-width:none}::-webkit-scrollbar{display:none}
    ${hide.join(',')}{display:none!important}
    #capture-cursor{position:fixed;left:0;top:0;width:22px;height:22px;margin:-11px 0 0 -11px;border-radius:50%;
    background:rgba(17,17,17,.42);border:2px solid #fff;box-shadow:0 1px 6px rgba(0,0,0,.35);pointer-events:none;
    z-index:2147483647;opacity:0;transition:transform .12s ease-out,opacity .2s}
    #capture-cursor.down{transform:scale(.72)}`;
  // Pages that print the site's own address (links, setup snippets) show a made-up domain instead of the stand's.
  const swap = (value) => value.replaceAll(location.origin, 'https://northside.example').replaceAll(location.host, 'northside.example');
  const mask = (node) => {
    for (const field of [node, ...(node.querySelectorAll?.('input, textarea') ?? [])]) {
      if (field.matches?.('input, textarea') && field.value.includes(location.host)) field.value = swap(field.value);
    }
    const walk = document.createTreeWalker(node, NodeFilter.SHOW_TEXT);
    for (let text = node.nodeType === 3 ? node : walk.nextNode(); text; text = walk.nextNode()) {
      if (text.nodeValue.includes(location.host) && !text.parentElement?.closest('script,style')) {
        text.nodeValue = swap(text.nodeValue);
      }
    }
  };
  new MutationObserver((changes) => changes.forEach((change) => {
    if (change.type === 'characterData') mask(change.target);
    change.addedNodes.forEach(mask);
  })).observe(document, { subtree: true, childList: true, characterData: true });
  addEventListener('DOMContentLoaded', () => {
    document.head.append(Object.assign(document.createElement('style'), { textContent: style }));
    if (!cursor) return;
    const dot = Object.assign(document.createElement('div'), { id: 'capture-cursor' });
    document.body.append(dot);
    addEventListener('mousemove', (e) => {
      dot.style.left = `${e.clientX}px`;
      dot.style.top = `${e.clientY}px`;
      dot.style.opacity = '1';
    }, true);
    addEventListener('mousedown', () => dot.classList.add('down'), true);
    addEventListener('mouseup', () => dot.classList.remove('down'), true);
  });
};

async function settle(page) {
  await page.waitForLoadState('load');
  await page.evaluate(() => document.fonts.ready);
  await page.waitForTimeout(700);
}

// A smooth, eased pointer path, so the clip reads as a person using the page.
async function glide(page, mouse, x, y) {
  const [fromX, fromY] = [mouse.x, mouse.y];
  const start = Date.now();
  const duration = 480;
  for (let t = 0; t < 1; ) {
    t = Math.min((Date.now() - start) / duration, 1);
    const k = t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2;
    await page.mouse.move(fromX + (x - fromX) * k, fromY + (y - fromY) * k);
  }
  Object.assign(mouse, { x, y });
}

async function pointAt(page, mouse, selector) {
  const target = page.locator(selector).first();
  let box = await target.boundingBox();
  // Scrolling waits for the element to hold still, which a falling or swaying one never does.
  if (!box || box.y < 0 || box.y + box.height > HEIGHT) {
    await target.scrollIntoViewIfNeeded();
    box = await target.boundingBox();
  }
  if (!box) throw new Error(`${selector} is not on screen`);
  await glide(page, mouse, box.x + box.width / 2, box.y + box.height / 2);

  return target;
}

async function steps(page, list, mouse) {
  for (const step of list ?? []) {
    try {
      await act(page, step, mouse);
    } catch (error) {
      throw new Error(`step ${JSON.stringify(step)}: ${error.message.split('\n')[0]}`);
    }
  }
}

async function act(page, step, mouse) {
  if ('goto' in step) {
    await page.goto(step.goto, { waitUntil: 'load' });
    await settle(page);
  } else if ('click' in step) {
    if (!mouse) return page.locator(step.click).first().click();
    const target = await pointAt(page, mouse, step.click);
    await page.waitForTimeout(140);
    // A moving target has left the point the glide aimed at.
    const box = await target.boundingBox();
    if (box) await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await page.waitForTimeout(80);
    await page.mouse.up();
  } else if ('clickAll' in step) {
    // Resets state a previous run left behind, such as lines in a cart.
    for (let i = 0; i < 30 && (await page.locator(step.clickAll).count()) > 0; i += 1) {
      await page.locator(step.clickAll).first().click();
      await page.waitForTimeout(700);
    }
  } else if ('hover' in step) {
    if (!mouse) return page.locator(step.hover).first().hover();
    await pointAt(page, mouse, step.hover);
  } else if ('fill' in step) {
    const field = mouse ? await pointAt(page, mouse, step.fill) : page.locator(step.fill).first();
    await field.click();
    // Typing replaces what the field held, as a person selects it first.
    await field.press('ControlOrMeta+a');
    await field.pressSequentially(step.value, { delay: mouse ? 75 : 0 });
    // Letters outside the US layout are typed as text input, with no keyup for a field that searches on it.
    await field.dispatchEvent('keyup');
  } else if ('press' in step) {
    await page.keyboard.press(step.press);
  } else if ('scroll' in step) {
    const block = step.block ?? 'center';
    if (typeof step.scroll === 'number') {
      await page.evaluate((top) => scrollBy({ top, behavior: 'smooth' }), step.scroll);
    } else {
      await page.locator(step.scroll).first().evaluate((el, b) => el.scrollIntoView({ behavior: 'smooth', block: b }), block);
    }
    await page.waitForTimeout(900);
  } else if ('wait' in step) {
    if (typeof step.wait === 'number') return page.waitForTimeout(step.wait);
    await page.locator(step.wait).first().waitFor({ state: 'visible' });
  } else {
    throw new Error(`unknown step ${JSON.stringify(step)}`);
  }
}

// The frame on the page is 16:10: a selector's box is padded and grown to that ratio, then held inside the viewport.
async function cropOf(page, clip) {
  let box = { x: 0, y: 0, width: WIDTH, height: HEIGHT };
  if (Array.isArray(clip)) {
    box = { x: clip[0], y: clip[1], width: clip[2], height: clip[3] };
  } else if (typeof clip === 'string') {
    const el = await page.locator(clip).first().boundingBox();
    if (!el) throw new Error(`clip ${clip} is not on screen`);
    box = { x: el.x - 32, y: el.y - 32, width: el.width + 64, height: el.height + 64 };
  }
  let width = Math.max(box.width, box.height * RATIO);
  width = Math.min(width, WIDTH, HEIGHT * RATIO);
  const height = width / RATIO;
  const x = Math.min(Math.max(box.x + box.width / 2 - width / 2, 0), WIDTH - width);
  const y = Math.min(Math.max(box.y + box.height / 2 - height / 2, 0), HEIGHT - height);

  return { x: x / WIDTH, y: y / HEIGHT, width: width / WIDTH, height: height / HEIGHT };
}

async function guard(page, name) {
  // Field values are not in innerText but show on screen all the same.
  const text = await page.evaluate(() => [document.body.innerText, ...[...document.querySelectorAll('input, textarea')]
    .filter((field) => field.checkVisibility())
    .map((field) => field.value)].join('\n'));
  const leak = text.match(LEAK) ?? text.match(FOREIGN);
  if (leak) throw new Error(`${name}: the page shows "${leak[0]}", scrub the stand data before shooting`);
}

async function record(page, run) {
  const cdp = await page.context().newCDPSession(page);
  const frames = [];
  cdp.on('Page.screencastFrame', ({ data, metadata, sessionId }) => {
    frames.push({ data: Buffer.from(data, 'base64'), t: metadata.timestamp });
    cdp.send('Page.screencastFrameAck', { sessionId }).catch(() => {});
  });
  await cdp.send('Page.startScreencast', { format: 'jpeg', quality: 92, maxWidth: WIDTH * DPR, maxHeight: HEIGHT * DPR });
  // Nudge a repaint so the clip opens on the starting frame instead of the first change.
  await page.evaluate(() => document.body.style.setProperty('outline', '0 solid transparent'));
  await run();
  const end = Date.now() / 1000;
  await cdp.send('Page.stopScreencast');
  await cdp.detach();
  if (frames.length === 0) throw new Error('the screencast caught no frames');

  return { frames, end: Math.max(end, frames.at(-1).t) };
}

async function shoot(browser, base, plan, shot) {
  const context = await browser.newContext({
    baseURL: base,
    viewport: { width: WIDTH, height: HEIGHT },
    deviceScaleFactor: DPR,
    colorScheme: plan.theme,
    locale: 'ru-RU',
  });
  try {
    await context.addCookies([
      { name: 'theme', value: plan.theme, url: base },
      { name: 'flute_consent', value: `necessary.${'0'.repeat(32)}`, url: base },
    ]);
    // A browser that never answered a permission prompt shows a site's "blocked" notice instead of its controls.
    if (shot.permissions) await context.grantPermissions(shot.permissions, { origin: base });
    // The headless shell answers "denied" for notifications whatever was granted.
    if (shot.permissions?.includes('notifications')) {
      await context.addInitScript(() => Object.defineProperty(Notification, 'permission', { get: () => 'granted' }));
    }
    await context.addInitScript(INIT, {
      cursor: Boolean(shot.video),
      hide: [...BARS.filter((bar) => !(shot.show ?? []).includes(bar)), ...(plan.hide ?? []), ...(shot.hide ?? [])],
    });
    const as = shot.as ?? 'guest';
    if (as !== 'guest') {
      await wireLogin(context.request, { login: as === 'admin' ? ADMIN_LOGIN : as, password: ADMIN_PASSWORD });
    }
    const page = await context.newPage();
    await page.goto(shot.url, { waitUntil: 'load' });
    await settle(page);
    await steps(page, shot.prepare, null);

    const out = join(dir, shot.name);
    if (!shot.video) {
      await steps(page, shot.steps, null);
      await settle(page);
      await guard(page, shot.name);
      const png = join(tmpdir(), `market-${shot.name}-${process.pid}.png`);
      await page.screenshot({ path: png });
      try {
        writeWebp(png, `${out}.webp`, await cropOf(page, shot.clip));
      } finally {
        rmSync(png, { force: true });
      }

      return `${shot.name}.webp`;
    }

    const crop = await cropOf(page, shot.clip);
    const mouse = { x: WIDTH * 0.62, y: HEIGHT * 0.58 };
    await page.mouse.move(mouse.x, mouse.y);
    const { frames, end } = await record(page, async () => {
      await page.waitForTimeout(shot.lead ?? 500);
      await steps(page, shot.steps, mouse);
      await page.waitForTimeout(shot.hold ?? 1000);
    });
    await guard(page, shot.name);
    const seconds = writeClip(frames, end, out, crop);

    return `${shot.name}.mp4 + .webm + -poster.webp, ${seconds.toFixed(1)} s`;
  } finally {
    await context.close();
  }
}

if (!args.includes('--check')) {
  const plan = JSON.parse(readFileSync(join(dir, 'capture.json'), 'utf8'));
  const standArgs = [...(args.includes('--fresh') ? ['--fresh'] : []), dir];
  const base = execFileSync(join(here, 'stand.sh'), standArgs, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] })
    .trim().split('\n').at(-1);
  // Without the flag the screencast sends frames at one pixel per CSS pixel, whatever the context's scale.
  const browser = await chromium.launch({ args: [`--force-device-scale-factor=${DPR}`] });
  try {
    for (const shot of plan.shots.filter((s) => !only || only.includes(s.name))) {
      console.log(`${shot.name}: ${await shoot(browser, base, plan, shot)}`);
    }
  } finally {
    await browser.close();
  }
}

const problems = checkMarket(dir);
for (const problem of problems) console.error(`market: ${problem}`);
console.log(problems.length ? `${moduleName}: market/ would be refused` : `${moduleName}: market/ passes`);
process.exit(problems.length ? 1 : 0);
