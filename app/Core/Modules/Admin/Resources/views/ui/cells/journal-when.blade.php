@php($row = $row ?? [])
<span class="flute-jwhen" title="{{ $row['occurredFull'] ?? '' }}">
    <span class="flute-jwhen__time">{{ $row['occurredTime'] ?? '' }}</span>
    <span class="flute-jwhen__day">{{ $row['occurredDay'] ?? '' }}</span>
</span>
