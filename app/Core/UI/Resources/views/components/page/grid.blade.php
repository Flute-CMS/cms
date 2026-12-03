@props(['columns' => 3])
<div {{ $attributes->merge(['class' => 'page-grid']) }} style="--page-grid-columns: {{ max(1, min(8, (int) $columns)) }}">{{ $slot }}</div>
