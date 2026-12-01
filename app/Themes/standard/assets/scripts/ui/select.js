// @ts-check

(function () {
    'use strict';

    /**
     * @typedef {{ value: string, label: string, disabled: boolean, description?: string, image?: string, icon?: string }} SelectItem
     * @typedef {{ label: string, options: SelectItem[] }} SelectGroup
     * @typedef {{ placeholder: string, multiple: boolean, searchable: boolean, clearable: boolean, name: string, disabled: boolean, options?: (SelectItem | SelectGroup)[], value?: string | string[], creatable?: boolean }} SelectConfig
     */

    class ThemeSelect {
        constructor() {
            this.instances = new WeakMap();
            this.init();
        }

        init() {
            document.querySelectorAll('[data-tom-select]:not([data-fs-initialized])').forEach((select) => {
                if (!(select instanceof HTMLSelectElement)) return;
                this.initSelect(select);
            });
        }

        /**
         * @param {HTMLSelectElement} select
         */
        initSelect(select) {
            if (typeof FluteSelect === 'undefined') return;
            if (select.dataset.fsInitialized) return;

            const config = this.getConfig(select);
            const instance = FluteSelect.create(select, config);
            this.instances.set(select, instance);
            select.dataset.fsInitialized = 'true';
        }

        /**
         * @param {HTMLSelectElement} select
         */
        getConfig(select) {
            const isMultiple = select.multiple;
            const allowEmpty = select.dataset.allowEmpty === 'true';
            const allowAdd = select.dataset.allowAdd === 'true';
            const searchable = select.dataset.searchable === 'true';
            const placeholder = this.resolvePlaceholder(select);

            const options = this.collectOptions(select);
            const optionCount = select.querySelectorAll('option:not([value=""])').length;

            /** @type {SelectConfig} */
            const config = {
                placeholder: placeholder,
                multiple: isMultiple,
                searchable: searchable || optionCount > 6,
                clearable: allowEmpty,
                name: select.getAttribute('name') || '',
                disabled: select.disabled,
            };

            if (options.length > 0) {
                config.options = options;
                const selectedValues = Array.from(select.selectedOptions || [])
                    .map(o => o.value).filter(Boolean);
                if (selectedValues.length > 0) {
                    config.value = isMultiple ? selectedValues : selectedValues[0];
                }
            }

            if (allowAdd) {
                config.creatable = true;
            }

            return config;
        }

        /**
         * @param {HTMLSelectElement} select
         */
        resolvePlaceholder(select) {
            const explicit = select.dataset.placeholder || select.getAttribute('placeholder');
            if (explicit) return explicit;

            const emptyOpt = select.querySelector('option[value=""]');
            if (emptyOpt) {
                const text = emptyOpt.textContent.trim();
                if (text) return text;
            }

            return typeof translate === 'function'
                ? (translate('def.select_option') || 'Select...')
                : 'Select...';
        }

        /**
         * @param {HTMLOptionElement} opt
         */
        parseOption(opt) {
            /** @type {SelectItem} */
            const item = {
                value: opt.value,
                label: opt.textContent.trim(),
                disabled: opt.disabled,
            };
            if (opt.dataset.description) item.description = opt.dataset.description;
            if (opt.dataset.image) item.image = opt.dataset.image;
            if (opt.dataset.icon) item.icon = opt.dataset.icon;
            return item;
        }

        /**
         * @param {HTMLSelectElement} select
         */
        collectOptions(select) {
            /** @type {(SelectItem | SelectGroup)[]} */
            const result = [];
            for (const child of select.children) {
                if (child.tagName === 'OPTGROUP') {
                    const groupOpts = [];
                    for (const opt of child.querySelectorAll('option')) {
                        if (opt.value === '') continue;
                        groupOpts.push(this.parseOption(opt));
                    }
                    if (groupOpts.length > 0) {
                        result.push({ label: /** @type {HTMLOptGroupElement} */ (child).label, options: groupOpts });
                    }
                } else if (child instanceof HTMLOptionElement && child.value !== '') {
                    result.push(this.parseOption(child));
                }
            }
            return result;
        }

        /**
         * @param {HTMLSelectElement} select
         */
        destroySelect(select) {
            const instance = this.instances.get(select) || FluteSelect.get(select);
            if (instance) {
                try {
                    instance.destroy();
                } catch (e) { }
                this.instances.delete(select);
            }
            delete select.dataset.fsInitialized;
        }

        refresh() {
            this.init();
        }
    }

    /** @returns {ThemeSelect | undefined} */
    const current = () => /** @type {ThemeSelect | undefined} */ (window.ThemeSelect);

    document.addEventListener('DOMContentLoaded', () => {
        window.ThemeSelect = new ThemeSelect();
    });

    document.body.addEventListener('htmx:beforeSwap', (evt) => {
        const themeSelect = current();
        if (!themeSelect) return;
        const target = /** @type {CustomEvent<{ target?: unknown } | undefined>} */ (evt).detail?.target;
        if (!(target instanceof Element)) return;

        target.querySelectorAll('[data-tom-select]').forEach((select) => {
            if (!(select instanceof HTMLSelectElement)) return;
            themeSelect.destroySelect(select);
        });
    });

    document.body.addEventListener('htmx:afterSettle', (evt) => {
        const themeSelect = current();
        if (themeSelect) {
            themeSelect.init();
        }
    });
})();
