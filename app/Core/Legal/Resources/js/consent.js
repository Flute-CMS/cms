// @ts-check
// Cookie consent runtime: window.flute.consent + activation of @consent-deferred scripts.
(function () {
    var script = /** @type {HTMLScriptElement | null} */ (document.currentScript);
    var enabled = !script || script.dataset.enabled !== '0';
    var COOKIE = 'flute_consent';
    var MAX_AGE = 60 * 60 * 24 * 365;

    var logUrl = script ? script.dataset.log || '' : '';

    /** Cookie value is `all` / `necessary`, plus `.<visitor id>` once the choice was journaled. */
    function parts() {
        var match = document.cookie.match(/(?:^|;\s*)flute_consent=([^;]*)/);

        return (match ? decodeURIComponent(match[1]) : '').split('.');
    }

    function value() {
        var raw = parts()[0];

        return raw === 'all' || raw === 'necessary' ? raw : null;
    }

    function visitor() {
        var known = parts()[1] || '';
        if (/^[a-f0-9]{32}$/.test(known)) {
            return known;
        }

        var bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);

        return Array.prototype.map
            .call(bytes, function (/** @type {number} */ b) {
                return ('0' + b.toString(16)).slice(-2);
            })
            .join('');
    }

    /** @param {string} category */
    function has(category) {
        return !enabled || category === 'necessary' || value() === 'all';
    }

    /** @param {ParentNode} [root] */
    function activate(root) {
        (root || document).querySelectorAll('script[type="text/plain"][data-consent]').forEach(function (node) {
            var category = node.getAttribute('data-consent') || '';
            if (!has(category)) {
                return;
            }

            var live = document.createElement('script');
            Array.prototype.forEach.call(node.attributes, function (/** @type {Attr} */ attr) {
                if (attr.name !== 'type' && attr.name !== 'data-consent') {
                    live.setAttribute(attr.name, attr.value);
                }
            });
            // The parsed attribute is blanked by the browser; the property still holds the page's nonce.
            live.nonce = /** @type {HTMLScriptElement} */ (node).nonce || (window.Flute && window.Flute.nonce) || '';
            live.text = node.textContent || '';
            node.replaceWith(live);
        });
    }

    /**
     * The journal is behind csrf. An expired token answers 403 with a fresh one: replay once.
     *
     * @param {string} choice
     * @param {string} id
     * @param {boolean} retry
     * @param {string} [token]
     */
    function journal(choice, id, retry, token) {
        var meta = document.querySelector('meta[name="csrf-token"]');

        fetch(logUrl, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': token || (meta && meta.getAttribute('content')) || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: new URLSearchParams({ choice: choice, visitor: id }),
        })
            .then(function (response) {
                var fresh = response.headers.get('X-CSRF-Token');
                if (response.status === 403 && retry && fresh) {
                    journal(choice, id, false, fresh);
                }
            })
            .catch(function () {});
    }

    function banner() {
        return /** @type {HTMLElement | null} */ (document.querySelector('[data-cookie-consent]'));
    }

    // Styles key on this attribute: `html:has(…)` restyles the whole page on every DOM change.
    // "covered" while a kit dialog is open over the notice.
    function markNotice() {
        var el = banner();
        var root = document.documentElement;
        if (!el || el.hidden) {
            root.removeAttribute('data-cookie-notice');
            dialogs.disconnect();

            return;
        }
        var state = document.querySelector('dialog[data-overlay][open]') ? 'covered' : 'shown';
        // Even the same value would restyle the page.
        if (root.getAttribute('data-cookie-notice') !== state) {
            root.setAttribute('data-cookie-notice', state);
        }
        dialogs.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['open'] });
    }

    var dialogs = new MutationObserver(markNotice);

    /** @param {'all' | 'necessary'} choice */
    function set(choice) {
        if (choice !== 'all' && choice !== 'necessary') {
            return;
        }

        var secure = location.protocol === 'https:' ? '; Secure' : '';
        var id = visitor();
        document.cookie = COOKIE + '=' + choice + '.' + id + '; Max-Age=' + MAX_AGE + '; Path=/; SameSite=Lax' + secure;

        if (enabled && logUrl) {
            journal(choice, id, true);
        }

        var el = banner();
        if (el) {
            el.hidden = true;
        }
        markNotice();

        activate();
        document.dispatchEvent(new CustomEvent('flute:consent', { detail: { value: choice } }));
    }

    /**
     * @param {string} category
     * @param {() => void} callback
     */
    function onGranted(category, callback) {
        if (has(category)) {
            callback();

            return;
        }

        document.addEventListener('flute:consent', function listener() {
            if (has(category)) {
                document.removeEventListener('flute:consent', listener);
                callback();
            }
        });
    }

    function init() {
        var el = banner();
        if (el && enabled && value() === null) {
            el.hidden = false;
        }
        markNotice();

        activate();
    }

    window.flute = window.flute || {};
    window.flute.consent = { enabled: enabled, value: value, has: has, set: set, onGranted: onGranted };

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target.closest('[data-consent-choice]') : null;
        if (target) {
            set(/** @type {'all' | 'necessary'} */ (target.getAttribute('data-consent-choice')));
        }
    });

    document.addEventListener('htmx:afterSettle', function () {
        activate();
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
