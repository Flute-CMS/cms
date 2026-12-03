// @ts-check
/* Entry point: i18n-cache.js loads before it. */

/**
 * @param {TranslationRequest[]} requests
 * @returns {Promise<Map<string, string>>}
 */
async function requestTranslations(requests) {
    /** @type {TranslationRequest[]} */
    var deduped = [];
    var seen = new Set();

    requests.forEach(function (item) {
        if (!item.phrase || seen.has(item.cacheKey)) return;
        seen.add(item.cacheKey);
        deduped.push(item);
    });

    var results = new Map();
    if (!deduped.length) return results;

    // Anchored: a bare includes('admin') also matched visitor URLs like /profile/admin-of-the-year.
    var isAdminPath = /^\/admin(?:\/|$)/.test(window.location.pathname);
    // Studio draft overrides are served only when the request carries the page's studio mode.
    var studio = new URLSearchParams(window.location.search).get('studio');
    var endpoint = isAdminPath ? 'admin/api/translate' : 'api/translate';
    if (studio === '1' || studio === 'canvas') endpoint += '?studio=' + studio;
    var response = await fetch(appUrl(endpoint), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-Token': csrfToken(),
        },
        body: JSON.stringify({
            translations: deduped.map(function (item) {
                return {
                    clientId: item.cacheKey,
                    phrase: item.phrase,
                    replace: item.replace,
                    locale: item.locale,
                };
            }),
        }),
    });

    if (!response.ok) {
        throw new Error('Translation request failed: ' + response.status);
    }

    var payload = await response.json();
    var list = Array.isArray(payload) ? payload : (Array.isArray(payload.result) ? payload.result : []);

    list.forEach(function (/** @type {{ key?: unknown, clientId?: unknown, result?: unknown } | null} */ item) {
        if (!item || typeof item.key !== 'string') return;
        var responseId = typeof item.clientId === 'string' ? item.clientId : '';
        var request = deduped.find(function (entry) {
            return responseId ? entry.cacheKey === responseId : entry.phrase === item.key;
        });
        if (!request || item.result === undefined) return;

        var value = String(item.result);
        setCachedTranslation(request.cacheKey, value);
        results.set(request.cacheKey, value);
    });

    if (results.size) {
        window.dispatchEvent(new CustomEvent('flute:i18n-loaded', { detail: { count: results.size } }));
    }

    return results;
}

/**
 * @param {string} key
 * @param {Record<string, unknown>=} replace
 * @param {string|null=} locale
 * @returns {TranslationRequest}
 */
function createTranslationRequest(key, replace, locale) {
    replace = replace || {};
    locale = locale === undefined ? null : locale;

    return {
        phrase: key,
        replace: replace,
        locale: locale,
        cacheKey: translationCacheKey(key, replace, locale),
    };
}

/**
 * @param {string} key
 * @param {Record<string, unknown>=} replace
 * @param {string|null=} locale
 * @returns {void}
 */
function queueTranslation(key, replace, locale) {
    var request = createTranslationRequest(key, replace, locale);
    if (getCachedTranslation(request.cacheKey) !== null) return;
    if (translationQueuedKeys.has(request.cacheKey)) return;

    translationQueue.push(request);
    translationQueuedKeys.add(request.cacheKey);

    // Scheduled once per batch: re-arming on every call would postpone the flush forever.
    if (!translationFlushTimer) {
        translationFlushTimer = window.setTimeout(processQueue, 30);
    }
}

/**
 * @param {NodeList|Node[]} addedNodes
 * @returns {Element[]}
 */
function collectElementsForTranslation(addedNodes) {
    /** @type {Element[]} */
    var elements = [];
    addedNodes.forEach(function (node) {
        if (node.nodeType === Node.ELEMENT_NODE && node instanceof Element) {
            // Marked pending, not true, so a failed batch can be retried.
            if (node.matches('[data-translate]') && !node.hasAttribute('data-translate-loaded')) {
                node.setAttribute('data-translate-loaded', 'pending');
                elements.push(node);
            }

            node.querySelectorAll('[data-translate]:not([data-translate-loaded])').forEach(function (el) {
                el.setAttribute('data-translate-loaded', 'pending');
                elements.push(el);
            });
        }
    });
    return elements;
}

/**
 * @param {Element} element
 * @param {string} translation
 * @returns {void}
 */
function applyElementTranslation(element, translation) {
    var attribute = element.getAttribute('data-translate-attribute');
    if (attribute) {
        element.setAttribute(attribute, translation);
    } else {
        element.textContent = translation;
    }

    if (element.getAttribute('data-translate-loaded') === 'pending') {
        element.setAttribute('data-translate-loaded', 'true');
    }
}

/**
 * @param {Element} element
 * @returns {Record<string, unknown>}
 */
function parseElementReplacements(element) {
    var raw = element.getAttribute('data-translate-replace');
    if (!raw) return {};

    try {
        var parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
            return parsed;
        }
    } catch (error) {
        console.warn('Invalid data-translate-replace JSON', error);
    }

    return {};
}

/**
 * @param {Element[]} elements
 * @returns {Promise<void>}
 */
