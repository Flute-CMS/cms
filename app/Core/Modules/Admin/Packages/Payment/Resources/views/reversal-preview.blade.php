@php
    /** @var string $name credited account */
    /** @var float $before balance now */
    /** @var float $after balance after the full / default action */
    /** @var string $unit balance unit */
    /** @var array<string, scalar> $calc data for the live recompute (refund only) */
    /** @var bool $blocks the action leaves a debt and blocks purchases */
@endphp
{{-- Before → after of a money action; the refund modal recomputes the after side live, with the same proportional rule as RefundService. --}}
<div class="player-preview pay-preview" data-pay-preview
    @foreach($calc as $k => $v) data-{{ $k }}="{{ $v }}" @endforeach
    data-unit="{{ $unit }}">
    <span class="player-preview__label">{{ __('admin-payment.preview.balance_of', [':name' => $name]) }}</span>
    <div class="player-preview__row">
        <span class="player-preview__side">
            <span class="player-preview__value">{{ number_format($before, 2, '.', ' ') }} {{ $unit }}</span>
        </span>
        <x-icon path="sl.linear.arrow-right" class="player-preview__arrow" />
        <span class="player-preview__side player-preview__side--after">
            <span class="player-preview__value {{ $after < 0 ? 'is-negative' : '' }}" data-pay-after>{{ number_format($after, 2, '.', ' ') }} {{ $unit }}</span>
        </span>
    </div>
    <p class="pay-preview__note" data-pay-block @if(!$blocks) hidden @endif>
        <x-icon path="sl.linear.lock" /> {{ __('admin-payment.preview.blocks') }}
    </p>
</div>
