{{-- Generic picker driven by profile-editor.js: items {id, name, description?, img?, class?, price?, owned?}; without `owned` an item counts as owned.
     Params: $kind, $cosKind (shop kind sent as `kind`), $title, $mode, $endpoint, $purchaseEndpoint, $items, $selected,
     $tile (avatar|effect|card|name), $avatarUrl, $userName, $emptyText, $currency. --}}
@php
    $items = collect($items)->values();
    $isOwned = static fn (array $i) => ($i['owned'] ?? true) || (float) ($i['price'] ?? 0) <= 0;
    $groups = array_filter([
        'owned' => $items->filter($isOwned)->prepend(null)->values(),
        'shop' => $items->reject($isOwned)->values(),
    ], static fn ($g) => $g->isNotEmpty());
    $showGroupTitles = isset($groups['shop']);
    $searchable = $items->count() > 12;
    $currency = $currency ?? (string) config('lk.currency_view');
@endphp
<div class="pe-picker" data-pe-picker="{{ $kind }}" data-cos-kind="{{ $cosKind }}" data-mode="{{ $mode }}"
    data-endpoint="{{ $endpoint }}" data-purchase-endpoint="{{ $purchaseEndpoint ?? '' }}"
    data-selected="{{ $selected ?? 'none' }}" data-kind-label="{{ $title }}" data-currency="{{ $currency }}"
    data-l-apply="{{ __('def.apply') }}"
    data-l-buy="{{ __('profile.edit.shell.buy_for', ['price' => '__PRICE__']) }}"
    data-l-short="{{ __('profile.edit.shell.not_enough', ['price' => '__PRICE__']) }}"
    data-l-confirm="{{ __('profile.edit.shell.buy_confirm', ['name' => '__NAME__', 'price' => '__PRICE__']) }}"
    hidden>
    <header class="pe-picker__head">
        <button type="button" class="pe__icon-btn" data-pe-back aria-label="{{ __('profile.edit.shell.picker_back') }}">
            <x-icon path="sl.linear.alt-arrow-left" />
        </button>
        <h3 class="pe-picker__title">{{ $title }}</h3>
        @if ($searchable)
            <label class="cos-search">
                <x-icon path="sl.linear.magnifer" />
                <input type="search" data-pe-search placeholder="{{ __('profile.edit.shell.search') }}"
                    aria-label="{{ __('profile.edit.shell.search') }}" autocomplete="off">
            </label>
        @endif
    </header>

    <div class="pe-picker__body">
        @if ($items->isEmpty())
            <div class="pe-picker__empty">
                <x-icon path="sl.linear.hourglass-line" />
                <p>{{ $emptyText }}</p>
                <p class="pe-picker__empty-hint">{{ __('profile.edit.shell.picker_empty_hint') }}</p>
            </div>
        @else
            @foreach ($groups as $group => $groupItems)
                @if ($showGroupTitles)
                    <h4 class="pe-picker__group">{{ __('profile.edit.shell.group_' . $group) }}</h4>
                @endif
                <div class="cos-grid cos-grid--{{ $tile }}" role="listbox" aria-label="{{ $title }}">
                    @foreach ($groupItems as $item)
                        @php
                            $id = $item ? (string) $item['id'] : 'none';
                            $name = $item['name'] ?? __('profile.frames.none');
                            $active = (string) ($selected ?? 'none') === $id;
                            $locked = $group === 'shop';
                            $price = $locked ? (float) $item['price'] : 0;
                            $priceText = rtrim(rtrim(number_format($price, 2, '.', ' '), '0'), '.') . ' ' . $currency;
                        @endphp
                        <button type="button" class="cos-tile{{ $active ? ' is-active' : '' }}{{ $locked ? ' is-locked' : '' }}"
                            data-pe-item data-id="{{ $id }}" data-name="{{ $name }}"
                            data-desc="{{ $item['description'] ?? '' }}" data-search="{{ mb_strtolower($name) }}"
                            data-img="{{ $item['img'] ?? '' }}" data-fx="{{ $item['fx'] ?? '' }}" data-class="{{ $item['class'] ?? '' }}"
                            data-owned="{{ $locked ? '0' : '1' }}" data-price="{{ $price }}"
                            role="option" aria-selected="{{ $active ? 'true' : 'false' }}"
                            aria-label="{{ $name }}{{ $locked ? ', ' . $priceText : '' }}"
                            data-tooltip="{{ $name }}" data-tooltip-placement="bottom">
                            @switch($tile)
                                @case('effect')
                                    <span class="cos-tile__card" aria-hidden="true">
                                        <span class="cos-tile__banner"></span>
                                        <span class="cos-tile__dot"></span>
                                        <span class="cos-tile__line"></span>
                                        <span class="cos-tile__line cos-tile__line--short"></span>
                                    </span>
                                    @if ($item)
                                        <img class="cos-tile__effect" src="{{ $item['img'] }}" alt="" loading="lazy" decoding="async">
                                    @else
                                        <span class="cos-tile__none"><x-icon path="sl.linear.forbidden-circle" /></span>
                                    @endif
                                @break
                                @case('name')
                                    <span class="cos-tile__nick {{ $item['class'] ?? '' }}" aria-hidden="true">{{ $userName }}</span>
                                @break
                                @case('card')
                                    <span class="cos-tile__mini-card" aria-hidden="true"></span>
                                    @if ($item && !empty($item['img']))
                                        <img class="cos-tile__effect" src="{{ $item['img'] }}" alt="" loading="lazy">
                                    @elseif (!$item)
                                        <span class="cos-tile__none"><x-icon path="sl.linear.forbidden-circle" /></span>
                                    @endif
                                @break
                                @default
                                    <span class="cos-tile__ava" aria-hidden="true">
                                        <img src="{{ $avatarUrl }}" alt="" loading="lazy">
                                        @if ($item)
                                            <img class="cos-tile__frame" src="{{ $item['img'] }}" alt="" loading="lazy">
                                        @endif
                                    </span>
                                    @if (!$item)
                                        <span class="cos-tile__none cos-tile__none--badge"><x-icon path="sl.linear.forbidden-circle" /></span>
                                    @endif
                            @endswitch
                            @if ($locked)
                                <span class="cos-tile__lock" aria-hidden="true"><x-icon path="sl.linear.lock" /></span>
                                <span class="cos-tile__price" aria-hidden="true">{{ $priceText }}</span>
                            @endif
                            <span class="cos-tile__check" aria-hidden="true"><x-icon path="sl.linear.unread" /></span>
                        </button>
                    @endforeach
                </div>
            @endforeach
        @endif
    </div>

    <footer class="pe-picker__foot">
        <p class="pe-picker__note" data-pe-note hidden></p>
        <div class="pe-picker__actions" data-pe-actions>
            <x-button type="ghost" size="small" class="w-auto" data-pe-back>{{ __('def.cancel') }}</x-button>
            <x-button type="secondary" size="small" class="w-auto" data-pe-topup data-modal-open="lk-modal" hidden>
                {{ __('def.top_up') }}
            </x-button>
            @if ($items->isNotEmpty())
                <x-button type="primary" size="small" class="w-auto" data-pe-apply>
                    {{ __('def.apply') }}
                </x-button>
            @endif
        </div>
        <div class="pe-picker__confirm" data-pe-confirm hidden>
            <p data-pe-confirm-text></p>
            <div class="pe-picker__actions">
                <x-button type="ghost" size="small" class="w-auto" data-pe-confirm-no>{{ __('profile.edit.shell.not_now') }}</x-button>
                <x-button type="primary" size="small" class="w-auto" data-pe-confirm-yes>{{ __('profile.edit.shell.buy') }}</x-button>
            </div>
        </div>
    </footer>
</div>
