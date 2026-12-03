'use strict';
// Standalone Studio e2e (not in CI): one browser context per run, closed in finally.
// Publish, rollback and every version write (restore, checkpoint, the AI run's `auto`) are always mocked: they never reach the server.
// Run: php flute serve; php flute cache:clear; node tests/e2e-studio/<feature>.e2e.cjs
// `{ ownPage: true }` gives the run its own draft page `/e2e-<random>` (fn gets `slug` and `pageId`), deleted by SQL in finally
// (FLUTE_DB_CMD, else `docker exec flute-db mariadb` with DB_USERNAME / DB_PASSWORD / DB_DATABASE from the env), so parallel runs never share a page. Without it the shared /e2e-studio page is rewound at the end.
// The admin session is cached in .auth/admin.json and reused: parallel runs would trip the 5 logins/min throttle.
// The editor opens in manual mode unless `{ aiMode: true }`. `as: editorWithout(...)` reuses a non-admin editor
// (role `e2e_no_ai`, user `e2e-no-ai`); E2E_CLEANUP=1 drops both after the run.
// Env: FLUTE_URL (http://localhost:8088), FLUTE_USER (admin), FLUTE_PASS (required, no default), PLAYWRIGHT_MODULE, PW_EXE (browser binary).
const fs = require('fs');
const path = require('path');
const { chromium } = require('../js/playwright.cjs');

const BASE = process.env.FLUTE_URL || 'http://localhost:8088';
const USER = process.env.FLUTE_USER || 'admin';
const PASS = process.env.FLUTE_PASS;
if (!PASS) throw new Error('FLUTE_PASS is not set: export the admin password of the stack under test (FLUTE_USER defaults to admin)');
const SLUG = 'e2e-studio';
const AUTH = process.env.E2E_AUTH || path.join(__dirname, '.auth', 'admin.json');
const DB_MISSING = 'e2e SQL needs FLUTE_DB_CMD, or the dev server\'s DB_USERNAME / DB_PASSWORD / DB_DATABASE in the env';
// Writes an e2e must never perform for real. The patterns rely on wire.call's `_surface` then `_action`
// order; the generic answer only blocks the write — a test that drives a dialog routes its own realistic answer.
const MOCKED = [/_surface=studio\.site&_action=(publish|rollback)/, /_surface=studio\.content&_action=publish/, /_surface=studio\.versions&_action=(restore|checkpoint|auto)/, /_surface=studio\.translate&_action=(begin|run)/];

async function login(page, user, pass) {
    await page.goto(BASE + '/');
    await page.locator('[data-modal-open="auth-modal"]:visible').first().click(); // the tab-bar trigger is hidden on desktop
    await page.fill('#loginOrEmail', user || USER);
    await page.fill('#password', pass || PASS);
    await Promise.all([
        page.waitForResponse((r) => r.url().includes('/wire') && r.request().method() === 'POST'),
        page.click('.auth-form[data-auth-step="credentials"] button[type="submit"]'),
    ]);
    await page.reload();
}

/** Reuses the cached session when the editor still opens with it; logs in and refreshes the cache otherwise. */
async function session(page) {
    await page.goto(BASE + '/?studio=1');
    if (await page.locator('[data-studio-boot]').count()) return;
    await login(page);
    await page.goto(BASE + '/?studio=1');
    fs.mkdirSync(path.dirname(AUTH), { recursive: true });
    const tmp = AUTH + '.' + process.pid; // atomic: parallel runs may refresh at the same time
    await page.context().storageState({ path: tmp });
    fs.renameSync(tmp, AUTH);
}

/** A fresh draft page for this run only (the shell is open after `session`). @returns {Promise<{slug: string, id: number}>} */
async function createPage(page) {
    const slug = 'e2e-' + Math.random().toString(36).slice(2, 10);
    const answer = await page.evaluate((s) => FluteStudio.wire.call('studio.pages', 'create', { name: 'E2E ' + s, slug: s }), slug);
    const state = answer.events['studio:pages.state'] || {};
    if (!state.id) throw new Error('could not create the run page: ' + JSON.stringify(state).slice(0, 200));
    return { slug, id: state.id };
}

/** One SQL statement batch through FLUTE_DB_CMD; tab-separated rows, no header. Strings in double quotes only. */
function sql(query) {
    const env = process.env;
    if (!env.FLUTE_DB_CMD && !env.DB_PASSWORD) throw new Error(DB_MISSING);
    // The password goes through MYSQL_PWD (forwarded by `docker exec -e`), never on a command line.
    const cmd = env.FLUTE_DB_CMD || 'docker exec -e MYSQL_PWD flute-db mariadb -u' + (env.DB_USERNAME || 'flute') + ' ' + (env.DB_DATABASE || 'flute');
    return require('child_process').execSync(cmd + " -N -B -e '" + query + "'", { stdio: 'pipe', env: { ...env, MYSQL_PWD: env.DB_PASSWORD || '' } }).toString().trim();
}

