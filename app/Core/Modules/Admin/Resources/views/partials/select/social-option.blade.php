@php
    /** @var \Flute\Core\Database\Entities\SocialNetwork $item */
    /** @var string $text */
    // $icon is an icon path or an uploaded image; a driver name (Steam) is not a phosphor icon.
    $icon = (string) ( $item->icon ?? '' );
    $isImage = $icon !== '' && ( str_contains($icon, '/') || str_starts_with($icon, 'http') );
@endphp
<div class="ts-opt--rich social-opt">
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
    @if(isset($item->enabled) && !$item->enabled)
        <span class="social-opt__note">{{ __('admin-users.fields.social_network.disabled') }}</span>
    @endif
</div>
