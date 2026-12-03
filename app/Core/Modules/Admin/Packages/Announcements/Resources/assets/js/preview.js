// @ts-check
(function () {
    /** @param {unknown} s */
    const esc = (s) =>
        String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] || c);

    // Keep in sync with AnnouncementRules::countdown() and the site's announcements.js.
    /** @param {number} seconds @param {Record<string, string>} units @param {string} template @returns {string} */
    function format(seconds, units, template) {
        const s = Math.max(0, seconds);
        /** @type {Array<[string, number]>} */
        const parts = [['d', Math.floor(s / 86400)], ['h', Math.floor((s % 86400) / 3600)], ['m', Math.floor((s % 3600) / 60)], ['s', s % 60]];
        let first = parts.findIndex((p) => Number(p[1]) > 0);
        if (first < 0) first = 3;
        const out = [`${parts[first][1]} ${units[parts[first][0]]}`];
        const next = parts[first + 1];
        if (next && Number(next[1]) > 0) out.push(`${next[1]} ${units[next[0]]}`);
        return template.replace(':time', out.join(' '));
    }

    /** Translatable fields post `name` or `name[<locale>]`: prefer the language on screen. */
    /** @param {HTMLFormElement} form @param {string} name @returns {string} */
    function text(form, name) {
        const plain = /** @type {HTMLInputElement|null} */ (form.querySelector(`[name="${name}"]`));
        if (plain) return plain.value.trim();
        const panes = Array.from(form.querySelectorAll(/** @type {string} */ (`[name^="${name}["]`))).map((el) => /** @type {HTMLInputElement} */ (el));
        const visible = panes.find((el) => el.offsetParent !== null && el.value.trim() !== '');
        const any = panes.find((el) => el.value.trim() !== '');
        return (visible || any)?.value.trim() || '';
    }

    /** @param {HTMLFormElement} form @param {string} name @returns {string} */
    function checked(form, name) {
        const el = /** @type {HTMLInputElement|null} */ (form.querySelector(`[name="${name}"]:checked`) || form.querySelector(`input[type=hidden][name="${name}"]`));
        return el ? el.value : '';
    }

    /** Icon fields keep the drawn SVG of the picked icon in their own preview. */
    /** @param {HTMLFormElement} form @param {string} name @returns {string} */
    function icon(form, name) {
        const field = form.querySelector(`[data-field="${name}"]`);
        const value = /** @type {HTMLInputElement|null} */ (field?.querySelector('[data-flute-icon-value]'))?.value || '';
        return value ? field?.querySelector('[data-flute-icon-preview]')?.innerHTML || '' : '';
    }

    /**
     * @typedef {{ label: string, style: string, icon: string }} AnnButton
     * @typedef {{ type: string, style: string, title: string, text: string, countdown: string, image: string, icon: string, buttons: AnnButton[], linked: boolean, dismissible: boolean }} AnnPreview
     */

    /** @param {HTMLFormElement} form @returns {AnnButton[]} */
    function buttons(form) {
        return [['button', 'primary'], ['secondary_button', 'secondary']]
            .filter(([name]) => (/** @type {HTMLInputElement|null} */ (form.querySelector(`[name="${name}_url"]`))?.value.trim() || '') !== '')
            .map(([name, style]) => ({ label: text(form, `${name}_label`), style: checked(form, `${name}_style`) || style, icon: icon(form, `${name}_icon`) }))
            .filter((b) => b.label !== '');
    }

    /** @param {AnnButton[]} list @param {string} extra @returns {string} */
    function buttonsHtml(list, extra) {
        return list.map((b) => `<span class="site-announce__button site-announce__button--${esc(b.style)}${extra}">${b.icon}<span>${esc(b.label)}</span></span>`).join('');
    }

    /** @param {HTMLFormElement} form @param {HTMLElement} root @returns {AnnPreview} */
    function read(form, root) {
        const d = root.dataset;
        const at = (/** @type {HTMLInputElement|null} */ (form.querySelector('[name="countdown_at"]'))?.value || '').match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/);
        const ts = at ? Date.UTC(+at[1], +at[2] - 1, +at[3], +at[4], +at[5]) / 1000 - Number(d.offset || 0) : 0;
        const left = ts - Math.floor(Date.now() / 1000);
        const after = text(form, 'after_text');
        const image = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="image"]'))?.value || '';
        const list = buttons(form);
        return {
            type: checked(form, 'type') || 'bar',
            style: checked(form, 'style') || 'neutral',
            title: text(form, 'title'),
            text: ts && left <= 0 && after ? after : text(form, 'text') || d.sample || '',
            countdown: ts && left > 0 ? format(left, JSON.parse(d.units || '{}'), d.template || ':time') : '',
            image: image ? (/^https?:\/\//.test(image) ? image : `${(d.base || '').replace(/\/$/, '')}/${image.replace(/^\//, '')}`) : '',
            icon: image ? '' : icon(form, 'icon'),
            buttons: list,
            linked: list.length === 0 && (/** @type {HTMLInputElement|null} */ (form.querySelector('[name="url"]'))?.value.trim() || '') !== '',
            dismissible: (/** @type {HTMLInputElement|null} */ (form.querySelector('[name="dismissible"][type=checkbox]')) || { checked: true }).checked,
        };
    }

    /** @param {AnnPreview} a @param {string} close @returns {string} */
    function bar(a, close) {
        return `<div class="container site-announce-wrap"><div class="site-announce site-announce--${esc(a.style)}${a.linked ? ' site-announce--linked' : ''}">`
            + (a.image ? `<img class="site-announce__image" src="${esc(a.image)}" alt="" width="32" height="32">` : '')
            + (a.icon ? a.icon.replace('<svg', '<svg class="site-announce__icon"') : '')
            + '<p class="site-announce__body">'
            + (a.title ? `<strong class="site-announce__title">${esc(a.title)}</strong>` : '')
            + `<span class="site-announce__text">${esc(a.text)}</span>`
            + (a.countdown ? `<span class="site-announce__countdown">${esc(a.countdown)}</span>` : '')
            + '</p>'
            + (a.buttons.length ? `<div class="site-announce__actions">${buttonsHtml(a.buttons, '')}</div>` : '')
            + (a.dismissible ? `<span class="site-announce__close" aria-label="${esc(close)}">${closeIcon}</span>` : '')
            + '</div></div>';
    }

    /** @param {AnnPreview} a @returns {string} */
    function popup(a) {
        return `<div class="ann-preview__dialog site-announce-popup site-announce-popup--${esc(a.style)}">`
            + (a.title ? `<p class="ann-preview__dialog-title">${esc(a.title)}</p>` : '')
            + (a.image ? `<img class="site-announce-popup__image" src="${esc(a.image)}" alt="">` : '')
            + (a.icon ? a.icon.replace('<svg', '<svg class="site-announce-popup__icon"') : '')
            + `<p class="site-announce-popup__text">${esc(a.text)}</p>`
            + (a.countdown ? `<p class="site-announce-popup__countdown">${esc(a.countdown)}</p>` : '')
            + (a.buttons.length ? `<div class="site-announce-popup__actions">${buttonsHtml(a.buttons, ' site-announce-popup__button')}</div>` : '')
            + '</div>';
    }

    let closeIcon = '';

    /** @param {HTMLElement} root */
    function bind(root) {
        if (root.dataset.bound) return;
        root.dataset.bound = '1';
        const form = document.querySelector('form [data-field="text"]')?.closest('form');
        if (!form) return;
        closeIcon = root.querySelector('.site-announce__close svg')?.outerHTML || closeIcon || '×';
        const draw = () => {
            if (!root.isConnected) return;
            const a = read(form, root);
            root.querySelectorAll('[data-ann-slot]').forEach((slot) => {
                slot.innerHTML = a.type === 'popup' ? popup(a) : bar(a, root.dataset.close || '');
            });
        };
        let queued = 0;
        const schedule = () => {
            cancelAnimationFrame(queued);
            queued = requestAnimationFrame(draw);
        };
        form.addEventListener('input', schedule);
        form.addEventListener('change', schedule);
        // The media picker and date picker set values without events of their own.
        const timer = setInterval(() => (root.isConnected ? schedule() : clearInterval(timer)), 1000);
        draw();
    }

    const scan = () => document.querySelectorAll('[data-ann-preview]').forEach((el) => bind(/** @type {HTMLElement} */ (el)));
    scan();
    if (window.__fluteAnnPreview) return;
    window.__fluteAnnPreview = true;
    document.addEventListener('htmx:afterSettle', scan);
})();
