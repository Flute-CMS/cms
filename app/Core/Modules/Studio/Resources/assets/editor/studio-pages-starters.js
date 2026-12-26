// @ts-check
/**
 * «Из шаблона» in the new-page dialog: the starters on the left, on the right a picture of the chosen one's page, then what
 * will be created or replaced, each page a tick. The picture is in this site's theme unless the starter's own is ticked.
 * Pages that would replace an existing draft start unticked: replacing is a choice, never a default.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.pageStarters) return;

    var doc = global.document;
    var P = S.pages;
    var WIDTH = 1280;

    /** @param {() => void} sync called whenever the button's label or readiness may change */
    function pane(sync) {
        var root = P.make('div', 'studio-starters-pane');
        var list = P.make('div', 'studio-starters');
        var side = P.make('div', 'studio-starters__side');
        var shot = P.make('div', 'studio-starters__shot');
        var caption = P.make('p', 'studio-form__title');
        var frame = /** @type {HTMLIFrameElement} */ (P.make('iframe'));
        var plan = P.make('div', 'studio-form studio-starters__plan');
        var hint = P.make('p', 'studio-starters__empty', S.t('pages.starter_hint'));
        /** @type {any} */
        var picked = null;
        /** @type {HTMLInputElement | null} */
        var publishBox = null;
        /** @type {HTMLInputElement | null} */
        var themeBox = null;
        var note = P.make('p', 'studio-starters__note');
        var refusal = P.make('p', 'studio-starters__refusal');
        var shownRole = '';

        refusal.setAttribute('role', 'alert');
        root.hidden = true;
        list.setAttribute('role', 'radiogroup');
        list.setAttribute('aria-label', S.t('pages.starter'));
        frame.tabIndex = -1;
        frame.setAttribute('aria-hidden', 'true');
        frame.addEventListener('load', function () { shot.setAttribute('data-ready', ''); });
        shot.append(frame);
        shot.hidden = true;
        caption.hidden = true;
        side.append(caption, shot, hint, plan);
        (S.boot.starters || []).forEach(function (/** @type {any} */ entry) {
            var row = P.make('label', 'studio-starter');
            var radio = /** @type {HTMLInputElement} */ (P.make('input'));
            var text = P.make('span', 'studio-starter__text');

            radio.type = 'radio';
            radio.name = 'starter';
            radio.value = entry.key;
            radio.className = 'studio-starter__radio';
            radio.addEventListener('change', function () { load(entry); });
            text.append(P.make('span', 'studio-starter__name', entry.label));
            if (entry.hint) text.append(P.make('span', 'studio-starter__hint', entry.hint));
            row.append(radio, text);
            list.append(row);
        });
        root.append(list, side);

        function roles() {
            return Array.from(plan.querySelectorAll('[data-studio-role]')).filter(function (row) {
                return /** @type {HTMLInputElement} */ (row.querySelector('input')).checked;
            }).map(function (row) { return /** @type {string} */ (row.getAttribute('data-studio-role')); });
        }

        /** The first ticked page is the one pictured. */
        function preview() {
            var role = roles()[0] || (picked && picked.pages[0] ? picked.pages[0].role : '');
            var row = picked && picked.pages.find(function (/** @type {any} */ p) { return p.role === role; });

            var look = themeBox && themeBox.checked ? '' : 'look=site&';

            if (!row || role + look === shownRole) return;
            shownRole = role + look;
            shot.removeAttribute('data-ready');
            shot.hidden = false;
            caption.hidden = false;
            caption.textContent = S.t('pages.preview_of', { name: row.title });
            shot.style.setProperty('--studio-starter-zoom', String(shot.clientWidth / WIDTH || 0.4));
            frame.title = caption.textContent;
            frame.src = '/_studio/starter/' + encodeURIComponent(picked.key) + '?' + look + 'role=' + encodeURIComponent(role);
        }

        function change() {
            note.textContent = S.t(themeBox && themeBox.checked ? 'pages.starter_note_theme' : 'pages.starter_note');
            preview();
            sync();
        }

        /** @param {any} entry */
        function load(entry) {
            picked = null;
            publishBox = null;
            themeBox = null;
            shownRole = '';
            plan.replaceChildren();
            hint.hidden = true;
            sync();
            S.wire.call('studio.starters', 'pending', { key: entry.key }).then(function (answer) {
                var state = answer.events['studio:starters.state'];

                if (!answer.ok || !state || state.key !== entry.key || state.status !== 'plan') {
                    if (answer.ok) plan.append(P.make('p', 'studio-starters__empty', S.t('pages.errors.starter_failed')));
                    return;
                }
                picked = state;
                picked.label = entry.label;
                plan.append(P.make('p', 'studio-form__title', S.t('pages.starter_pick')));
                state.pages.forEach(function (/** @type {any} */ row) {
                    var note = P.url(row.slug) + ' · ' + (row.page ? S.t('pages.replaces', { name: row.name }) : S.t('pages.plan_new'));
                    var missing = row.missing || [];

                    if (missing.length) note += ' · ' + S.t('pages.missing', { blocks: missing.join(', ') });
                    var box = P.check(row.title, !row.page, note);

                    box.setAttribute('data-studio-role', row.role);
                    if (row.page) box.setAttribute('data-studio-replaces', '');
                    box.addEventListener('change', change);
                    plan.append(box);
                });
                if (state.theme) {
                    var theme = P.check(S.t('pages.starter_theme'), false, S.t('pages.starter_theme_hint'));

                    themeBox = /** @type {HTMLInputElement} */ (theme.querySelector('input'));
                    themeBox.addEventListener('change', change);
                    plan.append(theme);
                }
                plan.append(note);
                if (state.publish) {
                    var publish = P.check(S.t('pages.publish_now'), false, S.t('pages.publish_hint'));

                    publishBox = /** @type {HTMLInputElement} */ (publish.querySelector('input'));
                    publishBox.addEventListener('change', sync);
                    plan.append(publish);
                }
                S.motion.stagger(plan.children);
                change();
            });
        }

        /** Says exactly what the press does: how many pages are created, how many replaced, whether they go live. */
        function label() {
            var chosen = roles();
            var old = picked ? chosen.filter(function (role) { return picked.pages.some(function (/** @type {any} */ p) { return p.role === role && p.page; }); }).length : 0;
            var fresh = chosen.length - old;
            var count = function (/** @type {number} */ n) { return S.plural(n, 'pages.pages_count'); };

            if (!picked) return S.t('pages.apply_choose');
            if (!chosen.length) return S.t('pages.apply_none');
            if (publishBox && publishBox.checked) return S.t('pages.apply_publish', { count: count(chosen.length) });
            if (old && fresh) return S.t('pages.apply_both', { new: count(fresh), old: count(old) });

            return S.t(old ? 'pages.apply_replace' : 'pages.apply_new', { count: count(old || fresh) });
        }

        function apply() {
            var chosen = roles();

            refusal.remove();

            return S.wire.call('studio.starters', 'apply', {
                key: picked.key,
                roles: chosen,
                theme: themeBox && themeBox.checked ? '1' : '0',
                publish: publishBox && publishBox.checked ? '1' : '0',
            }).then(function (answer) {
                var state = answer.events['studio:starters.state'] || {};
                var written = state.pages || [];
                var first = written.find(function (/** @type {any} */ p) { return p.role === chosen[0]; }) || written[0];
                var row = first && picked.pages.find(function (/** @type {any} */ p) { return p.role === first.role; });

                if (state.status !== 'applied') {
                    if (state.message) {
                        refusal.textContent = state.message;
                        plan.append(refusal);
                        refusal.scrollIntoView({ block: 'nearest' });
                    }

                    return false;
                }
                // Held back from publishing: a reload would drop the warning before it is read.
                if (state.held && state.held.length) return true;
                P.go(row ? P.url(row.slug) : '/', S.t('pages.starter_done', { name: picked.label }));

                return true;
            });
        }

        return {
            root: root,
            show: function () { if (picked) shot.style.setProperty('--studio-starter-zoom', String(shot.clientWidth / WIDTH || 0.4)); },
            ready: function () { return !!picked && roles().length > 0; },
            label: label,
            apply: apply,
        };
    }

    S.pageStarters = { pane: pane };
})(window);
