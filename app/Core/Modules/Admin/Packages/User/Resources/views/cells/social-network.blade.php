@php
    /** @var array $row */
    $icon = (string) ( $row['icon'] ?? '' );
    // SocialNetwork::$icon is either an icon path (fontawesome.brands.steam) or
    // an uploaded image; both live in that one column.
    $isImage = $icon !== '' && ( str_contains($icon, '/') || str_starts_with($icon, 'http') );
@endphp
<span class="flute-social-net">
    @if($isImage)
        <img src="{{ str_starts_with($icon, 'http') ? $icon : url($icon) }}" alt="" loading="lazy" data-img-error="remove">
    @elseif($icon !== '')
        <x-icon :path="$icon" />
    @else
        <x-icon path="sl.linear.global" />
    @endif
    <span>{{ $row['network'] ?? '—' }}</span>
</span>
