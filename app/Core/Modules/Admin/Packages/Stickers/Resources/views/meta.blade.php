@php
    /** @var string $id */
    /** @var \Flute\Core\Database\Entities\StickerPack $pack */
    /** @var int $count */
    /** @var list<string> $roles */
@endphp
<div class="stk-meta" data-flute-component="{{ $id }}">
    <p class="stk-meta__line">
        <span class="stk-meta__count">{{ trans_choice('admin-stickers.pack.stickers', $count) }}</span>
        <span class="stk-meta__access">
            @if($roles === [])
                {{ __('admin-stickers.pack.access_all') }}
            @else
                {{ __('admin-stickers.pack.access_roles', [':roles' => implode(', ', $roles)]) }}
            @endif
        </span>
    </p>
    <label class="stk-meta__switch">
        <span>{{ __('admin-stickers.fields.enabled') }}</span>
        @include('admin::ui.cells.toggle', [
            'value' => $pack->enabled,
            'row' => ['id' => $pack->id],
            'action' => 'togglePack',
            'onLabel' => 'admin-stickers.pack.turn_off',
            'offLabel' => 'admin-stickers.pack.turn_on',
        ])
    </label>
</div>
