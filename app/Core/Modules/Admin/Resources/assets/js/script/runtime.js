// @ts-check
// The kit's [data-reduce-motion="true"] rules are inert unless something sets the
// attribute; the public side does it in flute-ui.js, the admin does it here.
(function syncReduceMotion() {
    var mq = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
    if (!mq) {
        return;
    }
    var apply = function () {
        document.documentElement.setAttribute('data-reduce-motion', mq.matches ? 'true' : 'false');
    };
    apply();
    if (mq.addEventListener) {
        mq.addEventListener('change', apply);
    } else if (mq.addListener) {
        mq.addListener(apply);
    }
})();

// The kit reads X-Toasts on htmx:afterRequest itself; this copy only serves the
// Yoyo-Redirect path below, and flags the xhr so the kit does not show it twice.
/** @param {FluteAdminHtmxEvent} evt */
function handleToasts(evt) {
    evt.detail.xhr.__fluteToastsRead = true;
    const toastsHeader = evt.detail.xhr.getResponseHeader('X-Toasts');
    if (toastsHeader) {
        try {
            const toasts = /** @type {Record<string, unknown>[]} */ (JSON.parse(toastsHeader));
            toasts.forEach(displayToast);
        } catch (e) {
            console.error('Failed to parse toasts header:', e);
        }
    }
}

// Legacy screens share the kit toast (window.ToastKit, loaded as a module); the
// queue covers a toast raised before that module has run.
/** @param {Record<string, unknown>} toast */
function displayToast(toast) {
    if (window.ToastKit) {
        return window.ToastKit.show(toast);
    }
    (window.__fluteToasts = window.__fluteToasts || []).push(toast);
    return null;
}

/** @type {NonNullable<typeof htmx>} */ (htmx).on('htmx:beforeSwap', (e) => {
    const evt = /** @type {FluteAdminHtmxEvent} */ (e);
    const status = evt.detail.xhr.status;
    if ([400, 403, 404, 422, 500].includes(status)) {
        const isDebugException =
            evt.detail.xhr?.getResponseHeader('X-Flute-Debug-Exception') === '1';
        if (isDebugException) {
            evt.detail.shouldSwap = false;
            evt.detail.isError = false;
            const html = evt.detail.xhr?.responseText || '';
            if (html && window.FluteUI && typeof window.FluteUI.showDebugException === 'function') {
                window.FluteUI.showDebugException(html);
            } else if (html && typeof window.__fluteShowDebugException === 'function') {
                window.__fluteShowDebugException(html);
            }
            return;
        }
        evt.detail.shouldSwap = true;
        evt.detail.isError = false;
    }
});

window.addEventListener('htmx:configRequest', (e) => {
    const evt = /** @type {FluteAdminHtmxEvent} */ (e);
    const csrfToken = /** @type {FluteBridge} */ (window.Flute).csrf();
    if (csrfToken) {
        evt.detail.headers['X-CSRF-Token'] = csrfToken;
    }
});

window.addEventListener('htmx:afterOnLoad', (e) => {
    const evt = /** @type {FluteAdminHtmxEvent} */ (e);
    const newToken = evt.detail.xhr?.getResponseHeader('X-CSRF-Token');
    if (newToken) {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', newToken);
        }
    }
});

// Yoyo redirects go through htmx boost so toasts show before navigating.
window.addEventListener('htmx:beforeOnLoad', (e) => {
    const evt = /** @type {FluteAdminHtmxEvent} */ (e);
    const xhr = evt.detail.xhr;
    const redirectUrl = xhr.getResponseHeader('Yoyo-Redirect');
    if (!redirectUrl || !redirectUrl.startsWith('/admin')) return;

    handleToasts(evt);

    // Prevent Yoyo's window.location redirect
    const origGetHeader = xhr.getResponseHeader.bind(xhr);
    xhr.getResponseHeader = (/** @type {string} */ name) => {
        if (name === 'Yoyo-Redirect' || name === 'X-Toasts') return null;
        return origGetHeader(name);
    };

    // Navigate via htmx boost (include HX-Boosted so server sends breadcrumb OOB swap)
    /** @type {NonNullable<typeof htmx>} */ (htmx).ajax('GET', redirectUrl, {
        target: '#main',
        swap: 'morph:outerHTML transition:true',
        headers: { 'HX-Boosted': 'true' },
    });
});

// A back/forward target that now fails would leave stale content under the new URL; reload instead.
/** @type {NonNullable<typeof htmx>} */ (htmx).on('htmx:historyCacheMissLoadError', () => window.location.reload());

// Drop htmx history cache so back-navigation reloads the tab fresh.
window.addEventListener('htmx:pushedIntoHistory', (evt) => {
    try {
        localStorage.removeItem('htmx-history-cache');
    } catch (e) {}
});

window.addEventListener('delayed-redirect', function (event) {
    const { url, delay } = /** @type {CustomEvent<{ url?: unknown, delay?: number }>} */ (event).detail;
    const safeUrl = String(url || '');
    if (safeUrl && delay && /^(https?:\/\/|\/(?![\/\\]))/.test(safeUrl)) {
        setTimeout(() => {
            window.location.href = safeUrl;
        }, delay);
    }
});

document.addEventListener('click', function (e) {
    const trigger =
        e.target instanceof Element
            ? e.target.closest('[data-modal-close]')
            : null;
    if (!trigger) return;

    e.preventDefault();
    const modalAttr = trigger.getAttribute('data-modal-close');
    const modalId = modalAttr
        ? modalAttr.replace('#', '')
        : trigger.closest('.modal')?.getAttribute('id');
    if (modalId) {
        closeModal(modalId);
    }
});

window.addEventListener('switch-theme', function (event) {
    const theme = /** @type {CustomEvent<{ theme?: string }>} */ (event).detail.theme;
    if (theme) {
        applyTheme(theme);
        setCookie('theme', theme, 365);
    }
});