const EDITOR = { login: 'e2e-no-ai', pass: 'E2eNoAi-2026', role: 'e2e_no_ai' };
const EDITOR_PERMS = ['admin', 'sections.edit', 'sections.css', 'sections.theme', 'sections.publish'];

/** An editor holding the Studio permissions except `perm` (created once, reused). @param {string} perm */
function editorWithout(perm) {
    const names = EDITOR_PERMS.filter((p) => p !== perm).map((p) => '"' + p + '"').join(',');
    let role = sql('SELECT id FROM flute_roles WHERE name="' + EDITOR.role + '"');
    if (!role) role = sql('INSERT INTO flute_roles (name, priority) VALUES ("' + EDITOR.role + '", 1); SELECT LAST_INSERT_ID()');
    sql('DELETE FROM flute_role_permissions WHERE role_id=' + Number(role)
        + '; INSERT INTO flute_role_permissions (role_id, permission_id) SELECT ' + Number(role) + ', id FROM flute_permissions WHERE name IN (' + names + ')');
    let user = sql('SELECT id FROM flute_users WHERE login="' + EDITOR.login + '"');
    if (!user) {
        const hash = require('child_process').execSync('php -r \'echo password_hash(getenv("P"), PASSWORD_BCRYPT);\'', { env: Object.assign({}, process.env, { P: EDITOR.pass }) }).toString();
        user = sql('INSERT INTO flute_users (login, name, email, password, verified, approved, is_temporary, balance) VALUES ("'
            + EDITOR.login + '", "E2E no AI", "e2e-no-ai@example.test", "' + hash + '", 1, 1, 0, 0); SELECT LAST_INSERT_ID()');
    }
    if (!sql('SELECT id FROM flute_user_roles WHERE user_id=' + Number(user) + ' AND role_id=' + Number(role))) {
        sql('INSERT INTO flute_user_roles (user_id, role_id) VALUES (' + Number(user) + ', ' + Number(role) + ')');
    }
    return { login: EDITOR.login, pass: EDITOR.pass };
}

function dropEditor() {
    sql('DELETE ur FROM flute_user_roles ur JOIN flute_users u ON u.id=ur.user_id WHERE u.login="' + EDITOR.login + '"; DELETE FROM flute_users WHERE login="' + EDITOR.login
        + '"; DELETE rp FROM flute_role_permissions rp JOIN flute_roles r ON r.id=rp.role_id WHERE r.name="' + EDITOR.role + '"; DELETE FROM flute_roles WHERE name="' + EDITOR.role + '"');
}

/** Drop the run page (draft-only pages have no public slug column; the id is the key). */
function dropPage(id) {
    sql('DELETE FROM flute_section_pages WHERE id=' + Number(id));
}

/** Opens Studio on the run page, or on the shared page (created once, draft emptied); returns the revision to rewind to. */
async function openStudio(page, slug) {
    if (slug) {
        await page.goto(BASE + '/' + slug + '?studio=1');
        await page.waitForFunction(() => window.FluteStudio && FluteStudio.store && FluteStudio.boot.page && FluteStudio.store.doc('page:' + FluteStudio.boot.page.id));
        return 0;
    }
    await page.goto(BASE + '/' + SLUG + '?studio=1');
    if (!(await page.locator('[data-studio-boot]').count()) || !(await page.evaluate(() => !!FluteStudio.boot.page))) {
        await page.goto(BASE + '/?studio=1');
        await page.evaluate((slug) => FluteStudio.wire.call('studio.pages', 'create', { name: 'E2E Studio', slug }), SLUG);
        await page.goto(BASE + '/' + SLUG + '?studio=1');
    }
    await page.waitForFunction(() => window.FluteStudio && FluteStudio.store && FluteStudio.store.doc('page:' + FluteStudio.boot.page.id));
    const start = await page.evaluate(() => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).revision);
    await page.evaluate(() => FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'document',
        { doc: { version: 1, sections: [] } }, { record: false })); // no `meta` key: document() keeps the page meta
    return start;
}

async function seed(page, types) {
    for (const type of types) {
        await page.evaluate((t) => FluteStudio.ops.apply('page:' + FluteStudio.boot.page.id, 'add', { type: t }, { record: false }), type);
    }
    await painted(page);
}

/**
 * Paint mark of the page body, taken BEFORE an action: `painted(page, mark)` then waits for a repaint
 * asked after it to land (the canvas stamps `data-studio-asked` / `data-studio-painted` on the body),
 * or for a canvas reload. Without a mark `painted` only compares block ids, which the old DOM may
 * already have — use a mark (or `change`) for anything that edits a block in place.
 */
