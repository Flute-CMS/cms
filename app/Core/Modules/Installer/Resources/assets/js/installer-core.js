// @ts-check
// Installer: shared state, server calls, step navigation and the intro.
(function () {
    /** @type {any} */
    const boot = JSON.parse(document.getElementById('install-boot')?.textContent || '{}');

    /** @param {string} sel @param {ParentNode} [root] @returns {HTMLElement} */
    const $ = (sel, root = document) => {
        const el = root.querySelector(sel);
        if (!(el instanceof HTMLElement)) throw new Error('installer: no ' + sel);
        return el;
    };
    /** @param {string} sel @param {ParentNode} [root] @returns {HTMLElement[]} */
    const $$ = (sel, root = document) => /** @type {HTMLElement[]} */ ([...root.querySelectorAll(sel)]);
    /** @param {string} id @returns {HTMLInputElement} */
    const field = (id) => /** @type {HTMLInputElement} */ ($('#' + id));
    /** @param {string} name */
    const icon = (name) => $('#ic-' + name).innerHTML;
    /** @param {string} text @param {Record<string, string | number>} values */
    const fill = (text, values) => text.replace(/:([a-z]+)/g, (m, key) => (key in values ? String(values[key]) : m));

    /** The page's token dies with its session (sign-in, a long pause): a fresh page has the next one. */
    async function renewToken() {
        try {
            const html = await (await fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })).text();
            const token = new DOMParser().parseFromString(html, 'text/html').querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (token) boot.csrf = token;
            return !!token;
        } catch (e) {
            return false;
        }
    }

    /**
     * @param {string} url @param {Record<string, string>} data @param {boolean} [again]
     * @returns {Promise<any>} the server's answer, or `{ok: false}` with a readable reason
     */
    async function post(url, data, again = true) {
        try {
            /** @type {Response} */
            let res;
            // A server worker that missed a saved setting answers 503 before running anything and restarts: sent again.
            for (let tries = 0; ; tries++) {
                res = await fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': boot.csrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    body: new URLSearchParams(data),
                    credentials: 'same-origin',
                });
                if (res.status !== 503 || res.headers.get('Retry-After') !== '1' || tries >= 20) break;
                await new Promise((r) => setTimeout(r, 1000));
            }
            if (res.status === 403 && again && (await renewToken())) return post(url, data, false);
            const body = await res.json().catch(() => null);
            // The gateway gave up on the answer, not the server on the work.
            return body && typeof body === 'object' ? body : { ok: false, lost: [502, 503, 504, 520, 522, 524].includes(res.status), message: boot.t.lost };
        } catch (e) {
            return { ok: false, lost: true, message: boot.t.lost };
        }
    }

    /** @param {HTMLElement} el @param {'ok' | 'bad' | 'busy' | 'info'} kind @param {string} text */
    function state(el, kind, text) {
        el.hidden = false;
        el.className = 'state is-' + kind;
        el.innerHTML = icon(kind);
        el.append(Object.assign(document.createElement('span'), { textContent: text }));
    }

    const ORDER = ['db', 'cron', 'you', 'game', 'key', 'server', 'steam', 'run'];
    /** @type {{ current: string, wizard: string, ret: string, panel: string, driver: string, dbOk: boolean, dbDirty: boolean, moving: boolean, hooks: Record<string, () => any> }} */
    const S = { current: '', wizard: 'db', ret: '', panel: boot.panel, driver: boot.driver, dbOk: false, dbDirty: false, moving: false, hooks: {} };

    /** What the visitor already answered on the two opening screens; gone with the tab. */
    const memo = {
        /** @param {string} key */
        get(key) {
            try {
                return sessionStorage.getItem('flute-install-' + key) || '';
            } catch (e) {
                return '';
            }
        },
        /** @param {string} key @param {string} value */
        set(key, value) {
            try {
                sessionStorage.setItem('flute-install-' + key, value);
            } catch (e) {
                return;
            }
        },
    };
    if (memo.get('host') in boot.panels) S.panel = memo.get('host');

    let queued = '';
    /** @param {string} name */
    function go(name) {
        // One step change at a time: a second one asked meanwhile waits its turn.
        if (S.moving) return void (queued = name);
        const prev = S.current ? $(`[data-step="${S.current}"]`) : null;
        const solo = (/** @type {string} */ step) => step === 'lang' || step === 'host';
        // A side trip to the language or the hosting comes back to where it started.
        if (solo(name) && S.current && !solo(S.current)) S.ret = S.current;
        const next = $(`[data-step="${name}"]`);
        const show = () => {
            next.classList.add('is-on');
            S.current = name;
            document.body.classList.toggle('is-solo', solo(name));
            const at = name === 'done' ? ORDER.length : ORDER.indexOf(name);
            $$('#rail li').forEach((li, i) => (li.className = i < at ? 'is-done' : i === at ? 'is-current' : ''));
            /** @type {Record<string, string>} */
            const layers = { db: 'guide', check: 'guide', cron: 'guide', you: 'pass', steam: 'pass', key: 'mods', server: 'server' };
            const layer = layers[name] || 'preview';
            ['guide', 'pass', 'mods', 'server', 'preview'].forEach((key) => {
                $('#layer-' + key).classList.toggle('is-on', key === layer);
                // A layer that is not shown is out of the Tab order too.
                $('#layer-' + key).inert = key !== layer;
            });
            // Another language reloads the page, and the answers typed so far are only on it.
            $('.topbar').hidden = !['lang', 'host', 'check', 'db'].includes(name) || !!$('#db-lead').dataset.made;
            document.body.classList.toggle('is-done', name === 'done');
            S.hooks[name]?.();
            window.scrollTo({ top: 0 });
            const first = $$('input:not([type=radio])', next).find((input) => input.offsetParent !== null);
            if (first instanceof HTMLInputElement && !first.value && matchMedia('(pointer: fine)').matches) first.focus({ preventScroll: true });
        };
        if (!prev) return show();
        S.moving = true;
        prev.classList.remove('is-on');
        prev.classList.add('is-out');
        setTimeout(() => {
            prev.classList.remove('is-out');
            show();
            S.moving = false;
            const then = queued;
            queued = '';
            if (then && then !== name) go(then);
        }, 170);
    }

    function centreBrand() {
        const brand = $('.brand');
        const scale = innerWidth <= 980 ? 2 : 2.8;
        brand.style.setProperty('--ix', (innerWidth - brand.offsetWidth * scale) / 2 - brand.offsetLeft + 'px');
        brand.style.setProperty('--iy', innerHeight * 0.38 - brand.offsetTop + 'px');
    }

    /** @param {string} first the step the page opens on */
    function intro(first) {
        const body = document.body;
        const seen = memo.get('intro') === '1';
        memo.set('intro', '1');

        if (seen || matchMedia('(prefers-reduced-motion: reduce)').matches) {
            body.classList.add('is-instant');
            body.classList.remove('is-intro');
            requestAnimationFrame(() => body.classList.remove('is-instant'));
            return go(first);
        }

        centreBrand();
        let left = false;
        const leave = () => {
            if (left) return;
            left = true;
            body.removeEventListener('click', leave);
            removeEventListener('keydown', leave);
            // One thing moves at a time: the checks go, the logo takes its corner, the screen arrives.
            body.classList.add('is-leaving');
            setTimeout(() => body.classList.replace('is-intro', 'is-settling'), 300);
            setTimeout(() => {
                body.classList.remove('is-leaving', 'is-settling');
                go(first);
            }, 300 + 820);
        };
        body.addEventListener('click', leave);
        addEventListener('keydown', leave);
        setTimeout(leave, 3100);
    }

    const aura = $('.aura');
    window.FluteShader?.mount(aura, { preset: 'godRays', vars: '--aura', src: aura.dataset.src, speed: 0.22, pixels: 960 * 600 });

    document.addEventListener('click', (e) => {
        const t = e.target instanceof Element ? e.target.closest('button') : null;
        if (!t) return;
        // A second press while the step is changing is the same press, not the next step's.
        if (!S.moving) {
            if (t.matches('[data-next]') && !t.disabled) go(S.hooks.after?.() || ORDER[ORDER.indexOf(S.current) + 1]);
            if (t.matches('[data-back]')) go(ORDER[ORDER.indexOf(S.current) - 1]);
            if (t.dataset.goto) go(t.dataset.goto);
        }
        if (t.dataset.reveal) {
            const row = $('#' + t.dataset.reveal);
            row.hidden = false;
            const fact = t.closest('.facts--tight') || t.closest('[data-fact]') || t;
            if (fact instanceof HTMLElement) fact.hidden = true;
            row.querySelector('input')?.focus();
        }
        if (t.matches('[data-copy]')) {
            const text = t.parentElement?.querySelector('code')?.textContent || '';
            const done = () => {
                t.innerHTML = icon('copied');
                setTimeout(() => (t.innerHTML = icon('copy')), 1200);
            };
            (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(done).catch(() => {
                const code = t.parentElement?.querySelector('code');
                if (code) getSelection()?.selectAllChildren(code);
            });
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || e.repeat || !S.current || (e.target instanceof Element && e.target.closest('button, a'))) return;
        // In the panel's sign-in form Enter is that form's button, not the step's «Next» hidden behind it.
        const form = e.target instanceof Element ? e.target.closest('#db-auto, #check-auto') : null;
        const next = form ? form.querySelector('.btn:not(.btn--quiet)') : document.querySelector(`[data-step="${S.current}"] [data-next], [data-step="${S.current}"] #lang-next`);
        if (next instanceof HTMLButtonElement && !next.disabled && next.offsetParent !== null) next.click();
    });

    window.FluteInstall = /** @type {FluteInstallKit} */ (/** @type {unknown} */ ({ boot, S, $, $$, field, icon, fill, post, state, go, intro, memo }));
})();
