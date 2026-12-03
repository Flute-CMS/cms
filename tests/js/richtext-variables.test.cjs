// @ts-check
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('./playwright.cjs');

const root = path.resolve(__dirname, '../..');
const rt = 'app/Core/Modules/Admin/Resources/assets/js/richtext/';
const scripts = [
  'public/assets/js/libs/tiptap-editor.js',
  ...['icons', 'extensions', 'upload', 'toolbar-presets', 'toolbar-menus', 'toolbar', 'modals', 'bubble-position', 'bubble-menu', 'table-menus', 'table-controls', 'variables-menu', 'variables', 'buttons', 'markdown', 'main-fields', 'main-events', 'main'].map((f) => rt + f + '.js'),
];
const vars = [
  { name: 'site_name', label: 'Site name', sample: 'Flute' },
  { name: 'site_url', label: 'Site address', sample: 'https://flute.test' },
  { name: 'company', label: 'Company' },
  { name: 'contact_email', label: 'Contact e-mail' },
];
const templates = ['en', 'ru'].flatMap((loc) =>
  ['terms', 'privacy', 'offer', 'rules'].map((doc) => ({
    id: loc + '-' + doc,
    text: fs.readFileSync(path.join(root, 'app/Core/Legal/Resources/templates', loc, doc + '.md'), 'utf8'),
  })),
);

(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(20000);
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await page.setContent('<form id="f"></form>');
    for (const s of scripts) await page.addScriptTag({ path: path.join(root, s) });

    const mk = (tag, attrs, value) =>
      page.evaluate(
        ({ tag, attrs, value }) => {
          const el = document.createElement(tag);
          Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
          el.value = value;
          document.getElementById('f').appendChild(el);
          window.fluteRichTextEditor.initialize(el);
          return el.id;
        },
        { tag, attrs, value },
      );
    const md = { 'data-editor': 'richtext', 'data-format': 'markdown', 'data-variables': JSON.stringify(vars) };

    for (const t of templates) {
      const id = await mk('textarea', { ...md, id: 'md-' + t.id }, t.text);
      const out = await page.evaluate((id) => {
        const inst = window.fluteRichTextEditor.instances[id];
        return window.FluteRichText.Markdown.serialize(inst.editor.getJSON(), (n) => '{' + n + '}');
      }, id);
      assert.equal(out, t.text, t.id + ' round-trips unchanged');
      // Untouched field keeps its stored bytes.
      assert.equal(await page.$eval('#' + id, (el) => el.value), t.text);
    }
    const chips = await page.$$eval('#md-en-terms ~ * .rt-var, .tiptap-editor .rt-var', (els) => els.length);
    assert.ok(chips > 0, 'placeholders load as chips');

    const rich = [
      '# Title',
      '',
      'Some **bold**, *italic*, ~~gone~~, `code` and a [link](https://x.test "T") for {site_name}.',
      '',
      '1. one',
      '2. two',
      '   - nested',
      '',
      '> quoted',
      '',
      '| a | b |',
      '| --- | --- |',
      '| 1 | {company} |',
      '',
      '---',
      '',
      '\\- not a list, 3. mid-line, a\\_b',
      '',
      '3\\. not ordered',
      '',
    ].join('\n');
    const richId = await mk('textarea', { ...md, id: 'md-rich' }, rich);
    const richOut = await page.evaluate((id) => {
      const inst = window.fluteRichTextEditor.instances[id];
      return window.FluteRichText.Markdown.serialize(inst.editor.getJSON(), (n) => '{' + n + '}');
    }, richId);
    assert.equal(richOut, rich);

    const edId = await mk('textarea', { ...md, id: 'md-type' }, 'Hello\n');
    const pm = page.locator('#md-type').locator('xpath=preceding-sibling::div[1]').locator('.ProseMirror');
    await pm.click();
    await page.evaluate((id) => window.fluteRichTextEditor.instances[id].editor.commands.focus('end'), edId);
    await page.waitForTimeout(50);
    await page.keyboard.type(' {site');
    await page.locator('.rt-vars:not([hidden]) .rt-vars__item.is-active').waitFor();
    assert.equal(await page.locator('.rt-vars .rt-vars__item').count(), 2, 'filtered to site_name/site_url');
    await page.keyboard.press('Enter');
    assert.equal(await page.$eval('#' + edId, (el) => el.value), 'Hello {site_name}\n');

    await page.keyboard.type(' {nope}');
    assert.equal(await pm.locator('.rt-var.is-unknown').count(), 1);
    assert.equal(await page.$eval('#' + edId, (el) => el.value), 'Hello {site_name} {nope}\n');

    const inId = await mk('input', { 'data-editor': 'richtext', 'data-format': 'text', 'data-variables': JSON.stringify(vars), id: 'subj' }, 'Welcome to {site_name}!');
    assert.equal(await page.locator('.rt-plain .rt-var').count(), 1);
    await page.locator('.rt-plain .ProseMirror').click();
    await page.evaluate((id) => window.fluteRichTextEditor.instances[id].editor.commands.focus('end'), inId);
    await page.waitForTimeout(50);
    await page.keyboard.press('Enter');
    await page.keyboard.type(' ok');
    assert.equal(await page.$eval('#' + inId, (el) => el.value), 'Welcome to {site_name}! ok', 'Enter does not break a single line');

    const htmlId = await mk('textarea', { 'data-editor': 'richtext', 'data-variables': JSON.stringify(vars), id: 'html' }, '<p>Hi {site_name}</p><p>{{button:Open|{url}}}</p>');
    assert.equal(await page.$eval('#' + htmlId, (el) => el.value), '<p>Hi {site_name}</p><p>{{button:Open|{url}}}</p>');

    const btnVars = JSON.stringify([...vars, { name: 'url', label: 'Link' }]);
    const stored = '<p>Hi {site_name}</p><p>{{button:Reset &amp; go|{url}}}</p>';
    const btnId = await mk('textarea', { 'data-editor': 'richtext', 'data-toolbar': 'compact', 'data-buttons': 'email', 'data-variables': btnVars, id: 'mail' }, stored);
    assert.equal(await page.locator('.tiptap-editor--compact .rt-btn').count(), 1, 'button loads as a chip');
    assert.equal(await page.$eval('#' + btnId, (el) => el.value), stored, 'untouched body saves back identical');
    await page.locator('.tiptap-editor--compact .rt-btn').click();
    await page.locator('.rt-btn-pop:not([hidden]) input[name="rt-button-label"]').fill('Open');
    await page.locator('.rt-btn-pop input[name="rt-button-url"]').fill('{site_url}/profile');
    await page.keyboard.press('Enter');
    assert.equal(await page.$eval('#' + btnId, (el) => el.value), '<p>Hi {site_name}</p><p>{{button:Open|{site_url}/profile}}</p>');
    await page.evaluate((id) => {
      const ed = window.fluteRichTextEditor.instances[id].editor;
      ed.commands.insertContentAt(ed.state.doc.content.size, { type: 'paragraph' });
      ed.commands.focus('end');
    }, btnId);
    await page.waitForTimeout(50);
    await page.keyboard.type('{{button:Go|{url}}}');
    assert.equal(await page.locator('.tiptap-editor--compact .rt-btn').count(), 2, 'typed syntax becomes a chip');
    assert.ok((await page.$eval('#' + btnId, (el) => el.value)).endsWith('<p>{{button:Go|{url}}}</p>'));
    assert.equal(await page.locator('.tiptap-editor--compact .toolbar-overflow__panel').count(), 1, 'the rest lives under "…"');

    assert.deepEqual(errors, []);
    console.log('richtext variables + markdown round-trip checks passed');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
