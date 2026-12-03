<script @nonce>
(function(){
    var loaded = {};
    function load(srcs, cb) {
        var i = 0;
        function next() {
            if (i >= srcs.length) { if (cb) cb(); return; }
            var src = srcs[i++];
            if (loaded[src]) { next(); return; }
            loaded[src] = true;
            var s = document.createElement('script');
            s.src = src;
            s.onload = next;
            s.onerror = next;
            document.head.appendChild(s);
        }
        next();
    }

    function matches(root, sel) {
        if (!root) return !!document.querySelector(sel);
        if (root.matches && root.matches(sel)) return true;
        return root.querySelector && !!root.querySelector(sel);
    }

    var libs = {
        filepond: {
            match: 'input.filepond',
            srcs: [
                "@asset('assets/js/libs/filepond-plugin-image-preview.js')",
                "@asset('assets/js/libs/filepond-plugin-file-validate-type.js')",
                "@asset('assets/js/libs/filepond-plugin-file-validate-size.js')",
                "@asset('assets/js/libs/filepond-plugin-image-exif-orientation.js')",
                "@asset('assets/js/libs/filepond.js')"
            ],
            init: function() {
                function tryInit() {
                    if (typeof FilePond !== 'undefined' && typeof _registerFilePondPlugins === 'function') {
                        _registerFilePondPlugins();
                    } else {
                        setTimeout(tryInit, 50);
                    }
                }
                tryInit();
            }
        },
        tiptap: {
            match: '[data-editor="richtext"], .richtext-editor-wrapper',
            {{-- The editor's own scripts come with it: no page pays for them until a rich-text field appears. --}}
            srcs: [
                "@asset('assets/js/libs/tiptap-editor.js')",
                "@at(tt('assets/scripts/richtext/icons.js'), true)",
                "@at(tt('assets/scripts/richtext/extensions.js'), true)",
                "@at(tt('assets/scripts/richtext/upload.js'), true)",
                "@at(tt('assets/scripts/richtext/toolbar.js'), true)",
                "@at(tt('assets/scripts/richtext/modals.js'), true)",
                "@at(tt('assets/scripts/richtext/bubble-position.js'), true)",
                "@at(tt('assets/scripts/richtext/bubble-menu.js'), true)",
                "@at(tt('assets/scripts/richtext/table-menus.js'), true)",
                "@at(tt('assets/scripts/richtext/table-controls.js'), true)",
                "@at(tt('assets/scripts/richtext/main.js'), true)"
            ],
            init: function() {
                if (window.fluteRichTextEditor) {
                    window.fluteRichTextEditor.initialize();
                }
            }
        },
        select: {
            match: 'select[data-tom-select]',
            srcs: ["@asset('assets/js/libs/flute-select.js')"],
            init: function () {
                if (window.ThemeSelect) window.ThemeSelect.init();
            }
        },
        pickr: {
            match: '[data-pickr-never-match]',
            srcs: ["@asset('assets/js/libs/pickr.js')"],
            init: function () {}
        }
    };

    function ensure(key, cb, root) {
        var lib = libs[key];
        if (!lib) {
            if (cb) cb();
            return;
        }

        if (lib.done) {
            if (lib.init) lib.init(root);
            if (cb) cb();
            return;
        }

        if (lib.loading) {
            lib.callbacks.push({ cb: cb, root: root });
            return;
        }

        lib.loading = true;
        lib.callbacks = [{ cb: cb, root: root }];
        load(lib.srcs, function() {
            lib.done = true;
            lib.loading = false;
            var callbacks = lib.callbacks || [];
            lib.callbacks = [];
            callbacks.forEach(function(item) {
                if (lib.init) lib.init(item.root);
                if (item.cb) item.cb();
            });
        });
    }

    function scan(root) {
        Object.keys(libs).forEach(function(key) {
            var lib = libs[key];
            if (lib.done) return;
            if (matches(root, lib.match)) {
                ensure(key, null, root);
            }
        });
    }

    window.ThemeAssetLoader = {
        ensure: ensure,
        loadScripts: load,
        scan: scan
    };

    document.addEventListener('DOMContentLoaded', function() { scan(); });
    document.body.addEventListener('htmx:load', function(e) { scan(e.detail.elt); });
})();
</script>
