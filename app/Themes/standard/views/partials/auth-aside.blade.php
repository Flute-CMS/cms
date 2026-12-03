@php
    $modalImage = config('auth.modal_image');
@endphp
@if (!empty($modalImage))
    <aside class="auth-combined__aside" aria-hidden="true">
        <img class="auth-aside__image" src="{{ asset($modalImage) }}" alt="" loading="lazy" />
    </aside>
@endif
