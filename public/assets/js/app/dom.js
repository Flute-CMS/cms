// @ts-check

/** @type {WeakMap<Element, {original: string, timer: number}>} */
var flashTimers = new WeakMap();

/**
 * @param {Element} el
 * @param {string} target `textContent` or an attribute name
 * @returns {string}
 */
function readFlashTarget(el, target) {
    return target === 'textContent'
        ? el.textContent || ''
        : el.getAttribute(target) || '';
}

/**
 * @param {Element} el
 * @param {string} target
 * @param {string} value
 * @returns {void}
 */
function writeFlashTarget(el, target, value) {
    if (target === 'textContent') {
        el.textContent = value;
    } else {
        el.setAttribute(target, value);
    }
}

/**
 * Shows `value` for `ms`, then restores what was there before the first flash.
 *
 * @param {Element} el
 * @param {string} target
 * @param {string} value
 * @param {number} ms
 * @returns {void}
 */
function flashText(el, target, value, ms) {
    var pending = flashTimers.get(el);
    if (pending) {
        clearTimeout(pending.timer);
    }

    var original = pending ? pending.original : readFlashTarget(el, target);
    writeFlashTarget(el, target, value);

    flashTimers.set(el, {
        original: original,
        timer: window.setTimeout(function () {
            writeFlashTarget(el, target, original);
            flashTimers.delete(el);
        }, ms),
    });
}

/**
 * @param {string} text
 * @returns {boolean}
 */
function copyWithExecCommand(text) {
    var textArea = document.createElement('textarea');
    textArea.setAttribute('readonly', 'readonly');
    textArea.style.cssText = 'position:fixed;top:0;left:0;width:2em;height:2em;padding:0;border:none;outline:none;box-shadow:none;background:transparent';
    textArea.value = text;

    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();

    var copied = false;
    try {
        copied = document.execCommand('copy');
    } catch (_) {
        copied = false;
    }

    document.body.removeChild(textArea);

    return copied;
}

/**
 * Async Clipboard API is unavailable on plain http and some webviews; execCommand is the fallback.
 *
 * @param {string} text
 * @returns {Promise<boolean>}
 */
function copyToClipboard(text) {
    var value = String(text == null ? '' : text);

    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard
            .writeText(value)
            .then(function () { return true; })
            .catch(function () { return copyWithExecCommand(value); });
    }

    return Promise.resolve(copyWithExecCommand(value));
}

document.addEventListener('click', function (event) {
    if (!(event.target instanceof Element)) return;

    var el = event.target.closest('[data-copy]');
    if (!el) return;

    copyToClipboard(el.getAttribute('data-copy') || '');

    // Server-rendered phrase wins: translate() may still return the key while its cache warms.
    var copiedPhrase =
        el.getAttribute('data-copied') ||
        (typeof translate === 'function' ? translate('def.copied') : 'Copied');
    // A cold cache hands back the key itself; a check mark reads in every language.
    if (copiedPhrase === 'def.copied') copiedPhrase = '✓';

    // Inline confirmation: a tooltip would only repeat the label the control already shows.
    var labelEl = el.querySelector('[data-copy-label]');
    if (labelEl) {
        flashText(labelEl, 'textContent', copiedPhrase, 1200);
    }

    var parent = el.parentElement;
    var tooltipEl = el.hasAttribute('data-tooltip')
        ? el
        : (parent && parent.hasAttribute('data-tooltip') ? parent : null);

    if (tooltipEl) {
        flashText(tooltipEl, 'data-tooltip', copiedPhrase, 1200);
    }
});

/**
 * @returns {string}
 */
function uuidv4() {
    return crypto.randomUUID
        ? crypto.randomUUID()
        : /** @type {string} */ ((String([1e7]) + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, function (/** @type {string} */ c) {
            return (
                Number(c) ^
                (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (Number(c) / 4)))
            ).toString(16);
        }));
}

window.copyToClipboard = copyToClipboard;
window.uuidv4 = uuidv4;
