// @ts-check
window.FluteRichText = window.FluteRichText || {};

/** Teardown and the page events that create, save and destroy editors. Copied onto FluteRichTextEditor by main.js. */
/** @type {FluteRtNs} */ (window.FluteRichText).EditorEventsMixin = class {
    /** @this {FluteRtRegistry} @param {string} id */
    destroyInstance(id) {
        var inst = this.instances[id];
        if (!inst) return;
        try {
            if (inst.wrapper && inst.wrapper.classList.contains('tiptap-fullscreen')) this._toggleFullscreen(/** @type {FluteRtElement} */ (inst.wrapper));
            inst.textarea.value = this._value(inst);
            if (inst.toolbar && inst.toolbar._rtAc) inst.toolbar._rtAc.abort();
            if (inst.tableControls) inst.tableControls.destroy();
            inst.bubble.destroy();
            inst.editor.destroy();
            this.toolbarBuilder.cleanupDropdowns(id);
            if (inst.wrapper && inst.wrapper.parentNode) inst.wrapper.remove();
            inst.textarea.hidden = false;
        } catch (e) {}
        delete this.instances[id];
    }

    /** @this {FluteRtRegistry} @param {string | ParentNode | null} [container] */
    destroy(container) {
        try {
            if (container) {
                var el =
                    typeof container === 'string'
                        ? document.querySelector(container)
                        : container;
                if (el) {
                    var self = this;
                    el.querySelectorAll(
                        '[data-editor="richtext"]',
                    ).forEach(function (/** @type {Element} */ ta) {
                        if (ta.id && self.instances[ta.id])
                            self.destroyInstance(ta.id);
                    });
                }
            } else {
                var self2 = this;
                Object.keys(this.instances).forEach(function (id) {
                    self2.destroyInstance(id);
                });
            }
        } catch (e) {}
    }

    updateEditorsTheme() {}

    /** @this {FluteRtRegistry} @param {ParentNode | null | undefined} container */
    saveContent(container) {
        if (!container) return;
        var self = this;
        /** @type {NodeListOf<FluteRtField>} */ (container
            .querySelectorAll('[data-editor="richtext"]'))
            .forEach(function (ta) {
                if (ta.id && self.instances[ta.id]) {
                    try {
                        var inst = /** @type {FluteRtInstance} */ (self.instances[ta.id]);
                        ta.value = self._value(inst);
                        ta.setAttribute('data-editor-content', inst.editor.getHTML());
                    } catch (e) {}
                }
            });
    }

    /** @this {FluteRtRegistry} */
    _setupThemeObserver() {
        var self = this;
        new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                if (
                    mutations[i].type === 'attributes' &&
                    mutations[i].attributeName === 'data-theme'
                ) {
                    self.updateEditorsTheme();
                    break;
                }
            }
        }).observe(document.documentElement, { attributes: true });
    }

    /** @this {FluteRtRegistry} */
    _setupEventListeners() {
        var self = this;

        document.addEventListener('DOMContentLoaded', function () {
            self.initialize();
        });

        document.addEventListener('htmx:configRequest', function (e) {
            var event = /** @type {CustomEvent<{ elt: Element, parameters: Record<string, string> }>} */ (e);
            var form = event.detail.elt.closest('form');
            if (form) {
                self.saveContent(form);
                /** @type {NodeListOf<FluteRtField>} */ (form.querySelectorAll(
                    '[data-editor="richtext"]',
                )).forEach(function (ta) {
                    if (ta.name && ta.form)
                        event.detail.parameters[ta.name] = ta.value;
                });
            }
        });

        document.addEventListener('htmx:beforeSwap', function (e) {
            var container = /** @type {CustomEvent<{ target: Element | null }>} */ (e).detail.target;
            if (container) {
                container
                    .querySelectorAll('[data-editor="richtext"]')
                    .forEach(function (ta) {
                        var inst = self.instances[ta.id];
                        if (ta.id && inst) {
                            try {
                                ta.setAttribute(
                                    'data-editor-content',
                                    inst.editor.getHTML(),
                                );
                                self.destroyInstance(ta.id);
                            } catch (e) {}
                        }
                    });
            }
        });

        document.addEventListener('htmx:afterSwap', function (e) {
            var swapTarget = /** @type {CustomEvent<{ target: Element | null }>} */ (e).detail.target;
            if (
                swapTarget &&
                typeof swapTarget.querySelectorAll === 'function'
            ) {
                /** @type {Element[]} */
                var editors = [];
                if (
                    swapTarget.matches &&
                    swapTarget.matches('[data-editor="richtext"]')
                )
                    editors.push(swapTarget);
                editors = editors.concat(
                    Array.from(
                        swapTarget.querySelectorAll(
                            '[data-editor="richtext"]',
                        ),
                    ),
                );
                editors = Array.from(new Set(editors));
                if (editors.length > 0) {
                    self.initialize(editors);
                    editors.forEach(function (ta) {
                        var inst = self.instances[ta.id];
                        if (ta.id && inst) {
                            var saved = ta.getAttribute(
                                'data-editor-content',
                            );
                            if (saved) {
                                inst.editor.commands.setContent(saved);
                                ta.removeAttribute('data-editor-content');
                            }
                        }
                    });
                }
            }
        });

        document.addEventListener('submit', function (event) {
            self.saveContent(/** @type {HTMLFormElement} */ (event.target));
        });

        document.addEventListener('htmx:beforeRequest', function (e) {
            var event = /** @type {CustomEvent<{ elt: Element }>} */ (e);
            if (event.detail.elt.tagName === 'FORM')
                self.saveContent(event.detail.elt);
        });

        document.addEventListener('click', function (event) {
            var opener = /** @type {Element} */ (event.target).closest('[data-modal-open]');
            if (!opener) return;
            var modal = document.getElementById(
                opener.getAttribute('data-modal-open') || '',
            );
            if (modal)
                setTimeout(function () {
                    var eds = /** @type {HTMLElement} */ (modal).querySelectorAll(
                        '[data-editor="richtext"]',
                    );
                    if (eds.length) self.initialize(eds);
                }, 100);
        });

        var origShow = window.onModalShow || function () {};
        window.onModalShow = function (el) {
            origShow(el);
            setTimeout(function () {
                var e = el.querySelectorAll('[data-editor="richtext"]');
                if (e.length) self.initialize(e);
            }, 100);
        };

        var origHide = window.onModalHide || function () {};
        window.onModalHide = function (el) {
            self.saveContent(el);
            self.destroy(el);
            origHide(el);
        };
    }

    /** @this {FluteRtRegistry} */
    _setupEditorObserver() {
        var self = this;
        new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                m.addedNodes.forEach(function (added) {
                    if (added.nodeType === Node.ELEMENT_NODE) {
                        var node = /** @type {Element} */ (added);
                        /** @type {Element[]} */
                        var eds = [];
                        if (
                            node.matches &&
                            node.matches('[data-editor="richtext"]')
                        )
                            eds.push(node);
                        else if (typeof node.querySelectorAll === 'function')
                            eds = eds.concat(
                                Array.from(
                                    node.querySelectorAll(
                                        '[data-editor="richtext"]',
                                    ),
                                ),
                            );
                        if (eds.length)
                            self.initialize(Array.from(new Set(eds)));
                    }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }
};
