// @ts-check
// Installer: connecting the hosting panel; with its login the wizard does the hosting chores itself.
(function () {
    const { boot, S, $, $$, field, post, state, fill, guides } = window.FluteInstall;
    const c = boot.t.connect;
    /** The panel's login lives in this variable only: gone with the tab, never stored. */
    const auth = { address: '', login: '', secret: '' };
    const info = () => boot.connect[S.panel];
    const can = (/** @type {string} */ what) => !!info()?.can.includes(what);
    const name = () => boot.panels[S.panel]?.name || '';
    /** @type {boolean | null} what the owner picked on the database step; null — not yet */
    let auto = null;
    /** @type {{ id: string, name: string, here: boolean }[]} the panel's sites, once it let us in */
    let sites = [];
    let site = '';
    let asked = '';

    /** @param {'db' | 'check'} at */
    function form(at) {
        // Another panel is another login and other sites.
        if (asked !== S.panel) {
            Object.assign(auth, { address: '', login: '', secret: '' });
            sites = [];
            site = '';
            $('#db-site-row').hidden = true;
            asked = S.panel;
        }
        field(at + '-address').value = auth.address || info()?.address || '';
        field(at + '-login').value = auth.login || (S.panel === 'fast' ? '' : 'admin');
        field(at + '-secret').value = auth.secret;
        $(`#${at}-hint`).textContent = (c.hint[S.panel] ? c.hint[S.panel] + ' ' : '') + c.note;
        $(`#${at}-auto-state`).hidden = true;
    }
    /** @param {'db' | 'check'} at @param {string} what */
    function ask(at, what) {
        Object.assign(auth, { address: field(at + '-address').value.trim(), login: field(at + '-login').value.trim(), secret: field(at + '-secret').value });
        return post(boot.routes.panel, { panel: S.panel, what, site, ...auth });
    }

    const pick = $('#db-site');
    const pickNow = $('.pick__now', pick);
    const pickList = $('.pick__list', pick);
    /** @param {boolean} open */
    const unfold = (open) => {
        pickList.hidden = !open;
        pickNow.setAttribute('aria-expanded', String(open));
    };
    /** @param {string} id */
    function choose(id) {
        site = id;
        $('span', pickNow).textContent = sites.find((row) => row.id === id)?.name || '';
        $$('button', pickList).forEach((b) => b.setAttribute('aria-selected', String(b.dataset.id === id)));
        unfold(false);
    }
    function listSites() {
        pickList.replaceChildren(
            ...sites.map((row) => {
                const option = Object.assign(document.createElement('button'), { type: 'button', textContent: row.name });
                option.setAttribute('role', 'option');
                option.dataset.id = row.id;
                option.addEventListener('click', () => {
                    choose(row.id);
                    pickNow.focus();
                });
                return option;
            }),
        );
        $('#db-site-row').hidden = sites.length < 2;
        choose((sites.find((row) => row.here) || sites[0]).id);
    }
    pickNow.addEventListener('click', () => unfold(pickList.hidden === true));
    document.addEventListener('click', (e) => !(e.target instanceof Node && pick.contains(e.target)) && unfold(false));
    pick.addEventListener('keydown', (e) => {
        const options = $$('button', pickList);
        const step = e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0;
        if (e.key === 'Escape') {
            unfold(false);
            pickNow.focus();
        }
        if (!step || !options.length) return;
        e.preventDefault();
        unfold(true);
        const at = options.indexOf(/** @type {HTMLElement} */ (document.activeElement));
        options[Math.max(0, Math.min(options.length - 1, at < 0 ? options.findIndex((b) => b.dataset.id === site) : at + step))].focus();
    });
    // Another login is another panel account: its sites are asked for again.
    ['db-address', 'db-login', 'db-secret'].forEach((id) =>
        field(id).addEventListener('input', () => {
            sites = [];
            site = '';
            $('#db-site-row').hidden = true;
        }),
    );

    /* Database: the panel makes it and adds the scheduler job in the same go; the fields are filled for the usual check. */
    /** @param {boolean} on */
    function mode(on) {
        $$('#db-mode button').forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.mode === 'auto') === on)));
        $('#db-auto').hidden = !on;
        $('#db-manual').hidden = on;
        const lead = $('#db-lead');
        if (!lead.dataset.made) lead.textContent = (on ? lead.dataset.auto : lead.dataset.manual) || '';
        // Once the panel has made the database there is nothing to copy over: its guide stays.
        S.auto = on || !!lead.dataset.made;
        $('#auto-panel').textContent = name();
        guides();
    }
    $$('#db-mode button').forEach((b) =>
        b.addEventListener('click', () => {
            auto = b.dataset.mode === 'auto';
            mode(auto);
        }),
    );
    /** A panel call takes seconds; a second press while it runs would ask the panel twice. @param {string} id @param {() => Promise<void>} run */
    const once = (id, run) => {
        const button = /** @type {HTMLButtonElement} */ ($(id));
        button.addEventListener('click', async () => {
            button.disabled = true;
            await run().catch(() => undefined);
            button.disabled = false;
        });
    };
    once('#db-auto-go', async () => {
        const note = $('#db-auto-state');
        state(note, 'busy', c.busy);
        if (!sites.length) {
            const found = await ask('db', 'sites');
            if (!found.ok) return state(note, 'bad', found.message || boot.t.lost);
            if (!found.sites.length) return state(note, 'bad', c.no_sites);
            sites = found.sites;
            listSites();
            // One site, or the only one this page can be served from, needs no question.
            if (sites.length > 1 && sites.filter((row) => row.here).length !== 1) return state(note, 'info', c.pick);
        }
        const res = await ask('db', 'site');
        if (!res.ok || !res.db) return state(note, 'bad', res.message || boot.t.lost);
        S.cronAdded = !!res.cron;
        S.driver = 'mysql';
        $$('[data-db]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.db === 'mysql')));
        Object.entries({ 'db-name': 'database', 'db-user': 'username', 'db-pass': 'password', 'db-host': 'host', 'db-port': 'port' }).forEach(([id, key]) => (field(id).value = res.db[key]));
        const lead = $('#db-lead');
        lead.dataset.made = '1';
        // The password of the database just made is only on this page: a reload for another language would lose it.
        $('.topbar').hidden = true;
        lead.textContent = fill(c.made, { name: res.db.database, panel: name() }) + (res.cron ? ' ' + c.made_cron : '');
        $('#db-mode').hidden = true;
        mode(false);
        field('db-name').dispatchEvent(new Event('input', { bubbles: true }));
    });
    const dbHook = S.hooks.db;
    S.hooks.db = () => {
        dbHook();
        const offer = can('db') && !boot.resume && !$('#db-lead').dataset.made;
        $('#db-mode').hidden = !offer;
        if (!offer) return mode(false);
        $('#db-mode [data-mode="auto"]').textContent = fill(c.via, { panel: name() });
        form('db');
        // FASTPANEL lets any of its users do this; the other panels want the server's administrator.
        mode(auto ?? S.panel === 'fast');
    };

    /* Requirements: the panel installs the missing PHP modules in the background, and the page keeps asking until they are there. */
    const offer = $('#check-offer');
    const offerRow = $('#check-offer-row');
    offer.addEventListener('click', () => {
        offerRow.hidden = true;
        form('check');
        $('#check-auto').hidden = false;
    });
    once('#check-auto-go', async () => {
        const note = $('#check-auto-state');
        state(note, 'busy', c.ext_busy);
        const res = await ask('check', 'ext');
        if (!res.ok) return state(note, 'bad', res.message || boot.t.lost);
        if (res.left && res.left.length) state(note, 'info', fill(c.ext_left, { names: res.left.join(', ') }));
        for (let tries = 0; tries < 45 && S.current === 'check'; tries++) {
            await new Promise((r) => setTimeout(r, 4000));
            if ((await post(boot.routes.check, {})).ok) return location.reload();
        }
        if (S.current === 'check') state(note, 'bad', boot.t.still);
    });
    const checkHook = S.hooks.check;
    S.hooks.check = () => {
        checkHook();
        const on = can('ext') && boot.missing;
        offerRow.hidden = !on;
        // One main action on the screen: with the panel at hand it is «let the panel do it».
        if (!boot.ok) $('[data-recheck]').classList.toggle('btn--quiet', on);
        offer.textContent = fill(c.ext_via, { panel: name() });
        $('#check-auto').hidden = true;
    };
})();
