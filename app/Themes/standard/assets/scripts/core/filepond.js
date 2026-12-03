// @ts-check

(function () {
    'use strict';

    /** @type {Record<string, string>} */
    var EXTENSION_MIME = {
        jpg: 'image/jpeg',
        jpeg: 'image/jpeg',
        png: 'image/png',
        gif: 'image/gif',
        webp: 'image/webp',
        svg: 'image/svg+xml',
        bmp: 'image/bmp',
    };

    // Keyed by wrapper so a morph swap can destroy the instance before the original
    // <input> is reconciled with the server HTML.
    /** @type {WeakMap<Element, FlutePond>} */
    var instances = new WeakMap();

    /** @param {Element} element */
    function wrapperOf(element) {
        return element.closest('.input-wrapper') || element.closest('.form-field') || element.parentElement;
    }

    /** @param {EventTarget | null | undefined} target */
    function destroyIn(target) {
        var scope = /** @type {Partial<Element> | null | undefined} */ (target);
        if (typeof FilePond === 'undefined' || !scope) return;

        /** @type {Element[]} */
        var wrappers = [];
        if (scope.matches && scope.matches('.input-wrapper')) wrappers.push(/** @type {Element} */ (scope));
        if (scope.querySelectorAll) scope.querySelectorAll('.input-wrapper').forEach(function (w) { wrappers.push(w); });

        wrappers.forEach(function (wrapper) {
            var pond = instances.get(wrapper);
            if (!pond) return;

            try { pond.destroy(); } catch (e) { }
            instances.delete(wrapper);
        });
    }

    /** @returns {Record<string, unknown>} */
    function baseOptions() {
        return {
            storeAsFile: true,
            credits: false,
            labelIdle: 'Drag & Drop your files or <span class="filepond--label-action">Browse</span>',
            labelButtonAbortItemLoad: 'Cancel',
            labelButtonRetryItemLoad: 'Retry',
            labelButtonAbortItemProcessing: 'Cancel',
            labelButtonUndoItemProcessing: 'Undo',
            labelButtonRetryItemProcessing: 'Retry',
            labelButtonProcessItem: 'Upload',
            accessibility: {
                announceStatusUpdates: true,
                allowBrowseOnMobile: true,
            },
        };
    }

    /** @param {HTMLElement} element */
    function acceptedTypesOf(element) {
        return (element.dataset.accept || '')
            .split(',')
            .map(function (type) { return type.trim(); })
            .filter(Boolean);
    }

    /** @param {string[]} acceptedFileTypes */
    function detectTypeByExtension(acceptedFileTypes) {
        /**
         * @param {string | File} source
         * @param {string} type
         * @returns {Promise<string>}
         */
        return function (source, type) {
            return new Promise(function (resolve, reject) {
                if (type && acceptedFileTypes.includes(type)) {
                    resolve(type);

                    return;
                }

                var name = typeof source === 'string' ? source : (source.name || '');
                var match = name.match(/\.([a-zA-Z0-9]+)(?:\?.*)?$/);
                var mime = match ? EXTENSION_MIME[match[1].toLowerCase()] : null;

                if (mime) resolve(mime);
                else if (type) resolve(type);
                else reject();
            });
        };
    }

    /**
     * @param {string} source
     * @param {(file: File) => void} load
     * @param {(message: string) => void} error
     */
    function loadFromUrl(source, load, error) {
        fetch(source, { credentials: 'same-origin' })
            .then(function (response) { return response.ok ? response.blob() : Promise.reject(response.status); })
            .then(function (blob) {
                var filename = (source.split('/').pop() || '').split('?')[0] || 'file';
                load(new File([blob], filename, { type: blob.type }));
            })
            .catch(function (e) { error(String(e)); });
    }

    /** @param {HTMLInputElement} element */
    function optionsFor(element) {
        var options = baseOptions();

        try {
            options = Object.assign(
                element.dataset.filePondOptions ? JSON.parse(element.dataset.filePondOptions) : {},
                options,
            );
        } catch (e) {
            console.error('Error parsing filePondOptions:', e);
        }

        var acceptedFileTypes = acceptedTypesOf(element);
        if (acceptedFileTypes.length) {
            options.acceptedFileTypes = acceptedFileTypes;
            options.fileValidateTypeDetectType = detectTypeByExtension(acceptedFileTypes);
        }

        if (element.name) options.name = element.name;
        options.server = { load: loadFromUrl };

        if (element.dataset.defaultFile) {
            options.files = [{ source: element.dataset.defaultFile, options: { type: 'local' } }];
        }

        return options;
    }

    /**
     * @param {HTMLElement} element
     * @returns {FluteCropOptions | null}
     */
    function cropConfigOf(element) {
        if (element.dataset.cropAspect === undefined) return null;

        return {
            aspectRatio: element.dataset.cropAspect ? parseFloat(element.dataset.cropAspect) : NaN,
            round: element.dataset.cropRound === 'true',
            width: element.dataset.cropWidth ? parseInt(element.dataset.cropWidth, 10) : undefined,
            height: element.dataset.cropHeight ? parseInt(element.dataset.cropHeight, 10) : undefined,
        };
    }

    /**
     * @param {FlutePond} pond
     * @param {Element} container
     * @param {FluteCropOptions} config
     */
    function bindCropper(pond, container, config) {
        var busy = false;
        var cropper = /** @type {FluteImageCropper} */ (window.ImageCropper);

        pond.onaddfile = function (error, item) {
            if (error || !item || !item.file || busy) return;
            if (item.origin !== 1) return;
            if (!item.file.type || !item.file.type.startsWith('image/')) return;
            if (item.file._cropped) return;

            busy = true;
            cropper.open(item.file, config)
                .then(function (cropped) {
                    pond.removeFile(item.id, { revert: false });
                    pond.addFile(cropped)
                        .then(function () { busy = false; })
                        .catch(function () { busy = false; });
                })
                .catch(function () {
                    pond.removeFile(item.id, { revert: false });
                    busy = false;
                });
        };

        cropper.addEditButton(pond, container, config);
    }

    /** @param {HTMLInputElement} element */
    function initializeFilePondElement(element) {
        if (!element.classList.contains('filepond')) return;

        if (typeof FilePond === 'undefined') {
            if (window.ThemeAssetLoader && typeof window.ThemeAssetLoader.ensure === 'function') {
                window.ThemeAssetLoader.ensure('filepond', function () {
                    if (document.body.contains(element)) initializeFilePondElement(element);
                }, element);
            }

            return;
        }

        var wrapper = wrapperOf(element);
        if (!wrapper || instances.has(wrapper)) return;

        // Resolve crop config and container before create() detaches the input.
        var cropConfig = cropConfigOf(element);
        var cropContainer = cropConfig ? wrapperOf(element) : null;

        var pond = FilePond.create(element, optionsFor(element));
        instances.set(wrapper, pond);

        if (cropConfig && cropContainer && typeof window.ImageCropper !== 'undefined') {
            bindCropper(pond, cropContainer, cropConfig);
        }
    }

    function registerFilePondPlugins() {
        if (typeof FilePond !== 'undefined' && !window.filePondPluginsRegistered) {
            var plugins = [
                typeof FilePondPluginImagePreview !== 'undefined' ? FilePondPluginImagePreview : null,
                typeof FilePondPluginFileValidateType !== 'undefined' ? FilePondPluginFileValidateType : null,
                typeof FilePondPluginFileValidateSize !== 'undefined' ? FilePondPluginFileValidateSize : null,
                typeof FilePondPluginImageExifOrientation !== 'undefined' ? FilePondPluginImageExifOrientation : null,
            ].filter(Boolean);

            if (plugins.length) FilePond.registerPlugin.apply(FilePond, plugins);
            window.filePondPluginsRegistered = true;
        }

        document.querySelectorAll(/** @type {'input'} */ ('input.filepond')).forEach(initializeFilePondElement);
    }

    var theme = /** @type {FluteThemeUtils} */ (window.FluteTheme);

    /** @param {ParentNode | null | undefined} root */
    function initializeIn(root) {
        /** @type {HTMLInputElement[]} */ (theme.findAll(root, 'input.filepond')).forEach(initializeFilePondElement);
    }

    theme.onReady(function () {
        (typeof requestIdleCallback === 'function' ? requestIdleCallback : setTimeout)(registerFilePondPlugins);
    });

    document.body.addEventListener('htmx:beforeSwap', function (event) {
        var detail = /** @type {CustomEvent<{ target?: Element }>} */ (event).detail;
        if (detail.target) destroyIn(detail.target);
    });

    document.body.addEventListener('htmx:beforeCleanupElement', function (event) {
        destroyIn(event.target);
    });

    document.body.addEventListener('htmx:load', function (event) {
        initializeIn(/** @type {CustomEvent<{ elt: Element }>} */ (event).detail.elt);
    });

    document.body.addEventListener('htmx:afterSettle', function (event) {
        var detail = /** @type {CustomEvent<{ target?: Element } | null>} */ (event).detail;
        initializeIn((detail && detail.target) || /** @type {Element | null} */ (event.target));
    });

    window._registerFilePondPlugins = registerFilePondPlugins;
    window.initializeFilePondElement = initializeFilePondElement;
})();
