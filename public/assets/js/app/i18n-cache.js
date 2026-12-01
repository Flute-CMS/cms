// @ts-check
/* Translation cache shared with i18n.js, which loads after it. */
/** @typedef {{phrase: string, replace: Record<string, unknown>, locale: string|null, cacheKey: string}} TranslationRequest */

/** @type {Map<string, string>} */
var translationMemory = new Map();
/** @type {TranslationRequest[]} */
var translationQueue = [];
/** @type {Set<string>} */
var translationQueuedKeys = new Set();
/** @type {Map<string, Promise<string>>} */
var translationInflight = new Map();
/** @type {Set<Element>} */
var pendingTranslationElements = new Set();
var TRANSLATION_CACHE_PREFIX = 'flute.i18n.v2.';
var TRANSLATION_CACHE_MAX_ENTRIES = 400;
var isProcessingTranslations = false;
var translationFlushTimer = 0;
var translationElementFlushTimer = 0;
var translationWritesSincePrune = 0;

/**
 * @param {Record<string, unknown>=} replace
 * @returns {string}
 */
function serializeReplace(replace) {
    return JSON.stringify(Object.entries(replace || {}).sort());
}

/**
 * @param {string|null|undefined} locale
 * @returns {string}
 */
function normalizeLocale(locale) {
    return locale || document.documentElement.getAttribute('lang') || 'default';
}

/**
 * @param {string} key
 * @param {Record<string, unknown>=} replace
 * @param {string|null=} locale
 * @returns {string}
 */
function translationCacheKey(key, replace, locale) {
    return normalizeLocale(locale) + '_' + key + '_' + serializeReplace(replace || {});
}

/**
 * @param {string} cacheKey
 * @returns {string}
 */
function translationStorageKey(cacheKey) {
    // Published text overrides change this revision, so stored strings from before are never reused.
    var rev = document.querySelector('meta[name="flute-i18n-rev"]');
    return TRANSLATION_CACHE_PREFIX + (rev ? rev.getAttribute('content') + '.' : '') + cacheKey;
}

/**
 * @param {string|null} stored
 * @returns {string|null}
 */
function parseStoredTranslation(stored) {
    if (!stored) return null;

    try {
        var parsed = JSON.parse(stored);
        if (parsed && typeof parsed === 'object' && 'value' in parsed) {
            return String(parsed.value);
        }
    } catch (_) {
    }

    return stored;
}

/**
 * @param {string} cacheKey
 * @returns {string|null}
 */
function getCachedTranslation(cacheKey) {
    if (translationMemory.has(cacheKey)) {
        return translationMemory.get(cacheKey) || '';
    }

    try {
        var storageKey = translationStorageKey(cacheKey);
        var value = parseStoredTranslation(localStorage.getItem(storageKey));
        if (value === null && storageKey === TRANSLATION_CACHE_PREFIX + cacheKey) {
            value = parseStoredTranslation(localStorage.getItem(cacheKey));
        }
        if (value !== null) {
            translationMemory.set(cacheKey, value);
            return value;
        }
    } catch (_) {
    }

    return null;
}

/**
 * @param {string} cacheKey
 * @param {string} value
 * @returns {void}
 */
function setCachedTranslation(cacheKey, value) {
    translationMemory.set(cacheKey, value);
    try {
        localStorage.setItem(translationStorageKey(cacheKey), JSON.stringify({
            value: value,
            storedAt: Date.now(),
        }));
        translationWritesSincePrune++;
        if (translationWritesSincePrune >= 25) {
            pruneTranslationCache();
        }
    } catch (_) {
    }
}

function pruneTranslationCache() {
    translationWritesSincePrune = 0;

    try {
        var entries = [];
        for (var i = 0; i < localStorage.length; i++) {
            var key = localStorage.key(i) || '';
            if (!key.startsWith(TRANSLATION_CACHE_PREFIX)) continue;

            var storedAt = 0;
            try {
                var parsed = JSON.parse(localStorage.getItem(key) || '{}');
                storedAt = Number(parsed.storedAt || 0);
            } catch (_) {
            }

            entries.push({ key: key, storedAt: storedAt });
        }

        if (entries.length <= TRANSLATION_CACHE_MAX_ENTRIES) return;

        entries
            .sort(function (a, b) { return a.storedAt - b.storedAt; })
            .slice(0, entries.length - TRANSLATION_CACHE_MAX_ENTRIES)
            .forEach(function (entry) { localStorage.removeItem(entry.key); });
    } catch (_) {
    }
}
