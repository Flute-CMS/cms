@php($items = $value ?? [])
@if(count($items) === 0)
    <span class="player-cell-empty">—</span>
@else
    <span class="player-idents">
        @foreach($items as $item)
            <button type="button" class="player-idents__item" data-flute-copy="{{ $item['ref'] }}" data-tooltip="{{ $item['label'] }} · {{ $item['ref'] }}" aria-label="{{ $item['label'] }}">
                <x-icon :path="$item['icon']" />
            </button>
        @endforeach
    </span>
@endif
