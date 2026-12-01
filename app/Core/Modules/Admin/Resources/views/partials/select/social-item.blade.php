@php
    /** @var \Flute\Core\Database\Entities\SocialNetwork $item */
    /** @var string $text */
    $icon = (string) ( $item->icon ?? '' );
    $isImage = $icon !== '' && ( str_contains($icon, '/') || str_starts_with($icon, 'http') );
@endphp
<div class="ts-opt--rich social-opt social-opt--compact">
    <span class="social-opt__icon">
        @if($isImage)
            <img src="{{ str_starts_with($icon, 'http') ? $icon : url($icon) }}" alt="" loading="lazy" data-img-error="remove">
        @elseif($icon !== '')
            <x-icon :path="$icon" />
        @else
            <x-icon path="sl.linear.global" />
        @endif
    </span>
    <span class="social-opt__label">{{ $text }}</span>
</div>
