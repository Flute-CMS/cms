// @ts-check
// Installer: the optional steps (Flute key with its modules, first game server, Steam, scheduler).
(function () {
    const { boot, S, $, $$, field, post, state, fill, starter, guides } = window.FluteInstall;
    const x = boot.t.x;
    const game = () => starter()?.key || '';

    /** A step with nothing entered offers «Skip»; with an answer it offers «Continue». @param {string} step @param {boolean} filled @param {boolean} [blocked] */
    function next(step, filled, blocked = false) {
        const button = /** @type {HTMLButtonElement} */ ($(`[data-step="${step}"] [data-next]`));
        button.disabled = blocked;
        $('span', button).textContent = (filled ? button.dataset.go : button.dataset.skip) || '';
    }
    /** @param {() => void} run @param {number} ms */
    const later = (run, ms) => {
        let timer = 0;
        return () => {
            clearTimeout(timer);
            timer = window.setTimeout(run, ms);
        };
    };

    /* Flute key: a confirmed key opens the catalogue, and the modules to put in are ticked on the right. */
    async function mods() {
        const cap = $('#mods-cap');
        const res = await post(boot.routes.modules, { game: game() });
        const list = $('#mods-list');
        list.replaceChildren(
            ...(res.modules || []).map((/** @type {any} */ row) => {
                const tile = document.createElement('label');
                tile.className = 'mod';
                const box = Object.assign(document.createElement('input'), { type: 'checkbox', value: row.slug, checked: !!row.recommended });
                const name = Object.assign(document.createElement('b'), { textContent: row.name });
                const text = Object.assign(document.createElement('small'), { textContent: row.recommended ? x.recommended : row.text });
                tile.append(box);
                if (row.image) tile.append(Object.assign(document.createElement('img'), { src: row.image, alt: '', loading: 'lazy' }));
                tile.append(name, text, Object.assign(document.createElement('i'), { innerHTML: $('#ic-tick').innerHTML }));
                return tile;
            }),
        );
        cap.textContent = (res.ok ? cap.dataset.ready : res.bare ? cap.dataset.later : cap.dataset.none) || '';
        // «What to put in with the site» heads a list; with nothing to pick here it would head a refusal.
        $('#layer-mods .guide__over').hidden = !!res.bare;
    }
    let keyOk = false;
    /** Without a confirmed key there is nothing to tick — and nothing ticked earlier stays behind. */
    function noMods() {
        keyOk = false;
        $('#mods-list').replaceChildren();
        const cap = $('#mods-cap');
        cap.textContent = cap.dataset.wait || '';
        $('#layer-mods .guide__over').hidden = false;
    }
    const keyCheck = later(async () => {
        const key = field('key-input').value.trim();
        if (!key) return;
        const res = await post(boot.routes.key, { key });
        if (field('key-input').value.trim() !== key) return;
        state($('#key-state'), res.ok ? 'ok' : 'bad', res.message || boot.t.lost);
        next('key', !!res.ok);
        keyOk = !!res.ok;
        if (res.ok) mods();
    }, 700);
    field('key-input').addEventListener('input', () => {
        const typed = field('key-input').value.trim() !== '';
        noMods();
        // «Skip» waits for the answer: a key on its way would tick modules behind the owner's back.
        next('key', false, typed);
        if (typed) state($('#key-state'), 'busy', boot.t.checking);
        else $('#key-state').hidden = true;
        keyCheck();
    });
    // The catalogue's advice is for the game: another game, another list.
    S.hooks.key = () => keyOk && mods();

    /* The first server: asked as soon as the address stops changing, and drawn on the right as the site will show it. */
    let serverName = '';
    /** @param {any} res */
    function card(res) {
        const name = $('#srv-name');
        const cover = boot.covers[game()];
        const img = /** @type {HTMLImageElement} */ ($('#srv-cover'));
        if (cover && img.getAttribute('src') !== cover) img.src = cover;
        $('#srv').classList.toggle('is-online', !!res.online);
        name.textContent = res.name || (res.ip ? res.ip + ':' + res.port : name.dataset.wait) || '';
        $('#srv-map').textContent = res.map || '—';
        $('#srv-players').textContent = res.online ? res.players + ' / ' + res.max : '—';
        $('#srv-addr').textContent = res.ip ? res.ip + ':' + res.port : '—';
        $('#srv-fill').style.width = res.online && res.max ? Math.round((res.players / res.max) * 100) + '%' : '0';
    }
    const serverCheck = later(async () => {
        const address = field('srv-input').value.trim();
        serverName = '';
        if (!address) {
            $('#srv-state').hidden = true;
            card({});
            return next('server', false);
        }
        state($('#srv-state'), 'busy', boot.t.checking);
        const res = await post(boot.routes.server, { address, game: game() });
        if (field('srv-input').value.trim() !== address) return;
        if (res.bad || !res.ok) {
            state($('#srv-state'), 'bad', x.bad);
            card({});
            return next('server', true, true);
        }
        serverName = res.name || '';
        state($('#srv-state'), res.online ? 'ok' : 'info', res.online ? fill(x.online, { name: res.name || res.ip }) : x.offline);
        card(res);
        next('server', true);
    }, 700);
    field('srv-input').addEventListener('input', serverCheck);

    /* Steam: the key is only looked at here; Steam itself answers at the first sign-in. */
    field('steam-input').addEventListener('input', () => {
        const key = field('steam-input').value.trim();
        const ok = /^[a-fA-F0-9]{32}$/.test(key);
        if (!key) $('#steam-state').hidden = true;
        else state($('#steam-state'), ok ? 'ok' : 'bad', ok ? x.steam_ok : x.steam_bad);
        next('steam', key !== '', key !== '' && !ok);
    });

    /* Scheduler: the page keeps asking until the first beat arrives, and never holds the install for it. */
    let cronTimer = 0;
    async function beat() {
        clearTimeout(cronTimer);
        if (S.current !== 'cron') return;
        const res = await post(boot.routes.cron, {});
        if (S.current !== 'cron') return;
        state($('#cron-state'), res.ok ? 'ok' : 'busy', res.ok ? x.cron_ok : x.cron_wait);
        next('cron', !!res.ok || !!S.cronAdded);
        if (!res.ok) cronTimer = window.setTimeout(beat, 5000);
    }
    S.hooks.cron = () => {
        // The panel has the job already: the line and the guide are only a reference now.
        if (S.cronAdded) $('[data-step="cron"] .lead').textContent = x.cron_added;
        guides();
        beat();
    };
    // The card is drawn from the last answer; coming back asks again rather than showing it empty beside «answers».
    S.hooks.server = () => (field('srv-input').value.trim() ? serverCheck() : card({}));

    const answers = () => ({
        game: game(),
        server: field('srv-input').value.trim(),
        server_name: serverName || S.kept?.server_name || '',
        steam_key: field('steam-input').value.trim(),
        // A reloaded page has no list to tick: what was ticked before the reload stands.
        modules: $$('#mods-list input').length ? $$('#mods-list input:checked').map((box) => /** @type {HTMLInputElement} */ (box).value).join(',') : S.kept?.modules || '',
    });

    /**
     * The site has no queue worker yet, so each module installs on the first ask of its status.
     * @param {string[]} slugs @param {string} poll
     */
    async function installMods(slugs, poll) {
        const note = $('#done-mods');
        note.hidden = false;
        // Each module installs on this page's asking: leaving now would leave the rest unasked.
        const stay = (/** @type {BeforeUnloadEvent} */ e) => e.preventDefault();
        addEventListener('beforeunload', stay);
        /** @type {string[]} */
        const failed = [];
        for (const [i, slug] of slugs.entries()) {
            const name = document.querySelector(`#mods-list input[value="${CSS.escape(slug)}"]`)?.parentElement?.querySelector('b')?.textContent || slug;
            state(note, 'busy', fill(x.mods_run, { at: i + 1, count: slugs.length, name }));
            let status = '';
            for (let tries = 0; tries < 300 && status !== 'done' && status !== 'failed'; tries++) {
                try {
                    const res = await fetch(poll + '?slug=' + encodeURIComponent(slug), { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
                    // An empty state is an install nobody asked for: waiting will not bring it.
                    // A gateway's 5xx is not the module's verdict: the install goes on behind it.
                    status = res.status >= 500 ? 'lost' : (res.ok && (await res.json()).state) || 'failed';
                } catch (e) {
                    status = 'lost';
                }
                if (status !== 'done' && status !== 'failed') await new Promise((r) => setTimeout(r, 2000));
            }
            if (status !== 'done') failed.push(name);
        }
        removeEventListener('beforeunload', stay);
        if (failed.length) state(note, 'bad', fill(x.mods_bad, { names: failed.join(', ') }));
        else state(note, 'ok', fill(x.mods_ok, { count: slugs.length }));
    }

    /**
     * The finish screen's share of the optional steps: the server's link lines, the Steam button, the queued modules.
     * @param {any} res what the stages answered
     */
    function linked(res) {
        if (res.steam) $('#done-steam').hidden = false;
        if (res.modules && res.modules.length) installMods(res.modules, res.poll);
        if (res.unbound) {
            $('#done-mods').hidden = false;
            state($('#done-mods'), 'bad', x.mods_unbound);
        }
        const lines = Object.entries((res.server && res.server.commands) || {});
        if (!lines.length) return;
        $('#done-link').hidden = false;
        const builds = $('#done-builds');
        builds.replaceChildren(
            ...(res.server.builds || []).map((/** @type {any} */ build) =>
                Object.assign(document.createElement('a'), { className: 'btn btn--quiet', href: build.url, target: '_blank', rel: 'noopener', textContent: builds.dataset.label + ' · ' + build.platform }),
            ),
        );
        $('#done-commands').replaceChildren(
            ...lines.map(([platform, line]) => {
                const box = document.createElement('div');
                box.className = 'codebox';
                box.append(Object.assign(document.createElement('small'), { textContent: platform }), Object.assign(document.createElement('code'), { textContent: String(line) }));
                const copy = Object.assign(document.createElement('button'), { type: 'button', innerHTML: $('#ic-copy').innerHTML });
                copy.dataset.copy = '';
                box.append(copy);
                return box;
            }),
        );
    }

    Object.assign(window.FluteInstall, { answers, linked });
})();
