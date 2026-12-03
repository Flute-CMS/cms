// @ts-check
// Installer: the hosting panel, database check, account and game steps.
(function () {
    const { boot, S, $, $$, field, fill, post, state, go, memo } = window.FluteInstall;
    const t = boot.t;

    /** @param {string} text */
    const esc = (text) => text.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c] || c);
    const bar = (/** @type {number} */ width) => `<i class="sk" style="width:${width}px"></i>`;

    function guides() {
        const set = S.current === 'check' ? (boot.ok ? 'speed' : 'ext') : S.current === 'cron' ? 'cron' : S.auto ? 'auto' : 'db';
        // The «the panel does it» guide is one for every panel; the written ones are per panel.
        $$('.guide').forEach((g) => (g.hidden = !(g.dataset.guide === set && (!g.dataset.for || g.dataset.for === S.panel))));
        // Only the guide on screen plays its recording; with reduced motion it waits for the viewer.
        const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
        document.querySelectorAll('video[data-clip]').forEach((video) => {
            if (!(video instanceof HTMLVideoElement)) return;
            video.controls = still;
            if (video.offsetParent === null || still) video.pause();
            else video.play().catch(() => (video.controls = true));
        });
        // Most panels have their own schedule fields; a crontab and FASTPANEL's classic mode take the whole line.
        $('#cron-line').textContent = (S.panel === 'own' || S.panel === 'fast' ? '* * * * * ' : '') + boot.cron;
        const sql = document.getElementById('guide-sql');
        if (sql) {
            const name = field('db-name').value || 'flute';
            const user = field('db-user').value || 'flute';
            sql.textContent = `CREATE DATABASE ${name} CHARACTER SET utf8mb4;\nCREATE USER '${user}'@'localhost' IDENTIFIED BY '********';\nGRANT ALL ON ${name}.* TO '${user}'@'localhost';`;
        }
    }

    const wheel = $('#lang-wheel');
    const box = /** @type {HTMLElement} */ (wheel.parentElement);
    const drum = $('.wheel__drum', box);
    const flat = $('.wheel__flat', box);
    const rows = $$('.wheel__item', wheel);
    const faces = $$('li', drum);
    const STEP = 18; // degrees between two rows of the drum
    const rowH = () => rows[0].offsetHeight || 56;
    const radius = () => rowH() / Math.tan((STEP * Math.PI) / 180);
    let picked = rows.find((r) => r.dataset.langPick === boot.lang) || rows[0];
    function turn() {
        const at = wheel.scrollTop / rowH();
        const r = radius();
        drum.style.transform = `translateZ(${-r}px) rotateX(${STEP * at}deg)`;
        faces.forEach((face, i) => {
            face.style.transform = `rotateX(${-STEP * i}deg) translateZ(${r}px)`;
            const away = Math.abs(i - at);
            face.style.visibility = away > 4.4 ? 'hidden' : 'visible';
            face.style.opacity = String(Math.max(0, 1 - away * 0.2));
        });
        flat.style.transform = `translateY(${-at * rowH()}px)`;
        const best = rows[Math.max(0, Math.min(rows.length - 1, Math.round(at)))];
        if (best === picked && best.getAttribute('aria-selected') === 'true') return;
        picked = best;
        rows.forEach((row) => row.setAttribute('aria-selected', String(row === picked)));
        if (S.current !== 'lang') return;
        if ('vibrate' in navigator) navigator.vibrate(4);
        box.classList.add('is-tick');
        setTimeout(() => box.classList.remove('is-tick'), 120);
        swap($('#lang-title'), picked.dataset.title || '');
        swap($('#lang-next span'), picked.dataset.cta || '');
    }
    /** The old words blur out, the new ones settle in. @param {HTMLElement} el @param {string} text */
    function swap(el, text) {
        if ((el.dataset.want ?? el.textContent) === text) return;
        el.dataset.want = text;
        if (!el.animate) return void (el.textContent = text);
        const away = { opacity: 0, filter: 'blur(6px)', transform: 'translateY(-4px)' };
        el.animate([{ opacity: 1 }, away], { duration: 120, easing: 'ease-in' }).onfinish = () => {
            // Only the last word asked for lands: the wheel passes several on its way.
            if (el.dataset.want !== text) return;
            el.textContent = text;
            el.animate([{ ...away, transform: 'translateY(4px)' }, { opacity: 1, filter: 'blur(0)', transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.2,.8,.2,1)' });
        };
    }
    /** @param {HTMLElement} row @param {ScrollBehavior} how */
    const spin = (row, how) => wheel.scrollTo({ top: rows.indexOf(row) * rowH(), behavior: how });
    function speak() {
        memo.set('lang', '1');
        const code = picked.dataset.langPick || boot.lang;
        if (code !== boot.lang) return void post(boot.routes.language, { lang: code }).then(() => location.reload());
        go(S.ret || 'host');
        S.ret = '';
    }
    wheel.addEventListener('scroll', () => requestAnimationFrame(turn), { passive: true });
    wheel.addEventListener('scrollend', turn);
    wheel.addEventListener('keydown', (e) => {
        const step = e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0;
        const row = rows[rows.indexOf(picked) + step];
        if (!step || !row) return;
        e.preventDefault();
        spin(row, 'smooth');
    });
    // A mouse has no flick of its own: it grabs the drum and drags it.
    let dragged = false;
    wheel.addEventListener('pointerdown', (e) => {
        if (e.pointerType !== 'mouse' || e.button !== 0) return;
        const y0 = e.clientY;
        const top0 = wheel.scrollTop;
        dragged = false;
        /** @param {PointerEvent} m */
        const move = (m) => {
            if (!dragged && Math.abs(m.clientY - y0) < 4) return;
            dragged = true;
            wheel.classList.add('is-drag');
            wheel.scrollTop = top0 - (m.clientY - y0);
        };
        const up = () => {
            removeEventListener('pointermove', move);
            wheel.classList.remove('is-drag');
            if (dragged) spin(picked, 'smooth');
        };
        addEventListener('pointermove', move);
        addEventListener('pointerup', up, { once: true });
    });
    rows.forEach((row) =>
        row.addEventListener('click', () => {
            if (dragged) return;
            if (row === picked) speak();
            else spin(row, 'smooth');
        }),
    );
    $('#lang-next').addEventListener('click', speak);
    S.hooks.lang = () => {
        const target = picked;
        const from = rows[rows.indexOf(target) + 3] || rows[rows.indexOf(target) - 3] || target;
        spin(from, 'auto');
        turn();
        requestAnimationFrame(() => spin(target, 'smooth'));
        if (matchMedia('(pointer: fine)').matches) wheel.focus({ preventScroll: true });
    };

    /* Database: the check runs by itself once typing stops; only the last answer counts. */
    let dbTimer = 0;
    let dbAsk = 0;
    const dbData = () => ({
        driver: S.driver,
        host: field('db-host').value,
        port: field('db-port').value,
        database: field('db-name').value,
        username: field('db-user').value,
        password: field('db-pass').value,
        owner_password: field('db-owner').value,
    });
    /** @param {'ok' | 'bad' | 'busy' | 'info'} kind @param {string} text */
    function dbState(kind, text) {
        state($('#db-state'), kind, text);
        S.dbOk = kind === 'ok';
        /** @type {HTMLButtonElement} */ ($('#db-next')).disabled = !S.dbOk;
    }
    async function dbCheck() {
        clearTimeout(dbTimer);
        const ask = ++dbAsk;
        $$('#db-form .input').forEach((i) => i.classList.remove('is-wrong'));
        const d = dbData();
        if (boot.resume && !d.password) return dbState('ok', t.saved);
        if (!d.password || !d.database || !d.username) {
            dbState('info', '');
            return void ($('#db-state').hidden = true);
        }
        dbState('busy', t.busy);
        const res = await post(boot.routes.database, d);
        if (ask !== dbAsk) return;
        dbState(res.ok ? 'ok' : 'bad', res.message || t.lost);
        const wrong = { database: 'db-name', username: 'db-user', host: 'db-host', port: 'db-port' }[String(res.field)];
        if (wrong) field(wrong).classList.add('is-wrong');
    }
    const hostLine = () => ($('#db-host-value').textContent = `${S.driver === 'pgsql' ? 'PostgreSQL' : 'MySQL'} · ${field('db-host').value}:${field('db-port').value}`);

    $$('[data-db]').forEach((b) =>
        b.addEventListener('click', () => {
            S.driver = b.dataset.db || 'mysql';
            S.dbDirty = true;
            boot.resume = false;
            $$('[data-db]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
            field('db-port').value = S.driver === 'pgsql' ? '5432' : '3306';
            hostLine();
            guides();
            dbCheck();
        }),
    );
    $$('#db-form input').forEach((i) =>
        i.addEventListener('input', () => {
            boot.resume = false;
            S.dbDirty = true;
            guides();
            hostLine();
            // The answer on screen was for the old values: «Next» waits for the new one.
            dbState('busy', t.busy);
            clearTimeout(dbTimer);
            dbTimer = window.setTimeout(dbCheck, 600);
        }),
    );
    document.addEventListener('click', (e) => {
        const b = e.target instanceof Element ? e.target.closest('[data-panel]') : null;
        if (b instanceof HTMLElement && !S.moving) {
            S.panel = b.dataset.panel || S.panel;
            $$('[data-panel]').forEach((tile) => tile.hasAttribute('aria-pressed') && tile.setAttribute('aria-pressed', String(tile === b)));
            memo.set('host', S.panel);
            go(S.ret || S.wizard);
            S.ret = '';
        }
    });

    /* Account: what the server can work out is shown as a fact, not asked. */
    const login = () => {
        const clean = (/** @type {string} */ part) => part.replace(/[^a-zA-Z0-9._-]/g, '').replace(/^[._-]+|[._-]+$/g, '');
        const [local, domain = ''] = field('you-email').value.split('@');
        let name = clean(local);
        if (name.length < 6) name = (name + '_' + clean(domain.split('.')[0])).replace(/^_+|_+$/g, '');
        if (name.length < 6) name = name ? name + '_owner' : 'site_owner';
        return name.slice(0, 20);
    };
    let loginTouched = field('you-login').value !== '';
    function you() {
        if (!loginTouched) field('you-login').value = field('you-email').value.includes('@') ? login() : '';
        $('#you-login-value').textContent = field('you-login').value || '—';
        $('#you-url-value').textContent = field('you-url').value;
        const email = field('you-email').value.trim();
        const wrong = {
            email: !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email),
            // The signed-in owner may leave the password as it is; anyone else proves it is theirs.
            password: !(boot.done.includes('account') && boot.signedIn && field('you-pass').value === '') && field('you-pass').value.length < 8,
            login: !/^[a-zA-Z0-9._-]{6,20}$/.test(field('you-login').value),
        };
        // A field is called wrong only once something is in it; an empty one just keeps the button off.
        const filled = { email: email !== '', password: field('you-pass').value !== '', login: email.includes('@') };
        const ids = { email: 'you-email', password: 'you-pass', login: 'you-login' };
        /** @type {('email' | 'password' | 'login')[]} */
        const keys = ['email', 'password', 'login'];
        const first = keys.find((key) => wrong[key] && filled[key]);
        keys.forEach((key) => field(ids[key]).classList.toggle('is-wrong', key === first));
        if (first === 'login') {
            $('#you-login-row').hidden = false;
            $('[data-fact="login"]').hidden = true;
        }
        if (first) state($('#you-state'), 'bad', t.err[first]);
        else $('#you-state').hidden = true;
        const ok = !wrong.email && !wrong.password && !wrong.login && field('you-site').value.trim() !== '' && /^https?:\/\/\S+$/i.test(field('you-url').value.trim());
        /** @type {HTMLButtonElement} */ ($('#you-next')).disabled = !ok;
        paint();
    }
    ['you-email', 'you-pass', 'you-site', 'you-url'].forEach((id) => field(id).addEventListener('input', you));
    field('you-login').addEventListener('input', () => {
        loginTouched = true;
        you();
    });
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;

    const starter = () => {
        const picked = document.querySelector('#games input:checked');
        return picked instanceof HTMLInputElement ? boot.starters[picked.value] : null;
    };
    function summary() {
        const s = starter();
        const hint = document.getElementById('game-hint');
        if (hint) hint.textContent = s ? s.hint : '';
        paint();
    }
    document.getElementById('games')?.addEventListener('change', summary);

    /**
     * The sketch of the future site fills in as answers arrive.
     * @param {number} [built] how many page blocks the install has finished
     */
    function paint(built) {
        const name = field('you-site').value.trim();
        const email = field('you-email').value.trim();
        const s = ['db', 'check', 'you'].includes(S.current) ? null : starter();
        const pages = s ? s.pages : [];
        let host = field('you-url').value;
        try {
            host = new URL(host).host;
        } catch (e) {
            host = location.host;
        }
        $('#p-url').textContent = host;
        $('#p-mark').textContent = (name || 'F')[0].toUpperCase();
        $('#p-name').innerHTML = name ? esc(name) : bar(96);
        $('#p-you').innerHTML = email ? esc(t.owner) + `<b>${esc(email[0].toUpperCase())}</b>` : '';
        $('#p-nav').innerHTML = pages.length ? pages.slice(0, 4).map((/** @type {string} */ p) => `<span>${esc(p)}</span>`).join('') : bar(120);
        const cover = s ? boot.covers[s.key] : null;
        const img = /** @type {HTMLImageElement} */ ($('#p-img'));
        if (cover && img.getAttribute('src') !== cover) img.src = cover;
        img.classList.toggle('is-on', !!cover);
        $('#p-hero').classList.toggle('has-cover', !!cover);
        $('#p-title').innerHTML = name ? esc(name) : bar(180);
        $('#p-sub').textContent = s && cover ? fill(t.welcome, { game: s.label }) : '';
        const shown = built === undefined ? pages.length : built;
        $('#p-body').innerHTML = [0, 1, 2]
            .map((i) => {
                const page = pages[i + 1];
                return page && i < shown
                    ? `<div class="site__block is-new">${esc(page)}${bar(80)}${bar(52)}</div>`
                    : `<div class="site__block">${bar(64)}${bar(86)}${bar(48)}</div>`;
            })
            .join('');
        $('#p-cap').textContent = S.current === 'run' ? t.building : s ? s.hint : t.preview;
    }

    S.hooks.db = () => {
        guides();
        hostLine();
        dbCheck();
    };
    S.hooks.check = guides;
    S.hooks.you = you;
    S.hooks.game = summary;

    Object.assign(window.FluteInstall, { guides, paint, dbData, starter, zone });
})();
