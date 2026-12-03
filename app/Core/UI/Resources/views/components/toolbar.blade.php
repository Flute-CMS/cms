@props(['vertical' => false, 'attached' => false])
<div {{ $attributes->merge(['class' => trim('toolbar' . ($vertical ? ' toolbar--vertical' : '') . ($attached ? ' toolbar--attached' : ''))]) }} role="toolbar">{{ $slot }}</div>
