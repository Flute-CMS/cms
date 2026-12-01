@props(['label' => '', 'state' => null])
@php($state = in_array((string) $state, ['success', 'warning', 'danger', 'accent'], true) ? (string) $state : null)
<div {{ $attributes->merge(['class' => 'page-stats__item']) }}>
    <dt class="page-stats__label">@if ($state)<span class="page-stats__dot page-stats__dot--{{ $state }}" aria-hidden="true"></span>@endif{{ $label }}</dt>
    <dd class="page-stats__value">{{ $slot }}</dd>
</div>
