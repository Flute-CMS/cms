@php
    $site = config('lk.currency_view');
    $isOwner = user()->isLoggedIn() && user()->id === $user->id;
@endphp

@if (!sizeof($invoices))
    <div class="profile-empty">
        <x-icon path="sl.linear.bill-list" aria-hidden="true" />
        <span>@t('profile.overview.payments.empty')</span>
    </div>
@else
    @if ($paidCount > 0)
        <div class="profile-list__summary">
            {{ __('profile.overview.payments.summary', [
                ':amount' => number_format($paidTotal, 0, '.', ' ') . ' ' . $site,
                ':count' => $paidCount,
            ]) }}
        </div>
    @endif

    <ul class="profile-list">
        @foreach ($invoices as $invoice)
            @php
                $gw = $gateways[$invoice->gateway] ?? null;
                $code = $invoice->currency?->code;
                $paidIn = number_format((float) $invoice->originalAmount, 2, '.', ' ') . ' ' . ($code ?? $site);
                $credited = number_format((float) $invoice->amount, 0, '.', ' ') . ' ' . $site;
                $fromOther = $invoice->payer && $invoice->payer->id !== $user->id;
                $created = carbon($invoice->createdAt);
            @endphp
            <li class="profile-list__row">
                {{-- Glyph is the fallback; CSS hides it while a logo is present. --}}
                <span class="profile-list__logo">
                    @if ($gw?->image)
                        <img src="{{ asset($gw->image) }}" alt="" loading="lazy" data-img-error="remove" />
                    @endif
                    <x-icon path="sl.linear.card" aria-hidden="true" />
                </span>

                <span class="profile-list__main">
                    <span class="profile-list__title">
                        {{ $paidIn }}
                        <x-icon path="sl.linear.arrow-right" class="profile-list__arrow" aria-hidden="true" />
                        {{ $credited }}
                        @if ($gw && $gw->bonus > 0)
                            <span class="profile-list__bonus">{{ __('profile.overview.payments.bonus', [':pct' => rtrim(rtrim(number_format((float) $gw->bonus, 1), '0'), '.')]) }}</span>
                        @endif
                    </span>
                    <span class="profile-list__meta">
                        <span>{{ $gw?->name ?? $invoice->gateway }}</span>
                        <span>{{ __('profile.overview.payments.invoice', [':id' => $invoice->transactionId]) }}</span>
                        <time datetime="{{ $created->toISOString() }}" data-tooltip="{{ $created->format('d.m.Y H:i') }}">{{ $created->diffForHumans() }}</time>
                        @if ($fromOther)
                            <span>{{ __('profile.overview.payments.from', [':name' => $invoice->payer->name]) }}</span>
                        @endif
                        @if ($invoice->recipientSource)
                            <span>{{ __('profile.overview.payments.recipient', [':who' => $invoice->recipientSource]) }}</span>
                        @endif
                    </span>
                </span>

                <span class="profile-list__side">
                    @php($decided = !$invoice->isPaid && (in_array($invoice->status, ['review', 'deciding'], true) || $invoice->status === 'failed' && !empty($invoice->getAdditional()['review']['reason'])))
                    @php($shown = $invoice->status === 'deciding' ? 'review' : $invoice->status)
                    <span class="profile-list__status {{ $invoice->isPaid ? 'is-ok' : 'is-warn' }}">
                        {{ match (true) {
                            $invoice->isPaid => __('profile.overview.payments.paid'),
                            $decided => __('profile.edit.payments.status.' . $shown),
                            default => __('profile.overview.payments.pending'),
                        } }}
                    </span>
                    {{-- No "continue" link for a method the owner turned off: it would lead nowhere. --}}
                    @if ($isOwner && !$invoice->isPaid && ($decided || $gw?->enabled))
                        <a class="profile-list__action" href="{{ url('payment/' . $invoice->transactionId) }}" hx-boost="false">
                            {{ $decided ? __('profile.overview.payments.details') : __('profile.overview.payments.continue') }}
                        </a>
                    @elseif ($isOwner && $invoice->isPaid)
                        <a class="profile-list__action" href="{{ url('lk/success')->addParams(['invoice' => $invoice->transactionId]) }}" hx-boost="false">
                            @t('profile.overview.payments.details')
                        </a>
                    @endif
                </span>
            </li>
        @endforeach
    </ul>

    @if ($isOwner)
        <a class="profile-list__footer" href="{{ url('profile/settings?tab=payments') }}" hx-boost="true" hx-target="#main"
            hx-swap="outerHTML transition:true">
            @t('profile.overview.payments.all')
            <x-icon path="sl.linear.arrow-right" aria-hidden="true" />
        </a>
    @endif
@endif
