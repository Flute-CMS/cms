// @ts-check
/**
 * @param {Element|null} link
 * @returns {boolean}
 */
function isProfileMainLink(link) {
    if (!link || link.tagName.toLowerCase() !== 'a') return false;

    var href = link.getAttribute('href') || '';
    if (!href || href.startsWith('#') || href.startsWith('javascript:')) return false;

    try {
        var urlObj = new URL(href, window.location.origin);
        return urlObj.origin === window.location.origin && urlObj.pathname.startsWith('/profile/');
    } catch (_) {
        return false;
    }
}

/**
 * Own value, or the nearest ancestor's — htmx attributes are inherited.
 *
 * @param {Element} link
 * @param {string} name
 * @returns {string|null}
 */
function inheritedAttribute(link, name) {
    var own = link.getAttribute(name);
    if (own !== null) return own;

    var holder = link.closest('[' + name + ']');

    return holder ? holder.getAttribute(name) : null;
}

/**
 * @param {Element} link
 * @returns {void}
 */
function ensureProfileMainSelect(link) {
    if (!isProfileMainLink(link)) return;

    var effectiveTarget = inheritedAttribute(link, 'hx-target');
    var boostValue = inheritedAttribute(link, 'hx-boost');
    var isBoosted = boostValue === '' || boostValue === 'true';

    if (effectiveTarget === '#main' && isBoosted && !link.getAttribute('hx-select')) {
        link.setAttribute('hx-select', '#main');
    }
}

/**
 * @param {Document|Element|null} root
 * @returns {void}
 */
function normalizeProfileMainLinks(root) {
    if (!root) return;

    if (root instanceof Element && root.matches('a[href]')) {
        ensureProfileMainSelect(root);
    }

    root.querySelectorAll('a[href]').forEach(ensureProfileMainSelect);
}

normalizeProfileMainLinks(document);

document.addEventListener('click', function (event) {
    if (!(event.target instanceof Element)) return;

    var link = event.target.closest('a[href]');
    if (link) {
        ensureProfileMainSelect(link);
    }
}, true);

document.body?.addEventListener('htmx:load', function (event) {
    var customEvent = /** @type {CustomEvent} */ (event);
    normalizeProfileMainLinks(customEvent.detail?.elt || (event.target instanceof Element ? event.target : null));
});

window.isProfileMainLink = isProfileMainLink;
window.ensureProfileMainSelect = ensureProfileMainSelect;
window.normalizeProfileMainLinks = normalizeProfileMainLinks;
