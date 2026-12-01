@php
    /** @var array<string, mixed> $theme local theme row with `skins` */
    /** @var array<string, mixed>|null $market its catalogue entry, when it has one */
    $active = $theme['status'] === \Flute\Core\Theme\ThemeManager::ACTIVE;
    $images = (array) ($market['images'] ?? []);
    $preview = \Flute\Admin\Packages\Theme\Support\ThemePreviewImage::url((string) $theme['key']);
    $description = trim((string) ($market['description'] ?? '')) ?: trim((string) __($theme['description'] ?? ''));
@endphp
<div class="mp-product">
    <div class="flute-form-error" data-form-error role="alert" hidden></div>

    @if($active)
        <a class="th-current__preview th-current__preview--wide" href="{{ url('/') }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('admin-theme.index.open_site') }}">
            <iframe src="{{ url('/') }}" loading="lazy" tabindex="-1" aria-hidden="true" title="{{ __('admin-theme.index.preview_title') }}"></iframe>
        </a>
    @elseif($images === [] && $preview !== null)
        @include('admin-marketplace::partials.gallery', ['images' => [$preview], 'name' => $theme['name']])
    @elseif($images !== [])
        @include('admin-marketplace::partials.gallery', ['images' => $images, 'name' => $theme['name']])
    @else
        <div class="th-card__preview th-card__preview--blank th-card__preview--wide">
            <span class="th-card__word">{{ $theme['name'] }}</span>
            <span class="th-card__note">{{ __('admin-theme.view.no_preview') }}</span>
        </div>
    @endif

    <section class="mp-section">
        <h2 class="mp-section__title">{{ __('admin-marketplace.labels.about') }}</h2>
        @if($description !== '')
            <div class="mp-prose">{!! markdown()->parse($description) !!}</div>
        @else
            <p class="mp-muted">{{ __('admin-marketplace.messages.no_description') }}</p>
        @endif
    </section>

    @if(!empty($theme['skins']))
        @include('admin-marketplace::partials.variants', ['variants' => $theme['skins']])
        <p class="mp-muted">{{ __('admin-theme.view.skins_hint') }}</p>
    @endif
</div>
@include('admin-marketplace::script')
