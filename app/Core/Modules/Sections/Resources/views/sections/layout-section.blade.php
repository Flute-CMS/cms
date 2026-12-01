@php
    $anchor = preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string) ($settings['anchor'] ?? '')) === 1
        ? $settings['anchor']
        : null;
@endphp
@if (!empty($settings['image']))
    @php($focus = media_focus($settings['image']))
    <div class="fs-section__media" data-fs-slot="media" style="background-image:url('{{ asset($settings['image']) }}'){{ $focus !== '' ? '; background-position: ' . $focus : '' }}"></div>
@endif
<div class="fs-section__inner" @if ($anchor) id="{{ $anchor }}" @endif>
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'section'])
    <div class="fs-section__body" data-fs-drop>
        @foreach ($children ?? [] as $child)
            {!! $child['html'] !!}
        @endforeach
    </div>
</div>
