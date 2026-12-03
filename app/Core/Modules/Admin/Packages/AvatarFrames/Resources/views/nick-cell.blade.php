@php($row = $row ?? [])
<span class="nick-cell"><span class="{{ is_scalar($value ?? null) ? $value : '' }}">{{ $row['name'] ?? '' }}</span></span>
