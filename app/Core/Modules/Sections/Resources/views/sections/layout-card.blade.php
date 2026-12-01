@php
    $pad = in_array($settings['pad'] ?? 'md', ['sm', 'md', 'lg'], true) ? $settings['pad'] : 'md';
    $href = (string) ($settings['href'] ?? '');
@endphp
<div class="fs-card" data-fs-slot="card" data-fs-pad="{{ $pad }}" data-fs-drop>
    @if ($href !== '')
        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-card__link" href="{{ $href }}" aria-hidden="true" tabindex="-1"></a>
    @endif
    @foreach ($children ?? [] as $child)
        {!! $child['html'] !!}
    @endforeach
</div>
