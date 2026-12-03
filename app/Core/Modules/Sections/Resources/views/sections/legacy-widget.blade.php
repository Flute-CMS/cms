@php
    // Public = widget HTML; Studio = placeholder; hidden/missing = HTML marker only.
    $widgetHtml = (string) ($data['html'] ?? '');
    $isPlaceholder = !empty($data['placeholder']);
    $widgetName = (string) ($data['widget'] ?? ($settings['widget'] ?? ''));
@endphp
@if ($widgetHtml !== '')
    <div class="fs-legacy-widget__body">{!! $widgetHtml !!}</div>
@elseif ($isPlaceholder)
    <div class="fs-legacy-widget__placeholder">
        <span class="fs-legacy-widget__badge">{{ __('sections.catalog.legacy_widget.badge') }}</span>
        <span class="fs-legacy-widget__name">{{ $widgetName !== '' ? $widgetName : __('sections.catalog.legacy_widget.unknown') }}</span>
        @if (!empty($data['missing']))
            <span class="fs-legacy-widget__missing">{{ __('sections.catalog.legacy_widget.missing') }}</span>
        @endif
    </div>
@elseif (!empty($data['hidden']))
    <!-- fs-legacy-widget:hidden -->
@elseif (!empty($data['missing']))
    <!-- fs-legacy-widget:missing {{ $widgetName }} -->
@else
    <!-- fs-legacy-widget:empty -->
@endif
