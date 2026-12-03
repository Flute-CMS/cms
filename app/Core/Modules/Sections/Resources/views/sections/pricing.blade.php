@php
    $plans = array_values(array_filter(
        is_array($settings['plans'] ?? null) ? $settings['plans'] : [],
        static fn($plan) => is_array($plan) && trim((string) ($plan['name'] ?? '')) !== '',
    ));
@endphp
<div class="fs-pricing__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'pricing'])
    @if ($plans !== [])
        <div class="fs-pricing__grid" data-fs-slot="items" style="--fs-cols: {{ min(count($plans), 3) }}">
            @foreach ($plans as $plan)
                @php
                    $label = trim((string) ($plan['cta_label'] ?? ''));
                    $url = trim((string) ($plan['cta_url'] ?? ''));
                    $featured = !empty($plan['featured']);
                @endphp
                <article class="fs-pricing__plan {{ $featured ? 'is-featured' : '' }}" data-fs-slot="card">
                    <h3 class="fs-pricing__name">{{ $plan['name'] }}</h3>
                    @if (!empty($plan['price']))
                        <p class="fs-pricing__price">
                            <span class="fs-pricing__amount">{{ $plan['price'] }}</span>
                            @if (!empty($plan['period']))
                                <span class="fs-pricing__period">{{ $plan['period'] }}</span>
                            @endif
                        </p>
                    @endif
                    @php($points = \Flute\Core\Modules\Sections\Sections\Catalog\PricingSection::points($plan['features'] ?? ''))
                    @if ($points !== [])
                        <ul class="fs-pricing__points">
                            @foreach ($points as $point)
                                <li><x-icon path="sl.linear.check-circle" class="fs-pricing__check" aria-hidden="true" /><span>{{ $point }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($label !== '' && $url !== '')
                        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-button" href="{{ $url }}" @unless ($featured) data-fs-style="secondary" @endunless>{{ $label }}</a>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</div>
