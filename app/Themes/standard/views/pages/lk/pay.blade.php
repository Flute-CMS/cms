@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@php
    $payerFields = $payerFields ?? [];
    $payer = $payer ?? ['values' => [], 'errors' => []];
    $checkout = $checkout ?? null;
    $domain = payments()->gateways()->definition($gateway->adapter)?->i18nDomain ?? strtolower($gateway->adapter);
    $review = $checkout?->review;
    // A transfer staff are checking or refused: no details, only where it stands.
    $decision = $checkout === null && $payerFields === [] ? (string) $invoice->status : null;
    $decision = $decision === 'deciding' ? 'review' : $decision;
    $reason = (string) ($invoice->getAdditional()['review']['reason'] ?? '');
@endphp

@section('title')
    {{ __('lk.pay.title') }}
@endsection

@push('content')
    <div class="container">
        <x-card class="lk-status {{ $decision === 'failed' ? 'lk-status--fail' : 'lk-status--pending' }}">
            <x-typography variant="h1" class="lk-status__title">{{ match ($decision) {
                'review' => __('lk.transfer.review_title'),
                'failed' => __('lk.transfer.rejected_title'),
                default => __('lk.pay.title'),
            } }}</x-typography>
            <x-typography variant="body" color="muted" class="lk-status__desc">
                {{ match (true) {
                    $payerFields !== [] => __('lk.pay.payer_desc'),
                    $decision === 'review' => __('lk.transfer.review_desc'),
                    $decision === 'failed' => __('lk.transfer.rejected_desc'),
                    $review !== null => __('lk.transfer.desc'),
                    default => __('lk.pay.details_desc'),
                } }}
            </x-typography>

            @if ($decision === 'failed' && $reason !== '')
                <dl class="lk-status__details">
                    <div>
                        <dt>{{ __('lk.transfer.reason') }}</dt>
                        <dd>{{ $reason }}</dd>
                    </div>
                </dl>
            @elseif ($payerFields !== [])
                <form method="POST" action="{{ url('/payment/' . $invoice->transactionId) }}">
                    @csrf
                    @foreach ($payerFields as $field)
                        @php
                            $id = 'lk-payer-' . $field->key;
                            $label = __($domain . '.fields.' . $field->key . '.label', \Illuminate\Support\Str::headline($field->key));
                            $type = $field->type;
                            // Only what validation accepted comes back; a secret never does.
                            $value = $type === \Flute\Core\Modules\Payments\Gateway\Field::SECRET
                                ? ''
                                : (string) ($payer['values'][$field->key] ?? (is_scalar($field->default) ? $field->default : ''));
                            $error = $payer['errors'][$field->key] ?? null;
                        @endphp
                        <div class="lk-section">
                            <label class="lk-section__title" for="{{ $id }}">{{ $label }}</label>
                            <div class="lk-field">
                                @if ($type === \Flute\Core\Modules\Payments\Gateway\Field::TOGGLE)
                                    <input type="hidden" name="{{ $field->key }}" value="0" />
                                    <x-switch :name="$field->key" :id="$id" :checked="$value === '1'" />
                                @elseif ($type === \Flute\Core\Modules\Payments\Gateway\Field::SELECT)
                                    <div class="lk-field__select">
                                        <x-fields.select :id="$id" :name="$field->key" :value="$value" :searchable="false"
                                            :options="array_map(static fn($optionLabel) => __($optionLabel), $field->options)" />
                                    </div>
                                @else
                                    <input id="{{ $id }}" name="{{ $field->key }}" class="lk-field__input"
                                        type="{{ ['number' => 'number', 'secret' => 'password'][$type] ?? 'text' }}"
                                        @if ($type === \Flute\Core\Modules\Payments\Gateway\Field::NUMBER) step="any" @endif
                                        value="{{ $value }}" maxlength="255" autocomplete="off"
                                        @if ($field->required) required @endif
                                        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif />
                                @endif
                            </div>
                            @if ($error)
                                <p class="lk-note" id="{{ $id }}-error" role="alert">{{ __($error) }}</p>
                            @endif
                        </div>
                    @endforeach

                    <div class="lk-status__actions">
                        <x-button type="primary" size="large" :block="true" :submit="true">{{ __('lk.pay.continue') }}</x-button>
                    </div>
                </form>
            @elseif ($checkout?->kind === \Flute\Core\Modules\Payments\Gateway\Checkout::IFRAME)
                <iframe src="{{ $checkout->url }}" title="{{ $gateway->name }}" width="100%" height="640"
                    referrerpolicy="no-referrer" allow="payment"></iframe>
            @elseif ($checkout)
                @if ($checkout->qr !== null && preg_match('#^data:image/(png|jpeg|gif|webp);base64,#', $checkout->qr) === 1)
                    <img src="{{ $checkout->qr }}" alt="{{ __('lk.pay.qr_alt') }}" width="240" height="240" />
                @endif

                <dl class="lk-status__details">
                    @foreach ($checkout->lines as $line)
                        <div>
                            <dt>{{ $line['label'] }}</dt>
                            <dd>
                                @if (!empty($line['copy']))
                                    <x-copy-value :value="$line['value']" />
                                @else
                                    {{ $line['value'] }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                    @if ($checkout->qr !== null && preg_match('#^data:image/(png|jpeg|gif|webp);base64,#', $checkout->qr) !== 1)
                        <div>
                            <dt>{{ __('lk.pay.qr_payload') }}</dt>
                            <dd>{{ $checkout->qr }}</dd>
                        </div>
                    @endif
                    @if ($checkout->expiresAt !== null)
                        <div>
                            <dt>{{ __('lk.pay.expires') }}</dt>
                            <dd>
                                {{ $checkout->expiresAt->format('d.m.Y H:i') }}
                                @if ($review !== null)
                                    · <x-relative-time :at="$checkout->expiresAt" mode="remaining" />
                                @endif
                            </dd>
                        </div>
                    @endif
                </dl>
            @endif

            @if ($review !== null)
                <form class="lk-status__form" method="POST" enctype="multipart/form-data" action="{{ url('/payment/' . $invoice->transactionId . '/proof') }}">
                    @csrf
                    <div class="lk-status__proof">
                        <label for="lk-proof">{{ __('lk.transfer.proof') }}</label>
                        <input id="lk-proof" name="proof" type="file" required aria-describedby="lk-proof-hint"
                            accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" />
                        <small id="lk-proof-hint">{{ __('lk.transfer.proof_hint', ['mb' => $review->maxFileMb]) }}</small>
                    </div>
                    <div class="lk-status__actions">
                        <x-button type="primary" size="large" :block="true" :submit="true">{{ __('lk.transfer.paid') }}</x-button>
                    </div>
                </form>
            @elseif ($payerFields === [])
                <div class="lk-status__actions">
                    <x-button type="primary" size="large" :block="true"
                        href="{{ $decision !== null ? url('/payment/' . $invoice->transactionId) : url('/lk/success', ['invoice' => $invoice->transactionId]) }}">
                        {{ __('lk.status.refresh') }}
                    </x-button>
                </div>
            @endif
        </x-card>
    </div>
@endpush
