@props(['server' => null, 'button' => true, 'part' => 'all'])
@php
    // The primary address is printed; server-connect.js swaps in the visitor's pick for spare addresses, so a cached page fits everyone.
    // part: all = address + choice + Connect; menu = choice only; data = nothing visible.
    // With menu/data, elements carrying data-server-connect-for="<id>" follow the pick.
    $payload = $server instanceof \Flute\Core\Database\Entities\Server
        ? \Flute\Core\Servers\ConnectAddresses::payload($server)
        : (is_array($server) ? $server : []);
    $addresses = array_values(array_filter(
        is_array($payload['addresses'] ?? null) ? $payload['addresses'] : [],
        static fn ($a): bool => is_array($a) && is_string($a['address'] ?? null) && $a['address'] !== '',
    ));
    $primary = $addresses[0]['address'] ?? '';
    $spare = count($addresses) > 1;
    $connect = !empty($payload['steam']) && $primary !== '' ? \Flute\Core\Servers\ConnectAddresses::steamLink($primary) : null;
    $button = filter_var($button, FILTER_VALIDATE_BOOLEAN);
    $part = in_array($part, ['all', 'menu', 'data'], true) ? $part : 'all';
    $serverConnectCounter = ($GLOBALS['__fluteServerConnectCounter'] ?? 0) + 1;
    $GLOBALS['__fluteServerConnectCounter'] = $serverConnectCounter;
    $id = (string) (int) ($payload['id'] ?? 0);
    $timing = $spare ? \Flute\Core\Servers\ConnectAddresses::timing() : [];
    $menuId = 'server-connect-' . $id . '-' . $serverConnectCounter;
@endphp
@if ($primary !== '' && ($part === 'all' || $spare))
    <div {{ $attributes->merge(['class' => 'server-connect']) }} @if ($part === 'data') hidden @endif
        @if ($spare) data-server-connect="{{ $id }}" data-addresses="{{ json_encode($addresses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" data-country-url="{{ url('visitor/country') }}" data-remember-auto="{{ $timing['auto_hours'] }}" data-remember-own="{{ $timing['own_days'] }}" data-check-ms="{{ $timing['check_ms'] }}" @endif>
        @if ($part === 'all')
            <x-copy-value :value="$primary" :data-server-connect-for="$spare ? $id : null" />
        @endif
        @if ($spare && $part !== 'data')
            <x-dropdown :id="$menuId" :label="__('def.server_connect.choose')" icon="sl.linear.alt-arrow-down" placement="bottom-end" class="button--sm button--ghost server-connect__menu">
                <x-menu.item selection-mode="single" :selected="true" data-server-connect-pick="" :data-server-connect-for="$id">{{ __('def.server_connect.auto') }}</x-menu.item>
                @foreach ($addresses as $address)
                    <x-menu.item selection-mode="single" :description="$address['address']" :data-server-connect-pick="$address['address']" :data-server-connect-for="$id">{{ ($address['label'] ?? '') !== '' ? $address['label'] : (!empty($address['primary']) ? __('def.server_connect.primary') : $address['address']) }}</x-menu.item>
                @endforeach
            </x-dropdown>
        @endif
        @if ($spare)
            <script type="module" src="@at('Core/UI/Resources/assets/kit/server-connect.js', true)" @nonce></script>
        @endif
        @if ($part === 'all' && $button && $connect !== null)
            <x-button type="secondary" size="small" :href="$connect" is-link :data-server-connect-for="$spare ? $id : null">{{ __('def.server_connect.connect') }}</x-button>
        @endif
    </div>
@endif
