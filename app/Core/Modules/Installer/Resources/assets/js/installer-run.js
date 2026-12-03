// @ts-check
// Installer: the install stages, the finish screen and the first step to open.
(function () {
    const { boot, S, $, $$, field, fill, post, state, go, intro, memo, paint, dbData, starter, zone, guides, answers, linked } = window.FluteInstall;
    const STAGES = ['database', 'schema', 'tables', 'account', 'starter', 'extras', 'finish'];
    /** @type {string[]} */
    const done = boot.done.slice();
    let running = false;

    /** @param {string} stage @returns {Record<string, string>} */
    function payload(stage) {
        if (stage === 'database') return { ...dbData(), keep: boot.resume ? '1' : '' };
        if (stage === 'account') {
            return {
                email: field('you-email').value.trim(),
                login: field('you-login').value.trim(),
                password: field('you-pass').value,
                site_name: field('you-site').value.trim(),
                site_url: field('you-url').value.trim(),
                timezone: zone || boot.timezone || 'UTC',
            };
        }
        if (stage === 'starter') return { starter: starter()?.key || '' };
        if (stage === 'extras') return answers();
        if (stage === 'finish') return { modules: answers().modules };
        return {};
    }

    /** The one big number of the install, and the stage it is on. @param {number} at @param {string} label */
    function meter(at, label) {
        const el = $('#run-pct');
        const from = Number(el.textContent) || 0;
        const to = Math.round((at / STAGES.length) * 100);
        const t0 = performance.now();
        const tick = (/** @type {number} */ now) => {
            const p = Math.min(1, (now - t0) / 500);
            el.textContent = String(Math.round(from + (to - from) * (1 - Math.pow(1 - p, 3))));
            if (p < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
        $('#run-now').textContent = label;
    }

    /**
     * A stage outlives its request: a gateway drops the answer after a minute or so, and the next ask is told the
     * stage is busy until it ends.
     * @param {string} stage
     */
    async function ask(stage) {
        const started = Date.now();
        const label = $('#run-now');
        const clock = setInterval(() => {
            const s = Math.round((Date.now() - started) / 1000);
            if (s >= 8) label.textContent = boot.t.stages[stage] + '. ' + fill(boot.t.slow, { time: Math.floor(s / 60) + '\u2236' + String(s % 60).padStart(2, '0') });
        }, 1000);
        try {
            for (let lost = 0; ; ) {
                const res = await post(boot.routes.run + '/' + stage, payload(stage));
                if (!res.busy && !res.lost && !res.more) return res;
                if (res.more) continue;
                if (res.lost && ++lost > 8) return res;
                if (Date.now() - started > 15 * 60000) return { ok: false, message: boot.t.lost };
                await new Promise((r) => setTimeout(r, 3000));
            }
        } finally {
            clearInterval(clock);
        }
    }

    const KEPT = { email: 'you-email', login: 'you-login', site_name: 'you-site', site_url: 'you-url', server: 'srv-input' };
    /** What was answered, for a page reloaded in the middle of the install; passwords and the Steam key are not kept. */
    function keep() {
        /** @type {Record<string, string>} */
        const all = { ...answers(), steam_key: '' };
        Object.entries(KEPT).forEach(([key, id]) => (all[key] = field(id).value.trim()));
        memo.set('kept', JSON.stringify(all));
    }

    async function install() {
        if (running) return;
        running = true;
        keep();
        // New database answers undo the stages that were built on the old ones.
        if (S.dbDirty) {
            ['database', 'schema', 'tables'].forEach((stage) => done.includes(stage) && done.splice(done.indexOf(stage), 1));
            S.dbDirty = false;
        }
        const title = $('#run-title');
        title.textContent = title.dataset.running || '';
        $('[data-step="run"] .lead').hidden = false;
        $('#run-state').hidden = true;
        $('#run-actions').hidden = true;
        $$('#stages li').forEach((li) => (li.className = done.includes(li.dataset.stage || '') ? 'is-done' : ''));
        /** @type {any} */
        let last = {};

        for (const stage of STAGES) {
            const row = $(`#stages [data-stage="${stage}"]`);
            meter(STAGES.indexOf(stage), boot.t.stages[stage]);
            paint(Math.max(0, STAGES.indexOf(stage) - 1));
            // The account is the one stage that can be re-run with new answers; the rest ran once.
            if (done.includes(stage) && !(stage === 'account' && field('you-pass').value)) continue;
            row.className = 'is-run';
            const started = Date.now();
            const res = await ask(stage);
            // A stage that answers at once still shows for a moment, so the list reads as progress.
            await new Promise((r) => setTimeout(r, Math.max(0, 450 - (Date.now() - started))));

            if (!res.ok) {
                row.className = 'is-failed';
                title.textContent = title.dataset.failed || '';
                // «Usually under a minute» is no longer true of a stopped install.
                $('[data-step="run"] .lead').hidden = true;
                state($('#run-state'), 'bad', res.message || boot.t.lost);
                $('#run-actions').hidden = false;
                const fix = /** @type {HTMLElement} */ ($('[data-fix]'));
                fix.hidden = !res.step;
                fix.dataset.goto = res.step || '';
                // The database does not answer: the owner's password reopens it.
                if (res.field === 'owner_password') $('#db-owner-field').hidden = false;
                running = false;
                return;
            }
            row.className = 'is-done';
            // Another database: nothing built in the first one counts.
            if (res.reset) done.length = 0;
            if (res.csrf) boot.csrf = res.csrf;
            if (!done.includes(stage)) done.push(stage);
            last = { ...last, ...res };
        }

        meter(STAGES.length, '');
        running = false;
        finish(last);
    }

    /** @param {any} res what the stages answered: sign-in, starter and the admin address */
    function finish(res) {
        memo.set('kept', '');
        const s = starter();
        $('#done-title').textContent = boot.t.ready;
        const lead = $('#done-lead');
        lead.textContent = fill(boot.t.done, { name: field('you-site').value.trim() }) + '. ' + ((res.signed_in ? lead.dataset.in : lead.dataset.out) || '');
        if (res.admin) $('#done-admin').setAttribute('href', res.admin);
        linked(res);
        if (res.applied && s) {
            const studio = $('#done-studio');
            studio.hidden = false;
            if (res.studio) studio.setAttribute('href', res.studio);
            // A published starter is the site itself; one that stayed a draft still waits for «Publish».
            if (res.published) {
                const site = $('#done-site');
                site.hidden = false;
                if (res.site) site.setAttribute('href', res.site);
                $('#done-admin').classList.add('btn--quiet');
            } else {
                const draft = $('#done-draft');
                draft.hidden = false;
                draft.textContent = fill(boot.t.draft, { game: s.label });
            }
        }
        // The admin answers 404 to a visitor who is not signed in; the site is where the sign-in is.
        if (!res.signed_in) {
            const site = $('#done-site');
            site.hidden = false;
            if (res.site) site.setAttribute('href', res.site);
            $('#done-admin').hidden = true;
            $('#done-studio').hidden = true;
        }
        setTimeout(() => go('done'), 500);
    }

    $('[data-retry]').addEventListener('click', install);
    S.hooks.run = install;
    S.hooks.done = () => {
        guides();
        paint();
    };

    /* Requirements: re-asked on demand; the page reloads into the wizard once they pass. */
    $('[data-recheck]').addEventListener('click', async () => {
        state($('#check-state'), 'busy', boot.t.checking);
        const res = await post(boot.routes.check, {});
        if (res.ok) return location.reload();
        state($('#check-state'), 'bad', boot.t.still);
    });

    if (memo.get('kept')) {
        /** @type {Record<string, string>} */
        const kept = JSON.parse(memo.get('kept'));
        S.kept = kept;
        Object.entries(KEPT).forEach(([key, id]) => kept[key] && (field(id).value = kept[key]));
        const played = document.querySelector(`#games input[value="${CSS.escape(kept.game || '')}"]`);
        if (played instanceof HTMLInputElement) played.checked = true;
        // The answers are all here: the one step that asks for a password again leads straight back to the install.
        S.hooks.after = () => (S.current === S.wizard && (S.current === 'you' || (S.current === 'db' && done.includes('account') && boot.signedIn)) ? 'run' : '');
    }

    // Recommendations alone open the check once per tab, and only before any stage ran.
    document.getElementById('check-next')?.addEventListener('click', () => {
        memo.set('advice', '1');
        S.wizard = 'db';
        go('db');
    });
    // The connection on record does not answer: the database step is where the owner points the site elsewhere.
    if (boot.dbLost) boot.resume = false;
    const advise = boot.advice && !done.length && !memo.get('advice');
    // A resumed install opens on the first step whose answers are still wanted: what a finished stage asked is settled.
    S.wizard = !boot.ok || advise ? 'check' : !done.includes('database') || boot.dbLost ? 'db' : !done.includes('account') || !boot.signedIn ? 'you' : S.kept ? 'run' : !done.includes('starter') ? 'game' : !done.includes('extras') ? 'key' : 'run';
    intro(!memo.get('lang') ? 'lang' : !memo.get('host') ? 'host' : S.wizard);
})();
