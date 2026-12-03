@php
    $socials = is_array($data['socials'] ?? null) ? $data['socials'] : [];
@endphp
<div class="fs-socials__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'socials'])
    @if ($socials !== [])
        <div class="fs-socials__list" data-fs-slot="items">
            @foreach ($socials as $social)
                @php($shown = \Flute\Core\Modules\Sections\Sections\Catalog\SocialsSection::present((string) $social['url']))
                <a class="fs-socials__link {{ $shown['brand'] }} @if (empty($settings['show_labels'])) is-icon @endif" href="{{ $social['url'] }}"
                    target="_blank" rel="noopener" aria-label="{{ transValue($social['name']) }}">
                    @if (!empty($social['icon']))
                        <x-icon path="{{ $social['icon'] }}" aria-hidden="true" />
                    @endif
                    @if (!empty($settings['show_labels']))
                        <span class="fs-socials__text">
                            <span class="fs-socials__name">{{ transValue($social['name']) }}</span>
                            <span class="fs-socials__handle">{{ $shown['handle'] }}</span>
                        </span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
</div>
