@props(['to' => 'login', 'type' => 'primary', 'size' => 'medium', 'href' => null])
@php
    // Opens the site's login/top-up window when auth.only_modal / lk.only_modal is set, the page otherwise; `href` wins over both.
    // A top-up button is left out while the site takes no top-ups: it would open an empty window.
    [$modal, $route, $label] = $to === 'topup'
        ? [config('lk.only_modal') ? 'lk-modal' : null, 'lk', 'def.top_up']
        : [config('auth.only_modal') ? 'auth-modal' : null, 'login', 'def.login'];
    $label = trim((string) $slot) !== '' ? $slot : __($label);
    $window = !$href && $modal !== null;
    $extra = $window ? ['data-modal-open' => $modal] : [];
@endphp
@if ($to !== 'topup' || payments()->isTopUpAvailable())
    <x-button :type="$type" :size="$size" :href="$window ? null : url($href ?: route($route))" htmlType="button"
        :attributes="$attributes->merge($extra)">{{ $label }}</x-button>
@endif
