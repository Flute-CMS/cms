@php
    $row = $row ?? [];
    $src = is_scalar($value ?? null) ? (string) $value : '';
    $name = (string) ($row['name'] ?? '');
@endphp
{{-- A missing file never becomes a broken <img>: the first letter of the name stands in. --}}
@if($src === '' || !empty($row['fileMissing']))
    <span class="cosmetic-cell-blank" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
@else
    <img class="flute-cell-avatar-frame" src="{{ $src }}" alt="" loading="lazy">
@endif
