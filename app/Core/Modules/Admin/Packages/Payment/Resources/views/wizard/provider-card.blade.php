@php
    /** @var array<string, mixed> $card {@see \Flute\Admin\Packages\Payment\Support\ProviderPicker::card()} */
    /** @var string $installing module key being installed */
    /** @var bool $picked preselected */
    $busy = $installing !== '' && strcasecmp((string) $card['value'], 'module:' . $installing) === 0;
    $picked = ($picked ?? false) || $busy;
@endphp
<label @class(['pay-card', 'is-installing' => $busy, 'is-disabled' => $card['disabled']])
    data-pay-card data-search="{{ $card['search'] }}" data-regions="{{ implode(' ', $card['regions']) }}">
    <input type="radio" name="provider" value="{{ $card['value'] }}"
        data-cta="{{ $card['cta'] }}" data-action="{{ $card['action'] }}" data-more="{{ $card['more'] }}"
        @checked($picked) @disabled($card['disabled'])>
    <span class="pay-card__logo" aria-hidden="true">
        <span class="pay-card__initial">{{ $card['initial'] }}</span>
        @if(!empty($card['logo']))
            <img src="{{ $card['logo'] }}" alt="" loading="lazy" decoding="async" data-loaded-class="is-loaded" data-img-error="remove">
        @endif
    </span>
    <span class="pay-card__body">
        <span class="pay-card__name">{{ $card['name'] }}</span>
        @if($busy)
            <span class="pay-card__line pay-card__progress" role="status">
                <span class="pay-card__spin" aria-hidden="true"></span>
                <span data-pay-progress>{{ __('admin-payment.wizard.provider.installing') }}</span>
            </span>
        @elseif($card['line'] !== '')
            <span class="pay-card__line">{{ $card['line'] }}</span>
        @endif
    </span>
    @if(!empty($card['badge']))
        <span class="flute-badge flute-badge--{{ $card['badge']['tone'] }} pay-card__badge">{{ __($card['badge']['label']) }}</span>
    @endif
    <span class="pay-card__check" aria-hidden="true"></span>
</label>
