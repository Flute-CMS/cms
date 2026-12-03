{{-- $picker from Discussion\Wire\EmojiPicker; kit/reactions.js gives each copy its ids and fills the recent picks. --}}
@php
    $panels = [];
    if ($picker['groups'] !== []) {
        $panels[] = ['id' => 'emoji', 'label' => __('discussion.picker.emoji'), 'groups' => $picker['groups'], 'sticker' => false];
    }
    foreach ($picker['packs'] as $pack) {
        $panels[] = ['id' => 'pack-' . $pack['id'], 'label' => $pack['title'], 'cover' => $pack['cover'], 'groups' => [['id' => 'pack', 'label' => null, 'items' => $pack['items']]], 'sticker' => true];
    }
@endphp
<div class="emoji-picker" data-emoji-picker data-mode="{{ $picker['mode'] }}">
    <div class="emoji-picker__head">
        <input type="search" class="input input--sm emoji-picker__search" placeholder="{{ __('discussion.picker.search') }}"
            aria-label="{{ __('discussion.picker.search') }}" autocomplete="off" enterkeyhint="search" data-picker-search>
    </div>
    @if (count($panels) > 1)
        <div class="emoji-picker__tabs" role="tablist" aria-label="{{ __('discussion.picker.tabs') }}">
            @foreach ($panels as $panel)
                <button type="button" class="emoji-picker__tab" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}"
                    title="{{ $panel['label'] }}" aria-label="{{ $panel['label'] }}" data-picker-tab="{{ $panel['id'] }}">
                    @if ($panel['sticker']) {!! $panel['cover'] !!} @else <x-icon path="sl.linear.smile-circle" aria-hidden="true" /> @endif
                </button>
            @endforeach
        </div>
    @endif
    <div class="emoji-picker__body">
        @foreach ($panels as $panel)
            <div class="emoji-picker__panel" role="tabpanel" aria-label="{{ $panel['label'] }}" data-picker-panel="{{ $panel['id'] }}" @if (!$loop->first) hidden @endif>
                @if ($loop->first)
                    <section class="emoji-picker__section" data-picker-recent hidden>
                        <h3 class="emoji-picker__label">{{ __('discussion.picker.recent') }}</h3>
                        <div class="emoji-picker__grid" role="group" aria-label="{{ __('discussion.picker.recent') }}"></div>
                    </section>
                @endif
                @foreach ($panel['groups'] as $group)
                    <section class="emoji-picker__section" data-picker-group>
                        @if ($group['label'] !== null) <h3 class="emoji-picker__label">{{ $group['label'] }}</h3> @endif
                        <div @class(['emoji-picker__grid', 'emoji-picker__grid--stickers' => $panel['sticker']]) role="group" aria-label="{{ $group['label'] ?? $panel['label'] }}">
                            @foreach ($group['items'] as $item)
                                <button type="button" class="emoji-picker__cell" tabindex="-1" title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}"
                                    data-pick="{{ $item['key'] }}" data-insert="{{ $item['text'] }}" data-search="{{ $item['search'] }}">{!! $item['html'] !!}</button>
                            @endforeach
                        </div>
                    </section>
                @endforeach
                <p class="emoji-picker__empty" data-picker-empty hidden>{{ __('discussion.picker.nothing') }}</p>
            </div>
        @endforeach
    </div>
</div>
