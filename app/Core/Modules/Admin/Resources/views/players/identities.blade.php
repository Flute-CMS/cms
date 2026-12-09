@php
    /** @var list<array{id: int, type: string, icon: string, ref: string, label: string, name?: string, href?: string}> $identities */
    $canUnlink ??= false;
@endphp
@if(count($identities) > 0)
    <ul class="player-idents-list">
        @foreach($identities as $identity)
            <li class="player-idents-list__row">
                <x-icon :path="$identity['icon']" />
                <span class="player-idents-list__label" @if($identity['type'] === 'user') data-tooltip="{{ __('admin-players.identity_user_hint') }}" @endif>{{ $identity['label'] }}</span>
                @if(isset($identity['href']))
                    <a class="player-idents-list__ref" href="{{ $identity['href'] }}" title="{{ $identity['name'] }}">{{ $identity['name'] }}</a>
                @else
                    <button
                        type="button"
                        class="player-idents-list__ref"
                        data-flute-copy="{{ $identity['ref'] }}"
                        data-tooltip="{{ __('def.copy') }}"
                    >{{ $identity['ref'] }}</button>
                @endif
                @if($canUnlink && $identity['id'] > 0 && $identity['type'] !== 'user')
                    <button
                        type="button"
                        class="player-idents-list__unlink"
                        data-flute-action="unlinkIdentity"
                        data-row-id="{{ $identity['id'] }}"
                        data-confirm="{{ __('admin-players.unlink.confirm', ['name' => $identity['label'] . ' ' . $identity['ref']]) }}"
                        data-confirm-ok="{{ __('admin-players.unlink.button') }}"
                        data-tooltip="{{ __('admin-players.unlink.button') }}"
                        aria-label="{{ __('admin-players.unlink.button') }}"
                    ><x-icon path="sl.linear.link-broken" /></button>
                @endif
            </li>
        @endforeach
    </ul>
@else
    <p class="player-idents-list__empty">{{ __('admin-players.no_identities') }}</p>
@endif
