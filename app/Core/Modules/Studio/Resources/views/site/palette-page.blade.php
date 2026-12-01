{{-- Body of ?studio=palette: every palette block once with sample settings, in the page's own <head>; the shell shows one at a time by postMessage. --}}
@at('Core/Modules/Studio/Resources/assets/editor/studio-tokens.css')
@at('Core/Modules/Studio/Resources/assets/site/studio-palette-page.css')
</head>

<body class="studio-palette-page studio-spp">
    <div class="spp" data-spp>
        @foreach ($cards as $_card)
            <div class="spp__card" hidden data-spp-type="{{ $_card['type'] }}" data-spp-preset="{{ $_card['preset'] }}"
                data-spp-category="{{ $_card['category'] }}">
                <div class="spp__thumb" inert aria-hidden="true">
                    <div class="spp__scale">{!! $_card['html'] !!}</div>
                    <div class="spp__empty">
                        @if ($_card['icon'] !== '')
                            <x-icon path="{{ $_card['icon'] }}" />
                        @endif
                        <span>{{ __('studio.palette.preview_empty') }}</span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <template data-spp-site>{!! $site !!}</template>
    @at('Core/Modules/Studio/Resources/assets/site/studio-palette-page.js')
</body>

</html>
