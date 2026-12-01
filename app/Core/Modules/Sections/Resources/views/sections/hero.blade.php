@if (!empty($settings['image']))
    @php($focus = media_focus($settings['image']))
    <div class="fs-hero__bg" data-fs-slot="media" style="background-image:url('{{ asset($settings['image']) }}'){{ $focus !== '' ? '; background-position: ' . $focus : '' }}"></div>
@endif
<div class="fs-hero__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'hero', 'tag' => 'h1'])
    @php($hasCta = !empty($settings['cta_label']) && !empty($settings['cta_url']))
    @php($hasCta2 = !empty($settings['cta2_label']) && !empty($settings['cta2_url']))
    @php($stats = \Flute\Core\Modules\Sections\Sections\Catalog\HeroSection::stats($settings))
    @if ($hasCta || $hasCta2)
        <div class="fs-hero__actions" data-fs-slot="actions">
            @if ($hasCta)
                <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-hero__cta" href="{{ $settings['cta_url'] }}">{{ $settings['cta_label'] }}</a>
            @endif
            @if ($hasCta2)
                <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-hero__cta fs-hero__cta--quiet" href="{{ $settings['cta2_url'] }}">{{ $settings['cta2_label'] }}</a>
            @endif
        </div>
    @endif
    @if ($stats !== [])
        <dl class="fs-hero__stats" data-fs-slot="stats">
            @foreach ($stats as $stat)
                <div class="fs-hero__stat">
                    <dd class="fs-hero__stat-value">{{ $stat['value'] }}</dd>
                    <dt class="fs-hero__stat-label">{{ $stat['label'] }}</dt>
                </div>
            @endforeach
        </dl>
    @endif
    @if (is_array($data['server'] ?? null))
        @php($server = $data['server'])
        <div class="fs-hero__server {{ !empty($server['online']) ? 'is-online' : 'is-offline' }}" data-fs-slot="server">
            <span class="fs-hero__server-name">{{ $server['name'] ?? '' }}</span>
            <span class="fs-hero__server-state">
                @if (!empty($server['online']))
                    {{ __('sections.catalog.hero.online') }} <b>{{ (int) ($server['players'] ?? 0) }}</b>/{{ (int) ($server['max_players'] ?? 0) }}
                @else
                    {{ __('sections.catalog.hero.offline') }}
                @endif
            </span>
            @if (is_array($server['connect'] ?? null))
                <x-server-connect :server="$server['connect']" />
            @else
                <span class="fs-hero__server-address">{{ $server['address'] ?? '' }}</span>
            @endif
        </div>
    @endif
</div>
