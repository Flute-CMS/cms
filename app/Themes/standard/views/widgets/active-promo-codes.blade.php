<x-card class="widget widget--promo-codes">
    <x-slot name="header">
        <h5 class="widget__title">
            <span class="widget__title-icon"><x-icon path="sl.linear.ticket" /></span>
            {{ __('widgets.active_promo_codes') }}
            @if (!empty($promoCodes))
                <span class="widget__count"><x-badge>{{ count($promoCodes) }}</x-badge></span>
            @endif
        </h5>
    </x-slot>

    @if (!empty($promoCodes))
        <div class="widget__list">
            @foreach ($promoCodes as $promoCode)
                <div class="widget__row">
                    <span class="widget--promo-codes__discount"
                        data-tooltip="{{ $promoCode->type === 'percentage' ? __('widgets.discount.percentage', ['value' => $promoCode->value]) : __('widgets.discount.amount', ['value' => $promoCode->value, 'currency' => config('lk.currency_view')]) }}">
                        @if ($promoCode->type === 'percentage')
                            -{{ $promoCode->value }}%
                        @else
                            +{{ $promoCode->value }}
                        @endif
                    </span>
                    <div class="widget__row-body">
                        <x-chip variant="tertiary" size="sm" class="widget--promo-codes__code">{{ $promoCode->code }}</x-chip>
                        @if ($promoCode->expires_at)
                            <span class="widget__row-sub"
                                data-tooltip="{{ __('widgets.expires') }}: {{ carbon($promoCode->expires_at)->format('d.m.Y H:i') }}">
                                {{ carbon($promoCode->expires_at)->diffForHumans() }}
                            </span>
                        @endif
                    </div>
                    <button type="button"
                        class="widget__row-meta widget--promo-codes__copy"
                        data-copy-toast="{{ $promoCode->code }}" data-copied-message="{{ __('widgets.promo_code_copy_success') }}"
                        data-tooltip="{{ __('def.copy') }}">
                        <x-icon path="sl.linear.copy" />
                    </button>
                </div>
            @endforeach
        </div>
    @else
        <div class="widget__empty">
            <x-icon path="sl.linear.ticket" />
            <span>{{ __('widgets.no_promo_codes') }}</span>
        </div>
    @endif
</x-card>
