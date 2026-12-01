@php
    /** @var array{label: string, logo: ?string} $plugin */
@endphp
@if(!empty($plugin['logo']))
    <img class="sv-plugin-logo" src="{{ $plugin['logo'] }}" alt="" loading="lazy">
@endif
