@php
    $buttons = is_array($settings['buttons'] ?? null) ? $settings['buttons'] : [];
@endphp
@if ($buttons !== [])
    <div class="fs-button-group__list">
        @foreach ($buttons as $button)
            @php
                $style = in_array($button['style'] ?? 'primary', ['primary', 'secondary', 'ghost'], true)
                    ? $button['style']
                    : 'primary';
            @endphp
            <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-button" data-fs-style="{{ $style }}" href="{{ $button['href'] ?? '#' }}">
                @if (!empty($button['icon']))
                    <x-icon path="{{ $button['icon'] }}" class="fs-button__icon" aria-hidden="true" />
                @endif
                <span>{{ $button['label'] ?? '' }}</span>
            </a>
        @endforeach
    </div>
@else
    {{-- Every leaf primitive must show something rather than nothing when
         unconfigured (ui.embed's "unsupported" notice is the same contract). --}}
    <p class="fs-button-group__empty">{{ __('sections.catalog.ui_button_group.empty') }}</p>
@endif
