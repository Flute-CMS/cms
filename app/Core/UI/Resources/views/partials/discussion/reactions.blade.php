{{-- $row from Discussion\Wire\ReactionStrip; also the whole answer to setting a reaction. Glyph html is built from escaped parts there. --}}
@php
    $flat = (count($row['keys']) === 1 && !$row['open']) || $row['poll'];
    $params = 'data-wire-surface="discussion" data-wire-action="react" data-wire-param-type="' . e($row['type']) . '" data-wire-param-id="' . e($row['subject']) . '"';
    $quick = array_values(array_filter($row['keys'], static fn (array $key): bool => $key['quick']));
    $signIn = $row['poll'] && !$row['can'] && !user()->isLoggedIn();
    $byModal = (bool) config('auth.only_modal');
@endphp
<div @class(['reactions', 'reactions--poll' => $row['poll']]) id="{{ $row['id'] }}" role="group" aria-label="{{ __('discussion.reactions.label') }}">
    @foreach ($row['keys'] as $key)
        @continue($key['count'] === 0 && !($flat && ($row['can'] || $signIn)))
        @if ($signIn && $byModal)
            <button type="button" class="reactions__item" data-modal-open="auth-modal" title="{{ __($key['label']) }}" aria-label="{{ __($key['label']) }}{{ $key['count'] > 0 ? ': ' . $key['count'] : '' }}">
                <span class="reactions__glyph" aria-hidden="true">@if ($key['html'] !== null){!! $key['html'] !!}@else<x-icon :path="$key['icon']" />@endif</span> <span class="reactions__label">{{ __($key['label']) }}</span> <span class="reactions__count" @if ($key['count'] === 0) hidden @endif>{{ $key['count'] }}</span>
            </button>
        @elseif ($signIn)
            <a class="reactions__item" href="{{ url(route('login')) }}" title="{{ __($key['label']) }}" aria-label="{{ __($key['label']) }}{{ $key['count'] > 0 ? ': ' . $key['count'] : '' }}">
                <span class="reactions__glyph" aria-hidden="true">@if ($key['html'] !== null){!! $key['html'] !!}@else<x-icon :path="$key['icon']" />@endif</span> <span class="reactions__label">{{ __($key['label']) }}</span> <span class="reactions__count" @if ($key['count'] === 0) hidden @endif>{{ $key['count'] }}</span>
            </a>
        @elseif ($row['can'])
            <button type="button" @class(['reactions__item', 'reactions__item--sticker' => $key['sticker']]) aria-pressed="{{ $key['mine'] ? 'true' : 'false' }}" title="{{ __($key['label']) }}"
                aria-label="{{ __($key['label']) }}{{ $key['count'] > 0 ? ': ' . $key['count'] : '' }}" data-optimistic {!! $params !!} data-wire-param-key="{{ $key['key'] }}">
                <span class="reactions__glyph" aria-hidden="true">@if ($key['html'] !== null){!! $key['html'] !!}@else<x-icon :path="$key['icon']" />@endif</span>@if ($row['poll']) <span class="reactions__label">{{ __($key['label']) }}</span>@endif <span class="reactions__count" data-optimistic-count @if ($key['count'] === 0) hidden @endif>{{ $key['count'] }}</span>
            </button>
        @else
            <span @class(['reactions__item', 'reactions__item--static', 'reactions__item--sticker' => $key['sticker']]) role="img" title="{{ __($key['label']) }}" aria-label="{{ __($key['label']) }}: {{ $key['count'] }}">
                <span class="reactions__glyph" aria-hidden="true">@if ($key['html'] !== null){!! $key['html'] !!}@else<x-icon :path="$key['icon']" />@endif</span>@if ($row['poll']) <span class="reactions__label">{{ __($key['label']) }}</span>@endif <span class="reactions__count">{{ $key['count'] }}</span>
            </span>
        @endif
    @endforeach
    @if ($row['can'] && !$flat)
        <button type="button" class="reactions__add" data-dropdown-open="{{ $row['id'] }}-add" aria-expanded="false" aria-controls="{{ $row['id'] }}-add"
            aria-label="{{ __('discussion.reactions.add') }}" title="{{ __('discussion.reactions.add') }}"><x-icon path="sl.linear.smile-circle" aria-hidden="true" /></button>
        <div id="{{ $row['id'] }}-add" class="dropdown__popover" data-dropdown="{{ $row['id'] }}-add" data-dropdown-placement="top-start" role="dialog"
            aria-label="{{ __('discussion.reactions.add') }}" hidden>
            <div @class(['dropdown__menu', 'reactions__picker', 'reactions__picker--open' => $row['open']]) data-slot="dropdown-menu" data-reactions-for="{{ $row['id'] }}">
                @if ($quick !== [])
                    <div class="reactions__quick" role="group" aria-label="{{ __('discussion.picker.quick') }}">
                        @foreach ($quick as $key)
                            <button type="button" class="reactions__pick" aria-pressed="{{ $key['mine'] ? 'true' : 'false' }}" title="{{ __($key['label']) }}"
                                aria-label="{{ __($key['label']) }}" {!! $params !!} data-wire-param-key="{{ $key['key'] }}" data-pick="{{ $key['key'] }}"><span class="reactions__glyph" aria-hidden="true">@if ($key['html'] !== null){!! $key['html'] !!}@else<x-icon :path="$key['icon']" />@endif</span></button>
                        @endforeach
                    </div>
                @endif
                @if ($row['open'])
                    <div class="reactions__more" data-picker-src="{{ \Flute\Core\Discussion\Wire\EmojiPicker::address(\Flute\Core\Discussion\Wire\EmojiPicker::REACT, $row['type']) }}" aria-busy="true">
                        <span class="spinner spinner--sm" aria-hidden="true"></span>
                    </div>
                @endif
            </div>
        </div>
        <button type="button" hidden tabindex="-1" {!! $params !!} data-wire-param-key="" data-reactions-send></button>
        @include('ui::partials.discussion.reactions-script')
    @endif
</div>
