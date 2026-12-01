// @ts-check
// "Generate with AI": previews sanitized variants on dark and light stages in shadow roots, so page CSS never touches them.
(function () {
    'use strict';

    var host = /** @type {Window & { __fluteNickAi?: boolean }} */ (window);
    if (host.__fluteNickAi) return;
    host.__fluteNickAi = true;

    var MAX_COLORS = 3;

    /** @param {Element} box @param {string} sel */
    function q(box, sel) {
        return /** @type {HTMLInputElement|null} */ (box.querySelector(sel));
    }

    /** @param {Element} box @param {string} text @param {boolean} [error] */
    function status(box, text, error) {
        var el = box.querySelector('[data-nick-ai-status]');
        if (!el) return;
        el.textContent = text;
        el.classList.toggle('is-error', !!error);
    }

    /** @param {HTMLElement} host @param {string} css @param {string} name */
    function paint(host, css, name) {
        var root = host.shadowRoot || host.attachShadow({ mode: 'open' });
        var style = document.createElement('style');
        style.textContent = css;
        var span = document.createElement('span');
        span.className = 'nick-style nick-style--ai-preview';
        span.textContent = name;
        root.replaceChildren(style, span);
    }

    /** @param {Element} box */
    function colors(box) {
        return Array.from(box.querySelectorAll('[data-nick-ai-color] input'), function (i) {
            return /** @type {HTMLInputElement} */ (i).value;
        });
    }

    /** @param {Element} box @param {HTMLButtonElement} add */
    function addColor(box, add) {
        var wrap = box.querySelector('[data-nick-ai-colors]');
        if (!wrap || wrap.querySelectorAll('[data-nick-ai-color]').length >= MAX_COLORS) return;
        var chip = document.createElement('span');
        chip.className = 'nick-ai__color';
        chip.setAttribute('data-nick-ai-color', '');
        var input = document.createElement('input');
        input.type = 'color';
        input.value = ['#8b5cf6', '#0ea5e9', '#e0457b'][wrap.querySelectorAll('[data-nick-ai-color]').length];
        input.setAttribute('aria-label', add.getAttribute('aria-label') || '');
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'nick-ai__color-remove';
        remove.textContent = '×';
        remove.setAttribute('aria-label', add.getAttribute('data-remove-label') || '');
        remove.addEventListener('click', function () {
            chip.remove();
            add.hidden = false;
        });
        chip.append(input, remove);
        wrap.insertBefore(chip, add);
        add.hidden = wrap.querySelectorAll('[data-nick-ai-color]').length >= MAX_COLORS;
        input.focus();
    }

    /** @param {HTMLFormElement} form @param {string} name @param {string} value */
    function setField(form, name, value) {
        var field = /** @type {HTMLInputElement|HTMLTextAreaElement|null} */ (form.querySelector('[name="' + name + '"]'));
        if (!field) return;
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /**
     * @param {Element} box
     * @param {Array<{name: string, slug: string, css: string, preview: string, halo: boolean}>} variants
     */
    function render(box, variants) {
        const grid = box.querySelector('[data-nick-ai-grid]');
        const st = box.querySelector('[data-nick-ai-status]');
        if (!grid || !st) return;
        var sample = box.getAttribute('data-sample') || 'Nickname';
        grid.replaceChildren();

        variants.forEach(function (v) {
            var card = document.createElement('button');
            card.type = 'button';
            card.className = 'nick-ai__card';
            card.setAttribute('aria-pressed', 'false');

            var title = document.createElement('span');
            title.className = 'nick-ai__name';
            title.textContent = v.name;
            card.appendChild(title);

            ['dark', 'light'].forEach(function (theme) {
                var stage = document.createElement('span');
                stage.className = 'nick-ai__stage nick-ai__stage--' + theme;
                [sample, 'Player_42'].forEach(function (name) {
                    var host = document.createElement('span');
                    host.className = 'nick-ai__sample';
                    stage.appendChild(host);
                    paint(host, v.preview, name);
                });
                card.appendChild(stage);
            });

            if (v.halo) {
                var note = document.createElement('small');
                note.className = 'nick-ai__note';
                note.textContent = st.getAttribute('data-halo') || '';
                card.appendChild(note);
            }

            card.addEventListener('click', function () {
                var form = box.closest('form');
                if (!form) return;
                grid.querySelectorAll('.nick-ai__card').forEach(function (c) {
                    c.setAttribute('aria-pressed', String(c === card));
                });
                // Own CSS first, or the look controls would rebuild the field over the pick.
                var own = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="look"][value="custom"]'));
                if (own && !own.checked) {
                    own.checked = true;
                    own.dispatchEvent(new Event('change', { bubbles: true }));
                }
                setField(form, 'name', v.name);
                setField(form, 'slug', v.slug);
                setField(form, 'css', v.css);
                box.setAttribute('data-base', v.css);
                status(box, st.getAttribute('data-picked') || '');
                var area = form.querySelector('[name="css"]');
                if (area) area.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            });

            grid.appendChild(card);
        });

        var more = box.querySelector('[data-nick-ai-more]');
        if (more) /** @type {HTMLElement} */ (more).hidden = false;
        status(box, st.getAttribute('data-pick') || '');
    }

    /** @param {Element} box @param {HTMLButtonElement} button @param {boolean} refining */
    function generate(box, button, refining) {
        var prompt = q(box, '[data-nick-ai-prompt]');
        var refine = q(box, '[data-nick-ai-refine]');
        var st = box.querySelector('[data-nick-ai-status]');
        var form = box.closest('form');
        var area = form ? /** @type {HTMLTextAreaElement|null} */ (form.querySelector('[name="css"]')) : null;

        var body = new URLSearchParams();
        body.set('prompt', prompt ? prompt.value.trim() : '');
        colors(box).forEach(function (c) { body.append('colors[]', c); });
        if (refining && refine && refine.value.trim()) {
            body.set('refine', refine.value.trim());
            body.set('base', (area && area.value.trim()) || box.getAttribute('data-base') || '');
        }
        if (!body.get('prompt') && !body.get('refine')) {
            if (prompt) prompt.focus();
            return;
        }

        box.querySelectorAll('[data-nick-ai-go],[data-nick-ai-refine-go]').forEach(function (b) {
            b.setAttribute('aria-busy', b === button ? 'true' : 'false');
            /** @type {HTMLButtonElement} */ (b).disabled = true;
        });
        status(box, st ? st.getAttribute('data-busy') || '' : '');

        fetch(box.getAttribute('data-url') || '', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': window.Flute && window.Flute.csrf ? window.Flute.csrf() : '',
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: body,
        })
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (data) {
                    if (!r.ok || !data.variants) throw new Error(data.error || (r.status === 429 ? '429' : ''));
                    render(box, data.variants);
                });
            })
            .catch(function (e) {
                status(box, (e && e.message && e.message !== '429' ? e.message : '') ||
                    (st ? st.getAttribute('data-failed') || '' : ''), true);
            })
            .finally(function () {
                box.querySelectorAll('[data-nick-ai-go],[data-nick-ai-refine-go]').forEach(function (b) {
                    b.removeAttribute('aria-busy');
                    /** @type {HTMLButtonElement} */ (b).disabled = false;
                });
            });
    }

    document.addEventListener('click', function (e) {
        var t = e.target instanceof Element ? e.target : null;
        var box = t && t.closest('[data-nick-ai]');
        if (!box || !t) return;
        var go = /** @type {HTMLButtonElement|null} */ (t.closest('[data-nick-ai-go]'));
        var refine = /** @type {HTMLButtonElement|null} */ (t.closest('[data-nick-ai-refine-go]'));
        var add = /** @type {HTMLButtonElement|null} */ (t.closest('[data-nick-ai-color-add]'));
        if (go) generate(box, go, false);
        else if (refine) generate(box, refine, true);
        else if (add) addColor(box, add);
    });

    // Enter in the prompt/refine box generates instead of submitting the style form.
    document.addEventListener('keydown', function (e) {
        var t = e.target instanceof Element ? e.target : null;
        if (e.key !== 'Enter' || !t || !t.matches('[data-nick-ai-prompt],[data-nick-ai-refine]')) return;
        e.preventDefault();
        var box = t.closest('[data-nick-ai]');
        var refining = t.matches('[data-nick-ai-refine]');
        var button = box && /** @type {HTMLButtonElement|null} */ (box.querySelector(refining ? '[data-nick-ai-refine-go]' : '[data-nick-ai-go]'));
        if (box && button) generate(box, button, refining);
    });
})();
