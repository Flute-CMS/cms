@if (isset($js))
    @push('scripts')
        @foreach ($js as $jsFile)
            @at($jsFile)
        @endforeach
    @endpush
@endif

@if (isset($css))
    @push('styles')
        @foreach ($css as $cssFile)
            @at($cssFile)
        @endforeach
    @endpush
@endif

{{-- Stable id: htmx swap targeting depends on it. --}}
<div id="screen-container" class="flute-ui-page flute-ui-page--legacy" hx-encoding="multipart/form-data">
    @if (! empty($screenStateHmac))
        <input type="hidden" name="_stateHmac" value="{{ $screenStateHmac }}">
        @foreach ($screenSignedValues ?? [] as $propName => $propValue)
            <input type="hidden" name="{{ $propName }}" value="{{ $propValue }}">
        @endforeach
    @endif
    @section('title', (string) __($screenName ?? ''))
    @section('description', (string) __($screenDescription ?? ''))

    @if ($screenName || $screenDescription || ! empty($screenCommandBar))
        <header class="flute-ui-page-header">
            <div class="flute-ui-page-header__heading">
                <div class="flute-ui-page-header__copy">
                    @if ($screenName)
                        <h1 class="flute-ui-page-header__title">
                            <span class="flute-ui-page-header__label">{{ __($screenName) }}</span>
                            @if ($screenPopover)
                                <x-help-tip :content="$screenPopover" />
                            @endif
                        </h1>
                    @endif

                    @if (! empty($screenDescription))
                        <p class="flute-ui-page-header__description">{!! __($screenDescription) !!}</p>
                    @endif
                </div>
            </div>

            @if (! empty($screenCommandBar))
                <div class="flute-ui-page-header__actions">
                    @foreach ($screenCommandBar as $command)
                        {!! $command !!}
                    @endforeach
                </div>
            @endif
        </header>
    @endif

    {!! $screenLayouts ?? '' !!}

    <div id="modals-container" @if (user()->device()->isMobile()) hx-swap="outerHTML" @endif>
        @stack('modals-container')
    </div>
</div>
