@php
    /**
     * Wizard step "Provider": ready providers first, then payment modules to install.
     * A click only selects; payment-provider.js keeps the footer primary in step.
     *
     * @var list<array<string, mixed>> $ready
     * @var list<array<string, mixed>> $more
     * @var list<string> $regions region chips, home first ([] = no chips)
     * @var string $installing module key being installed ('' = none)
     * @var string $statusUrl install progress fragment ('' = no install running)
     * @var bool $canInstall
     * @var bool $browseAll the marketplace answers only a connected key
     */
    $total = count($ready) + count($more);
    $captions = $ready !== [] && $more !== [];
    // The only choice is the answer, picked already.
    $only = $total === 1 && $installing === '';
@endphp
<div class="pay-picker" data-pay-picker
    @if($statusUrl !== '') data-pay-install="{{ $statusUrl }}" data-pay-slow="{{ __('admin-payment.wizard.provider.installing_slow') }}"
        data-pay-failed="{{ __('admin-payment.wizard.provider.install_failed') }}" data-pay-retry="{{ __('admin-payment.wizard.provider.retry') }}" @endif>
    <p class="pay-picker__required" role="alert" data-pay-required hidden>{{ __('admin-payment.wizard.provider.pick_one') }}</p>
    @if($total > 6 || $regions !== [])
        <div class="pay-picker__tools">
            @if($total > 6)
                <label class="pay-picker__search">
                    <x-icon path="sl.linear.magnifer" />
                    <input type="search" placeholder="{{ __('admin-payment.wizard.provider.search') }}" aria-label="{{ __('admin-payment.wizard.provider.search') }}" data-pay-search autocomplete="off">
                </label>
            @endif
            @if($regions !== [])
                <div class="pay-picker__regions" role="group" aria-label="{{ __('admin-payment.wizard.provider.region') }}">
                    <button type="button" class="is-active" aria-pressed="true" data-pay-region="">{{ __('admin-payment.wizard.provider.regions.all') }}</button>
                    @foreach($regions as $region)
                        <button type="button" aria-pressed="false" data-pay-region="{{ $region }}">{{ __('admin-payment.wizard.provider.regions.' . $region) }}</button>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    @if($ready !== [])
        <section class="pay-picker__group" data-pay-group>
            @if($captions)<h2 class="pay-picker__caption">{{ __('admin-payment.wizard.provider.ready') }}</h2>@endif
            <div class="pay-picker__grid" role="radiogroup" aria-label="{{ __('admin-payment.wizard.provider.ready') }}">
                @foreach($ready as $card)
                    @include('admin-payment::wizard.provider-card', ['card' => $card, 'installing' => '', 'picked' => count($ready) === 1 && $installing === ''])
                @endforeach
            </div>
        </section>
    @endif

    @if($more !== [])
        <section class="pay-picker__group" data-pay-group>
            @if($captions)<h2 class="pay-picker__caption">{{ __('admin-payment.wizard.provider.more') }}</h2>@endif
            <div class="pay-picker__grid" role="radiogroup" aria-label="{{ __('admin-payment.wizard.provider.more') }}">
                @foreach($more as $card)
                    @include('admin-payment::wizard.provider-card', ['card' => $card, 'installing' => $installing, 'picked' => $only && !$card['disabled']])
                @endforeach
            </div>
        </section>
    @endif

    <p class="pay-picker__empty" data-pay-empty hidden>
        {{ __('admin-payment.wizard.provider.not_found') }}
        <button type="button" data-pay-reset>{{ __('admin-payment.wizard.provider.reset') }}</button>
    </p>

    @if($more !== [] && !$canInstall)
        <p class="pay-picker__note">{{ __('admin-payment.wizard.provider.ask_owner') }}</p>
    @endif
    @if($browseAll)
        <p class="pay-picker__note">
            <a href="{{ url('/admin/marketplace') }}">{{ __('admin-payment.wizard.provider.browse_all') }}</a>
        </p>
    @endif
</div>
<script src="@at('Core/Modules/Admin/Packages/Payment/Resources/assets/js/payment-provider.js', true)" defer @nonce></script>
