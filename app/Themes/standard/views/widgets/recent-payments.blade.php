<x-card class="widget widget--recent-payments">
    <x-slot name="header">
        <h5 class="widget__title">
            <span class="widget__title-icon"><x-icon path="sl.linear.wallet" /></span>
            {{ __('widgets.recent_payments') }}
            @if (!empty($payments))
                <span class="widget__count"><x-badge>{{ count($payments) }}</x-badge></span>
            @endif
        </h5>
    </x-slot>

    @if (!empty($payments))
        <div class="widget__list" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
            @foreach ($payments as $payment)
                <a href="{{ url('profile/' . $payment->user->getUrl()) }}" class="widget__row" data-user-card>
                    <x-avatar :src="$payment->user->getAvatarUrl()" :frame="$payment->user->getAvatarFrame()" alt="{{ $payment->user->name }}" size="sm" />
                    <div class="widget__row-body">
                        <span class="widget__row-title">{!! $payment->user->getDisplayName() !!}</span>
                        <span class="widget__row-sub">
                            {{ $payment->gateway }} ·
                            {{ carbon($payment->paidAt)->setTimezone(new \DateTimeZone(config('app.timezone', 'UTC')))->diffForHumans() }}
                        </span>
                    </div>
                    <span class="widget__row-meta widget--recent-payments__amount">
                        +{{ number_format($payment->amount, 0) }}@if ($payment->currency)<small>{{ $payment->currency->code }}</small>@endif
                    </span>
                </a>
            @endforeach
        </div>
    @else
        <div class="widget__empty">
            <x-icon path="sl.linear.wallet" />
            <span>{{ __('widgets.no_payments') }}</span>
        </div>
    @endif
</x-card>