function paintMark(page) {
    return page.evaluate(() => {
        const frame = document.querySelector('[data-studio-frame]');
        const body = frame.contentDocument && frame.contentDocument.querySelector('[data-fs-page]');
        frame.contentWindow.__e2eMark = Math.random();
        return { token: frame.contentWindow.__e2eMark, asked: Number((body && body.getAttribute('data-studio-asked')) || 0) };
    });
}

/** Resolves once the canvas shows the page's visible top-level blocks in the store's order (and, with a mark, a newer paint landed). */
async function painted(page, mark) {
    await page.evaluate(() => FluteStudio.ops.idle());
    if (mark) {
        await page.waitForFunction((m) => {
            const frame = document.querySelector('[data-studio-frame]');
            const body = frame.contentDocument && frame.contentDocument.querySelector('[data-fs-page]');
            if (!body) return false;
            if (frame.contentWindow.__e2eMark !== m.token) return frame.contentDocument.readyState === 'complete';
            const asked = Number(body.getAttribute('data-studio-asked') || 0);
            return asked > m.asked && body.getAttribute('data-studio-painted') === String(asked);
        }, mark, { timeout: 10000 }).catch(async (e) => {
            // Why no newer paint landed: the same window never asked for one, or asked and never finished.
            const state = await page.evaluate((m) => {
                const frame = document.querySelector('[data-studio-frame]');
                const body = frame.contentDocument && frame.contentDocument.querySelector('[data-fs-page]');
                return { sameWindow: frame.contentWindow.__e2eMark === m.token, askedAtMark: m.asked, asked: body && body.getAttribute('data-studio-asked'), painted: body && body.getAttribute('data-studio-painted'), ready: frame.contentDocument && frame.contentDocument.readyState };
            }, mark).catch(() => null);
            e.message += ' — canvas paint state: ' + JSON.stringify(state);
            throw e;
        });
    }
    await page.waitForFunction(() => {
        const rows = FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).blocks.filter((b) => !b.parent);
        const shown = rows.filter((b) => !b.hidden).map((b) => b.id);
        const frame = document.querySelector('[data-studio-frame]').contentDocument;
        const body = frame && frame.querySelector('[data-fs-page]');
        if (!body) return false;
        const drawn = [...body.querySelectorAll('[data-fs-id]')]
            .filter((n) => n.parentElement.closest('[data-fs-id], [data-fs-page]') === body)
            .map((n) => n.getAttribute('data-fs-id'))
            .filter((id) => shown.includes(id));
        return drawn.join() === shown.join();
    }, null, { timeout: 10000 });
}

/** Runs a UI action that must change the page draft; waits for the new revision and the repaint it caused. */
async function change(page, action) {
    const revision = () => page.evaluate(() => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).revision);
    const before = await revision();
    const mark = await paintMark(page);
    await action();
    await page.waitForFunction((r) => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).revision !== r, before, { timeout: 10000 });
    await painted(page, mark);
}

/** The page's outline as `type` / `id` / `hidden` rows (top level). */
function outline(page) {
    return page.evaluate(() => FluteStudio.store.doc('page:' + FluteStudio.boot.page.id).blocks
        .filter((b) => !b.parent).map((b) => ({ id: b.id, type: b.type, hidden: b.hidden })));
}

/**
 * Answers the login confirmation («Подтвердите действие») with FLUTE_PASS whenever a write asks for it
 * (403 + `X-Elevation-Required`): code layers and raw HTML ask once the session's login is no longer fresh.
 */
function confirmLogin(page) {
    page.confirmsLogin = true;
    page.on('response', (r) => {
        if (!r.headers()['x-elevation-required']) return;
        const box = page.locator('dialog.flute-confirm[open]');
        box.locator('.flute-confirm__input').fill(PASS, { timeout: 10000 })
            .then(() => box.locator('.flute-confirm__btn--primary').click())
            .then(() => console.log('  login confirmed for', new URL(r.url()).searchParams.get('_action') || r.url()))
            .catch((e) => console.warn('  login confirmation not answered:', e.message.split('\n')[0]));
    });
}

function check(condition, message) {
    if (!condition) throw new Error('FAIL ' + message);
    console.log('  pass', message);
}

/** Picks `value` in a field: a native <select> or a kit listbox select (`[data-ui-choice="select"]`). */
async function choose(field, value) {
    const native = field.locator('select');
    if (await native.count()) return native.selectOption(value);
    await field.locator('[data-choice-trigger]').click();
    await field.locator('[data-ui-choice][data-open="true"] [data-choice-option][data-value="' + value + '"]').click();
}

/**
 * The code editor (CodeMirror over its textarea) in `scope`: `fill` types like a user, `ready` waits for CodeMirror to swap in.
 */
