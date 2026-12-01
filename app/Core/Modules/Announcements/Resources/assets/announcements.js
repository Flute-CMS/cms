// @ts-check
// Site announcements: countdown, schedule end, dismiss memory, pop-up triggers.
// Loaded only on pages where the server rendered one; htmx swaps re-scan.

const COOKIE = 'flute_announce';
const SESSION_KEY = 'flute_announce_session';
const now = () => Math.floor(Date.now() / 1000);
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function tokens() {
    const m = document.cookie.match(/(?:^|; )flute_announce=([^;]*)/);
    return m ? decodeURIComponent(m[1]).split('.').filter(Boolean) : [];
}

/** @param {HTMLElement} root @param {string} token @param {string} scope */
function remember(root, token, scope) {
    const id = token.split('-')[0];
    const list = tokens().filter((t) => t.split('-')[0] !== id).concat(token).slice(-30);
    document.cookie = `${COOKIE}=${encodeURIComponent(list.join('.'))}; path=/; max-age=31536000; samesite=lax`;

    const url = root.dataset.dismissUrl;
    if (scope !== 'user' || !url) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    fetch(url.replace('{id}', id), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(() => {});
}

/**
 * Mirrors AnnouncementRules::countdown(): the two biggest units.
 * @param {number} seconds @param {Record<string, string>} units @param {string} template
 */
export function format(seconds, units, template) {
    const s = Math.max(0, seconds);
    /** @type {Array<[string, number]>} */
    const parts = [
        ['d', Math.floor(s / 86400)],
        ['h', Math.floor((s % 86400) / 3600)],
        ['m', Math.floor((s % 3600) / 60)],
        ['s', s % 60],
    ];
    let first = parts.findIndex((p) => p[1] > 0);
    if (first < 0) first = 3;
    const out = [`${parts[first][1]} ${units[parts[first][0]]}`];
    const next = parts[first + 1];
    if (next && next[1] > 0) out.push(`${next[1]} ${units[next[0]]}`);

    return template.replace(':time', out.join(' '));
}

/** @param {HTMLElement} bar */
function hideBar(bar) {
    const wrap = /** @type {HTMLElement} */ (bar.closest('.site-announce-wrap') || bar);
    if (reduced()) {
        wrap.remove();
        return;
    }
    wrap.style.height = `${wrap.offsetHeight}px`;
    requestAnimationFrame(() => {
        wrap.classList.add('is-leaving');
        wrap.style.height = '0px';
    });
    wrap.addEventListener('transitionend', () => wrap.remove(), { once: true });
    setTimeout(() => wrap.remove(), 400);
}

/** @param {HTMLElement} el @param {HTMLElement} root @param {() => void} end */
function clock(el, root, end) {
    const at = Number(el.dataset.countdownAt || 0);
    const endsAt = Number(el.dataset.endsAt || 0);
    const out = el.querySelector('[data-site-announce-countdown]');
    const units = JSON.parse(root.dataset.units || '{}');
    const template = root.dataset.template || ':time';
    if (!at && !endsAt) return;

    const step = () => {
        if (!el.isConnected) return clearInterval(timer);
        const t = now();
        if (endsAt && t >= endsAt) {
            clearInterval(timer);
            return end();
        }
        if (!at || !out) return;
        if (at - t > 0) {
            out.textContent = format(at - t, units, template);
            return;
        }
        const after = el.dataset.afterText || '';
        if (!after) {
            clearInterval(timer);
            return end();
        }
        const text = el.querySelector('[data-site-announce-text]');
        if (text) text.textContent = after;
        out.remove();
        if (!endsAt) clearInterval(timer);
    };
    const timer = setInterval(step, 1000);
    step();
}

/** @param {HTMLElement} root @param {HTMLElement} bar */
function initBar(root, bar) {
    clock(bar, root, () => hideBar(bar));
    bar.querySelector('[data-site-announce-dismiss]')?.addEventListener('click', () => {
        remember(root, bar.dataset.siteAnnounce || '', bar.dataset.scope || 'browser');
        hideBar(bar);
    });
}

/** @param {HTMLElement} root @param {HTMLDialogElement} dialog */
function initPopup(root, dialog) {
    const token = dialog.dataset.siteAnnounce || '';
    const frequency = dialog.dataset.frequency;
    const w = /** @type {any} */ (window);
    let session = [];
    try {
        session = JSON.parse(sessionStorage.getItem(SESSION_KEY) || '[]');
    } catch (_) {}
    if (frequency === 'once' && tokens().includes(token)) return;
    if (frequency === 'session' && session.includes(token)) return;

    const show = () => {
        if (!dialog.isConnected || dialog.open || document.querySelector('dialog[open]')) return;
        if (frequency === 'once') remember(root, token, dialog.dataset.scope || 'browser');
        if (frequency === 'session') {
            try {
                sessionStorage.setItem(SESSION_KEY, JSON.stringify(session.concat(token).slice(-30)));
            } catch (_) {}
        }
        w.OverlayKit ? w.OverlayKit.open(dialog.id) : dialog.showModal();
    };

    clock(dialog, root, () => (dialog.open ? w.OverlayKit?.close(dialog.id) : dialog.remove()));

    const trigger = dialog.dataset.trigger;
    if (trigger === 'exit') {
        // Exit intent needs a mouse leaving the top edge; touch screens never see it.
        if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
        const onOut = (/** @type {MouseEvent} */ e) => {
            if (e.relatedTarget || e.clientY > 0) return;
            document.removeEventListener('mouseout', onOut);
            show();
        };
        document.addEventListener('mouseout', onOut);
        return;
    }
    setTimeout(show, trigger === 'delay' ? Number(dialog.dataset.delay || 0) * 1000 : 600);
}

function scan() {
    document.querySelectorAll('[data-site-announce-root]').forEach((node) => {
        const root = /** @type {HTMLElement} */ (node);
        if (root.dataset.bound) return;
        root.dataset.bound = '1';
        const bar = root.querySelector('[data-site-announce-type="bar"]');
        if (bar) initBar(root, /** @type {HTMLElement} */ (bar));
        const dialog = root.querySelector('dialog[data-site-announce-type="popup"]');
        if (dialog) initPopup(root, /** @type {HTMLDialogElement} */ (dialog));
    });
}

scan();
document.addEventListener('htmx:afterSettle', scan);