async function batchTranslate(elements) {
    /** @type {TranslationRequest[]} */
    var requests = [];
    /** @type {Map<string, Element[]>} */
    var byCacheKey = new Map();

    elements.forEach(function (el) {
        var key = el.getAttribute('data-translate') || '';
        if (!key) return;

        var locale = normalizeLocale(null);
        var replace = parseElementReplacements(el);
        var request = createTranslationRequest(key, replace, locale);
        var cached = getCachedTranslation(request.cacheKey);

        if (cached !== null) {
            applyElementTranslation(el, cached);
            return;
        }

        requests.push(request);
        if (!byCacheKey.has(request.cacheKey)) {
            byCacheKey.set(request.cacheKey, []);
        }
        /** @type {Element[]} */ (byCacheKey.get(request.cacheKey)).push(el);
    });

    if (!requests.length) return;

    try {
        var results = await requestTranslations(requests);
        results.forEach(function (translation, cacheKey) {
            (byCacheKey.get(cacheKey) || []).forEach(function (element) {
                applyElementTranslation(element, translation);
            });
        });
    } catch (error) {
        // Un-mark so the next DOM pass can retry; a stuck pending mark blanks the rest of the visit.
        byCacheKey.forEach(function (list) {
            list.forEach(function (element) {
                if (element.getAttribute('data-translate-loaded') === 'pending') {
                    element.removeAttribute('data-translate-loaded');
                }
            });
        });

        console.error('TRANSLATE ERROR', error);
    }
}

function flushPendingElementTranslations() {
    var elements = Array.from(pendingTranslationElements);
    pendingTranslationElements.clear();

    if (elements.length) {
        batchTranslate(elements);
    }
}

/** @param {NodeList|Node[]} addedNodes */
var updateTranslationsDebounced = function (addedNodes) {
    var elements = collectElementsForTranslation(addedNodes);
    if (elements.length) {
        elements.forEach(function (element) { pendingTranslationElements.add(element); });
        clearTimeout(translationElementFlushTimer);
        translationElementFlushTimer = window.setTimeout(flushPendingElementTranslations, 16);
    }
};

var observerTranslations = new MutationObserver(function (mutations) {
    mutations.forEach(function (mutation) {
        if (mutation.type === 'childList' && mutation.addedNodes.length) {
            updateTranslationsDebounced(mutation.addedNodes);
        }
    });
});

if (document.body) {
    observerTranslations.observe(document.body, {
        childList: true,
        subtree: true,
    });

    updateTranslationsDebounced([document.body]);
}

/**
 * @param {string} key
 * @param {Record<string, unknown>=} replace
 * @param {string|null=} locale
 * @returns {Promise<string>}
 */
async function asyncTranslate(key, replace, locale) {
    var request = createTranslationRequest(key, replace || {}, locale === undefined ? null : locale);
    var cached = getCachedTranslation(request.cacheKey);

    if (cached !== null) {
        return cached;
    }

    if (translationInflight.has(request.cacheKey)) {
        return /** @type {Promise<string>} */ (translationInflight.get(request.cacheKey));
    }

    var promise = requestTranslations([request])
        .then(function (results) {
            return results.get(request.cacheKey) || key;
        })
        .catch(function () {
            return key;
        })
        .finally(function () {
            translationInflight.delete(request.cacheKey);
        });

    translationInflight.set(request.cacheKey, promise);

    return promise;
}

/**
 * @param {string} key
 * @param {Record<string, unknown>=} replace
 * @param {string|null=} locale
 * @returns {string}
 */
function t(key, replace, locale) {
    return translate(key, replace, locale);
}

/**
 * Plain text only: cached translation, or the key while a background fetch warms the cache.
 * @param {string} key
 * @param {Record<string, unknown>=} replace
 * @param {string|null=} locale
 * @returns {string}
 */
function translate(key, replace, locale) {
    var request = createTranslationRequest(key, replace || {}, locale === undefined ? null : locale);
    var cached = getCachedTranslation(request.cacheKey);

    if (cached !== null) {
        return cached;
    }

    queueTranslation(key, replace || {}, locale === undefined ? null : locale);

    return key;
}

async function processQueue() {
    translationFlushTimer = 0;

    if (isProcessingTranslations || translationQueue.length === 0) return;
    isProcessingTranslations = true;

    var batch = translationQueue.splice(0, translationQueue.length);
    batch.forEach(function (item) { translationQueuedKeys.delete(item.cacheKey); });

    try {
        await requestTranslations(batch);
    } catch (error) {
        console.error('TRANSLATE ERROR', error);
    } finally {
        isProcessingTranslations = false;
        if (translationQueue.length > 0 && !translationFlushTimer) {
            translationFlushTimer = window.setTimeout(processQueue, 30);
        }
    }
}

/**
 * @param {string} placeholderId
 * @param {string} text
 * @returns {void}
 */
function replacePlaceholder(placeholderId, text) {
    document.querySelectorAll('[data-replaceplaceholder="' + placeholderId + '"]').forEach(function (element) {
        element.replaceWith(document.createTextNode(text));
    });
}

window.batchTranslate = batchTranslate;
window.asyncTranslate = asyncTranslate;
window.t = t;
window.translate = translate;
window.replacePlaceholder = replacePlaceholder;
window.FluteI18n = Object.assign(window.FluteI18n || {}, {
    translate: translate,
    asyncTranslate: asyncTranslate,
    batchTranslate: batchTranslate,
    queueTranslation: queueTranslation,
    pruneCache: pruneTranslationCache,
});
