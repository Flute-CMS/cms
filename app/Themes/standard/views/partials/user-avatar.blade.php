@php
    $size = (int) ($size ?? 0);
    $rounded = ($rounded ?? true) !== false;
    $frameScale = (float) ($frameScale ?? 1.34);

    $vars = [];
    if ($size > 0) {
        $vars[] = '--flute-avatar-size:' . $size . 'px';
    }
    if (abs($frameScale - 1.34) > 0.0001) {
        $vars[] = '--flute-avatar-frame-scale:' . $frameScale;
    }

    $classes = trim('flute-avatar ' . ($rounded ? '' : 'flute-avatar--square ') . ($class ?? ''));
@endphp
{{-- data-avatar-user: live-update hook (profile-live.js swaps img/frame on user-change). --}}
<span class="{{ $classes }}"@if (!empty($userId)) data-avatar-user="{{ $userId }}"@endif @if ($vars) style="{{ implode(';', $vars) }}"@endif>
    <img class="flute-avatar__img" src="{{ $url }}" alt="{{ $alt ?? '' }}" loading="lazy">
    @if (!empty($frame))
        {{-- A deleted/missing frame asset must not paint a broken-image box. --}}
        <img class="flute-avatar__frame" src="{{ $frame }}" alt="" aria-hidden="true" data-img-error="remove">
    @endif
</span>
