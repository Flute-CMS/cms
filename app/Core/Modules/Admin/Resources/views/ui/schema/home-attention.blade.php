@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $id = $component->getId();
    $rows = $component->getChildren();
    // A long queue would push everything else off the first screens: the rest opens on demand.
    $shown = 6;
    $rest = count($rows) > $shown + 1 ? array_slice($rows, $shown) : [];
    $first = $rest === [] ? $rows : array_slice($rows, 0, $shown);
@endphp
<div class="flute-attn" @if($id) data-flute-component="{{ $id }}" @endif>
    <div class="flute-attn__list">
        @foreach($first as $row)
            @include('admin::ui.schema.partials.attention-row', ['row' => $row])
        @endforeach
    </div>
    @if($rest !== [])
        <details class="flute-attn__more">
            <summary class="flute-attn__toggle">
                <span class="flute-attn__toggle-open">{{ __('admin-home.attention.more', ['count' => count($rest)]) }}</span>
                <span class="flute-attn__toggle-close">{{ __('admin-home.attention.less') }}</span>
                <x-icon path="sl.linear.alt-arrow-down" />
            </summary>
            <div class="flute-attn__list">
                @foreach($rest as $row)
                    @include('admin::ui.schema.partials.attention-row', ['row' => $row])
                @endforeach
            </div>
        </details>
    @endif
</div>