function code(scope, index) {
    const wrap = scope.locator('.studio-code-editor').nth(index || 0);
    const ready = () => wrap.locator('.cm-editor').waitFor({ timeout: 15000 });

    return {
        wrap,
        ready,
        value: () => wrap.evaluate((n) => FluteStudio.codeEditor.of(n).value()),
        fill: async (text) => {
            await ready();
            await wrap.locator('.cm-content').click();
            const page = wrap.page();
            await page.keyboard.press((process.platform === 'darwin' ? 'Meta' : 'Control') + '+a');
            if (text) await page.keyboard.insertText(text);
            else await page.keyboard.press('Delete');
        },
    };
}

/** Screenshot into tmp/e2e-studio/design/<DESIGN_PHASE>/<name>-<width>-<scheme>.png. */
async function shot(page, name) {
    const phase = process.env.DESIGN_PHASE || 'after';
    const { width } = page.viewportSize();
    const scheme = await page.evaluate(() => document.documentElement.getAttribute('data-theme'));
    const dir = path.join('tmp', 'e2e-studio', 'design', phase);
    fs.mkdirSync(dir, { recursive: true });
    await page.screenshot({ path: path.join(dir, name + '-' + width + '-' + scheme + '.png') });
}

/**
 * options: `ownPage`, `viewport` ({width: 1440, height: 900}), `colorScheme` ('light'), `aiMode` (false: the editor
 * opens in manual mode), `as` ({login, pass}: that user in a fresh login, never the cached admin session), `hints`
 * (false: hints switched off for the run).
 */
async function run(name, fn, options) {
    const own = !!(options && options.ownPage);
    const as = options && options.as;
    if ((own || as) && !process.env.FLUTE_DB_CMD && !process.env.DB_PASSWORD) throw new Error(DB_MISSING);
    let created = null;
    const browser = await chromium.launch(process.env.PW_EXE ? { executablePath: process.env.PW_EXE } : {});
    const context = await browser.newContext({
        viewport: (options && options.viewport) || { width: 1440, height: 900 },
        colorScheme: (options && options.colorScheme) || 'light',
        storageState: !as && fs.existsSync(AUTH) ? AUTH : undefined,
    });
    if (!(options && options.aiMode)) {
        await context.addInitScript(() => { try { localStorage.setItem('flute.studio.mode', 'manual'); } catch (e) { /* storage off */ } });
    }
    const problems = [];
    let tolerant = false;
    try {
        const page = await context.newPage();
        // Site content may 404 its own images; only page errors and failed wire calls count.
        page.on('pageerror', (e) => problems.push('pageerror: ' + e.message));
        // A refusal that asks for the password is a prompt and a retry where the suite answers it (`confirmLogin`), not a failure.
        page.on('response', (r) => { if (!tolerant && r.url().includes('/wire') && r.status() >= 400 && !(page.confirmsLogin && r.headers()['x-elevation-required'])) problems.push(r.status() + ' ' + r.url()); });
        await page.route((url) => MOCKED.some((re) => re.test(url.href)), (route) => route.fulfill({
            status: 200, headers: { 'HX-Trigger': JSON.stringify({ 'studio:mocked': { status: 'ok' } }) }, body: '',
        }));
        if (as) await login(page, as.login, as.pass);
        else await session(page);
        if (own) created = await createPage(page);
        const start = await openStudio(page, created && created.slug);
        // Hints are per person and the suites share one: they stay off unless a run asks for them.
        if (!(options && options.hints)) await page.evaluate(() => FluteStudio.hints.setEnabled(false));
        try {
            // `tolerate(fn)`: failures the test provokes on purpose (refused CSRF, aborted requests).
            const tolerate = async (step) => { tolerant = true; try { return await step(); } finally { tolerant = false; } };
            await fn({ page, canvas: page.frameLocator('[data-studio-frame]'), seed: (types) => seed(page, types), tolerate, base: BASE, slug: created ? created.slug : SLUG, pageId: created ? created.id : null });
        } finally {
            if (!own) {
                // The revision is read once the queue is idle: an op still in flight would make it stale.
                const back = await page.evaluate((to) => FluteStudio.ops.idle().then(() => {
                    const key = 'page:' + FluteStudio.boot.page.id;
                    return FluteStudio.ops.rewind(key, to, FluteStudio.store.doc(key).revision);
                }), start).catch((e) => ({ status: String(e) }));
                if (!back.ok) console.warn('  draft not rewound to', start, back.status);
            }
        }
        if (problems.length) throw new Error(problems.join('\n'));
        console.log('ok', name);
    } finally {
        await context.close();
        await browser.close();
        if (created) dropPage(created.id);
        if (as && process.env.E2E_CLEANUP) dropEditor();
    }
}

module.exports = { run, check, confirmLogin, editorWithout, outline, painted, paintMark, change, choose, shot, code, createPage, dropPage, sql, BASE, SLUG };
