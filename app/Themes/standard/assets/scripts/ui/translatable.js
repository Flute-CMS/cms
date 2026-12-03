// @ts-check

// Multi-locale field tabs: single language = no-op. Value is JSON per locale.
(function () {
    'use strict';

    /**
     * @typedef {{ code: string, name: string, flag: string }} TranslatableLang
     * @typedef {Record<string, string>} TranslatableValues
     * @typedef {{ getHTML(): string }} RichtextEditorView
     * @typedef {{ editor: RichtextEditorView & { commands: { setContent(html: string): void }, on(event: string, fn: (params: { editor: RichtextEditorView }) => void): void } }} RichtextInstance
     * @typedef {HTMLInputElement | HTMLTextAreaElement} TranslatableInput
     * @typedef {Element & {
     *   _translatable?: { getValues(): TranslatableValues, setValues(v: TranslatableValues): void, getCurrentLang(): string },
     *   _htmxHandler?: (event: Event) => void,
     * }} TranslatableWrap
     */

    /** @param {ParentNode | null} [root] */
    function initTranslatable(root) {
        var wraps = (root || document).querySelectorAll('.translatable-wrap:not([data-translatable-ready])');
        wraps.forEach(function (wrap) {
            setupWrap(wrap);
        });
    }

    /** @param {TranslatableWrap} wrap */
    function setupWrap(wrap) {
        wrap.setAttribute('data-translatable-ready', '1');

        /** @type {TranslatableLang[] | null} */
        var langs;
        try {
            langs = JSON.parse(/** @type {string} */ (wrap.getAttribute('data-translatable-languages')));
        } catch (e) {
            return;
        }
        if (!langs || langs.length < 2) return;

        var defaultLang = wrap.getAttribute('data-translatable-default') || langs[0].code;
        var found = /** @type {TranslatableInput | null} */ (wrap.querySelector('[data-translatable-input]'));
        if (!found) return;
        var input = found;

        var isTextarea = input.tagName === 'TEXTAREA';
        var isRichtext = input.hasAttribute('data-editor');
        var originalName = input.getAttribute('data-translatable-name') || input.getAttribute('name') || '';

        // Parse initial value — prefer data attribute for inputs (avoids HTML quote escaping issues)
        var rawValue = input.getAttribute('data-translatable-value')
            || input.value
            || (isTextarea ? input.textContent : '');
        var values = parseValue(rawValue, defaultLang);

        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = originalName;
        hidden.value = JSON.stringify(values);
        wrap.appendChild(hidden);

        // Remove name from visible input so it doesn't submit twice
        input.removeAttribute('name');

        var tabsBar = document.createElement('div');
        tabsBar.className = 'translatable-tabs';

        var activeLang = defaultLang;

        langs.forEach(function (lang) {
            var tab = document.createElement('button');
            tab.type = 'button';
            tab.className = 'translatable-tab' + (lang.code === activeLang ? ' is-active' : '');
            tab.setAttribute('data-lang', lang.code);
            tab.setAttribute('data-tooltip', lang.name);
            tab.setAttribute('data-tooltip-placement', 'top');

            var img = document.createElement('img');
            img.src = lang.flag;
            img.alt = lang.name;
            img.width = 18;
            img.height = 18;
            img.loading = 'lazy';
            tab.appendChild(img);

            var dot = document.createElement('span');
            dot.className = 'translatable-dot';
            if (values[lang.code]) dot.classList.add('has-value');
            tab.appendChild(dot);

            tab.addEventListener('click', function () {
                switchLang(lang.code);
            });

            tabsBar.appendChild(tab);
        });

        wrap.insertBefore(tabsBar, wrap.firstChild);

        setInputValue(input, values[activeLang] || '', isRichtext);

        if (!isRichtext) {
            input.addEventListener('input', function () {
                values[activeLang] = input.value;
                syncHidden();
                updateDots();
            });
        }

        /** @param {string} code */
        function switchLang(code) {
            if (isRichtext) {
                var inst = getRichtextInstance(input);
                if (inst) {
                    values[activeLang] = inst.editor.getHTML();
                }
            } else {
                values[activeLang] = input.value;
            }

            activeLang = code;

            tabsBar.querySelectorAll('.translatable-tab').forEach(function (t) {
                t.classList.toggle('is-active', t.getAttribute('data-lang') === code);
            });

            setInputValue(input, values[activeLang] || '', isRichtext);
            syncHidden();
            updateDots();
        }

        function syncHidden() {
            /** @type {TranslatableValues} */
            var clean = {};
            Object.keys(values).forEach(function (k) {
                var v = values[k];
                if (v && v !== '<p></p>' && v.trim()) {
                    clean[k] = v;
                }
            });
            hidden.value = Object.keys(clean).length > 0 ? JSON.stringify(clean) : '';
        }

        function updateDots() {
            tabsBar.querySelectorAll('.translatable-tab').forEach(function (tab) {
                var code = tab.getAttribute('data-lang') || '';
                var dot = tab.querySelector('.translatable-dot');
                if (dot) {
                    var v = values[code];
                    dot.classList.toggle('has-value', !!(v && v.trim() && v !== '<p></p>'));
                }
            });
        }

        if (isRichtext) {
            var checkEditorInterval = setInterval(function () {
                var inst = getRichtextInstance(input);
                if (inst) {
                    clearInterval(checkEditorInterval);
                    inst.editor.commands.setContent(values[activeLang] || '');
                    inst.editor.on('update', function (params) {
                        values[activeLang] = params.editor.getHTML();
                        syncHidden();
                        updateDots();
                    });
                }
            }, 200);

            // Clear interval after 10s to prevent leaks
            setTimeout(function () { clearInterval(checkEditorInterval); }, 10000);
        }

        wrap._translatable = {
            getValues: function () { return values; },
            setValues: function (/** @type {TranslatableValues} */ v) {
                values = v;
                setInputValue(input, values[activeLang] || '', isRichtext);
                syncHidden();
                updateDots();
            },
            getCurrentLang: function () { return activeLang; },
        };

        // Before form submit via HTMX — make sure current editor content is saved
        var form = input.closest('form');
        if (form) {
            // Store handler on the wrap so we can remove it if re-initialized
            if (wrap._htmxHandler) {
                form.removeEventListener('htmx:configRequest', wrap._htmxHandler);
            }
            wrap._htmxHandler = function (/** @type {Event} */ event) {
                if (isRichtext) {
                    var inst = getRichtextInstance(input);
                    if (inst) {
                        values[activeLang] = inst.editor.getHTML();
                        syncHidden();
                    }
                }
                /** @type {CustomEvent<{ parameters: Record<string, unknown> }>} */ (event).detail.parameters[originalName] = hidden.value;
            };
            form.addEventListener('htmx:configRequest', wrap._htmxHandler);
        }
    }

    /**
     * @param {string | null} raw
     * @param {string} defaultLang
     * @returns {TranslatableValues}
     */
    function parseValue(raw, defaultLang) {
        if (!raw || !raw.trim()) return {};

        // Try JSON
        if (raw[0] === '{') {
            try {
                var parsed = JSON.parse(raw);
                if (typeof parsed === 'object' && parsed !== null && !Array.isArray(parsed)) {
                    return parsed;
                }
            } catch (e) {}
        }

        // Plain string → assign to default lang
        /** @type {TranslatableValues} */
        var result = {};
        result[defaultLang] = raw;
        return result;
    }

    /**
     * @param {TranslatableInput} input
     * @param {string} value
     * @param {boolean} isRichtext
     */
    function setInputValue(input, value, isRichtext) {
        if (isRichtext) {
            var inst = getRichtextInstance(input);
            if (inst) {
                inst.editor.commands.setContent(value || '');
            } else {
                // Editor not ready yet, set textarea value
                input.value = value || '';
            }
        } else {
            input.value = value || '';
        }
    }

    /**
     * @param {Element} textarea
     * @returns {RichtextInstance | null}
     */
    function getRichtextInstance(textarea) {
        var richtext = /** @type {{ instances: Record<string, RichtextInstance | undefined> } | undefined} */ (window.fluteRichTextEditor);
        if (!textarea.id || !richtext) return null;
        return richtext.instances[textarea.id] || null;
    }

    document.addEventListener('DOMContentLoaded', function () {
        initTranslatable();
    });

    document.addEventListener('htmx:afterSwap', function (event) {
        initTranslatable(/** @type {CustomEvent<{ target: Element }>} */ (event).detail.target);
    });

    var origModalShow = window.onModalShow;
    window.onModalShow = function (el) {
        if (typeof origModalShow === 'function') origModalShow(el);
        setTimeout(function () {
            initTranslatable(el);
        }, 150);
    };

    new MutationObserver(function (mutations) {
        var hasNew = false;
        mutations.forEach(function (m) {
            m.addedNodes.forEach(function (node) {
                if (node instanceof Element) {
                    if (node.querySelector && node.querySelector('.translatable-wrap:not([data-translatable-ready])')) {
                        hasNew = true;
                    }
                    if (node.classList && node.classList.contains('translatable-wrap') && !node.hasAttribute('data-translatable-ready')) {
                        hasNew = true;
                    }
                }
            });
        });
        if (hasNew) initTranslatable();
    }).observe(document.body, { childList: true, subtree: true });

    window.initTranslatable = initTranslatable;
})();
