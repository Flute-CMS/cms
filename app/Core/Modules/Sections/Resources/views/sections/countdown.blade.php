@php
    $class = \Flute\Core\Modules\Sections\Sections\Catalog\CountdownSection::class;
    $until = $class::until($settings['until'] ?? null);
    $left = $until ? $class::left($until, new DateTimeImmutable()) : null;
    $over = $left !== null && array_sum($left) === 0;
    $label = trim((string) ($settings['cta_label'] ?? ''));
    $url = trim((string) ($settings['cta_url'] ?? ''));
    $after = trim((string) ($settings['after_title'] ?? ''));
@endphp
<div class="fs-countdown__inner" @if ($until) data-fs-until="{{ $until->format(DATE_ATOM) }}" @endif>
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'countdown'])
    @if ($left !== null)
        <div class="fs-countdown__clock" data-fs-slot="items" role="timer" @if ($over) hidden @endif>
            @foreach (['d', 'h', 'm', 's'] as $unit)
                <div class="fs-countdown__unit">
                    <span class="fs-countdown__value" data-fs-unit="{{ $unit }}">{{ $unit === 'd' ? $left[$unit] : str_pad((string) $left[$unit], 2, '0', STR_PAD_LEFT) }}</span>
                    <span class="fs-countdown__label">{{ __('sections.catalog.countdown.units.' . $unit) }}</span>
                </div>
            @endforeach
        </div>
        <time class="fs-countdown__date" datetime="{{ $until->format(DATE_ATOM) }}" data-fs-when><span data-fs-when-day>{{ $until->format('d.m.Y') }}</span> <span data-fs-when-time>{{ $until->format('H:i') }}</span></time>
        @if ($after !== '')
            <p class="fs-countdown__after" data-fs-after @unless ($over) hidden @endunless>{{ $after }}</p>
        @endif
    @endif
    @if ($label !== '' && $url !== '')
        <div class="fs-countdown__actions"><a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-button" href="{{ $url }}">{{ $label }}</a></div>
    @endif
</div>
