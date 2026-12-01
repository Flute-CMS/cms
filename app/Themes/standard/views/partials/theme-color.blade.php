{{-- Keeps <meta name="theme-color"> in sync with --background: only known after CSS applies. --}}
<script @nonce>
    (function() {
        function updateThemeColor() {
            var m = document.querySelector('meta[name="theme-color"]#theme-color-meta');
            if (!m) {
                m = document.createElement('meta');
                m.setAttribute('name', 'theme-color');
                m.id = 'theme-color-meta';
                document.head.appendChild(m)
            }
            var bg = getComputedStyle(document.documentElement).getPropertyValue('--background').trim() ||
                '{{ $currentThemeBg }}';
            m.setAttribute('content', bg);
            var ms1 = document.querySelector('meta[name="msapplication-TileColor"]');
            if (ms1) {
                ms1.setAttribute('content', bg)
            }
            var ms2 = document.querySelector('meta[name="msapplication-navbutton-color"]');
            if (ms2) {
                ms2.setAttribute('content', bg)
            }
        }

        var cb = typeof requestIdleCallback === 'function'
            ? function(fn) { requestIdleCallback(fn) }
            : function(fn) { setTimeout(fn, 1) };
        cb(updateThemeColor);
        var o = new MutationObserver(function() { cb(updateThemeColor) });
        o.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-theme']
        });
        window.addEventListener('flute:theme-changed', function() { cb(updateThemeColor) });
    })();
</script>
