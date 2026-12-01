<div class="pay-request">
    @foreach($parts as $part)
        <p class="pay-request__label">{{ __($part['label']) }}</p>
        <pre class="pay-request__body"><code>{{ $part['text'] }}</code></pre>
    @endforeach
    <p class="pay-request__note">{{ __('admin-payment.events.masked_note') }}</p>
</div>
