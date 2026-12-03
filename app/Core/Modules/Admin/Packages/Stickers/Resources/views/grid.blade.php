@php
    /** @var string $id */
    /** @var \Flute\Core\Database\Entities\StickerPack $pack */
    /** @var list<\Flute\Core\Database\Entities\Sticker> $stickers */
    /** @var bool $full */
    use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
    use Flute\Core\Discussion\Stickers\StickerFiles;
    use Flute\Core\Discussion\Stickers\StickerMarkup;

    $last = count($stickers) - 1;
    $describe = StickerPacksPage::actionUrl('describeSticker');
@endphp
<div class="stk-grid" data-flute-component="{{ $id }}">
    @foreach($stickers as $i => $sticker)
        @php
            $items = [];
            if ($i > 0) {
                $items[] = ['label' => 'admin-stickers.sticker.earlier', 'icon' => 'sl.linear.alt-arrow-left', 'action' => 'moveSticker', 'rowId' => $sticker->id, 'params' => ['by' => -1]];
            }
            if ($i < $last) {
                $items[] = ['label' => 'admin-stickers.sticker.later', 'icon' => 'sl.linear.alt-arrow-right', 'action' => 'moveSticker', 'rowId' => $sticker->id, 'params' => ['by' => 1]];
            }
            $items[] = [
                'label' => 'admin-stickers.sticker.delete',
                'icon' => 'sl.linear.trash-bin-minimalistic',
                'action' => 'deleteSticker',
                'rowId' => $sticker->id,
                'confirm' => 'admin-stickers.sticker.delete_confirm',
                'confirmOk' => 'admin-stickers.sticker.delete',
                'danger' => true,
            ];
        @endphp
        <div class="stk-tile">
            <div class="stk-tile__art">{!! StickerMarkup::html($sticker, 'stk-tile__img') !!}</div>
            <form class="stk-tile__emoji" method="post" action="{{ $describe }}" data-flute-form="sticker-emoji-{{ $sticker->id }}" novalidate>
                <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                <input type="hidden" name="id" value="{{ $sticker->id }}">
                <input class="stk-tile__input" type="text" name="emoji" value="{{ $sticker->emoji }}" maxlength="32"
                    placeholder="{{ __('admin-stickers.sticker.emoji_placeholder') }}" aria-label="{{ __('admin-stickers.sticker.emoji') }}"
                    data-tooltip="{{ __('admin-stickers.sticker.emoji_tip') }}" autocomplete="off" data-ai="false" data-sticker-emoji>
            </form>
            <div class="stk-tile__menu"><x-admin::more-menu :items="$items" quiet /></div>
        </div>
    @endforeach
    @unless($full)
        <label class="stk-add">
            <input class="stk-add__input" type="file" multiple accept="image/png,image/webp,image/gif"
                data-sticker-upload="{{ $pack->id }}" aria-label="{{ __('admin-stickers.upload.button') }}">
            <x-icon path="sl.linear.upload" />
            <span class="stk-add__title">{{ __('admin-stickers.upload.button') }}</span>
            <span class="stk-add__hint">{{ __('admin-stickers.upload.hint', [':mb' => StickerFiles::MAX_MB]) }}</span>
        </label>
    @endunless
</div>
