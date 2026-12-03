@if (config('app.bg_image') || config('app.bg_image_light'))
    @php
        $_currentTheme = color_scheme();
        $_bgToPreload = $_currentTheme === 'light'
            ? config('app.bg_image_light')
            : config('app.bg_image');
    @endphp
    @if ($_bgToPreload)
        @push('head')
            <link rel="preload" href="@asset($_bgToPreload)" as="image" fetchpriority="low">
        @endpush
    @endif
    @push('styles')
        <style>
            @if (config('app.bg_image'))
                html[data-theme="dark"] body {
                    background-image: url(@asset(config('app.bg_image')));
                    background-repeat: no-repeat;
                    background-position: center center;
                    background-size: cover;
                    background-attachment: fixed;
                }
            @endif

            @if (config('app.bg_image_light'))
                html[data-theme="light"] body {
                    background-image: url(@asset(config('app.bg_image_light')));
                    background-repeat: no-repeat;
                    background-position: center center;
                    background-size: cover;
                    background-attachment: fixed;
                }
            @endif
        </style>
    @endpush
@endif
