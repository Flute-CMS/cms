@php $firstTarget = $recipientTargets[0] ?? null; @endphp

<section class="lk-section lk-to" data-lk-recipient aria-labelledby="lk-recipient-label"
    data-lk-recipient-targets="{{ json_encode(array_column($recipientTargets, null, 'key')) }}">
    <div class="lk-section__head">
        <h3 class="lk-section__title" id="lk-recipient-label">{{ __('lk.recipient.title') }}</h3>
    </div>

    <div class="lk-to__edit" data-lk-recipient-edit>
        <div class="lk-field">
            @if (count($recipientTargets) > 1)
                <div class="lk-field__select">
                    <x-fields.select name="recipientType" id="lk-recipient-type"
                        :options="array_column($recipientTargets, 'label', 'key')" :value="$firstTarget['key']"
                        :searchable="false" :aria-label="__('lk.recipient.type')" />
                </div>
            @else
                <input type="hidden" name="recipientType" value="{{ $firstTarget['key'] }}" />
            @endif
            <input type="text" id="lk-recipient" name="recipient" class="lk-field__input" autocomplete="off"
                spellcheck="false" placeholder="{{ $firstTarget['placeholder'] ?? '' }}"
                aria-labelledby="lk-recipient-label" aria-describedby="lk-recipient-hint" />
        </div>
        <p class="lk-note" id="lk-recipient-hint" data-lk-recipient-hint aria-live="polite">{{ $firstTarget['hint'] ?? '' }}</p>
    </div>

    <div class="lk-row" data-lk-recipient-found hidden>
        <img class="lk-row__avatar" data-lk-recipient-avatar alt="" />
        <span class="lk-row__body">
            <span class="lk-row__title" data-lk-recipient-name></span>
            <span class="lk-row__meta" data-lk-recipient-type></span>
        </span>
        <button type="button" class="lk-row__action" data-lk-recipient-change>{{ __('lk.method_change') }}</button>
    </div>
</section>
