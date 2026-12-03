<div class="site-announce-root" data-site-announce-root data-units='@json($units)'
    data-template="{{ __('announcements.countdown.in') }}"
    @if ($dismissUrl) data-dismiss-url="{{ $dismissUrl }}" @endif>
    @if ($bar)
        @includeFirst(['flute::partials.announcements.bar', 'announcements::bar'], ['a' => $bar])
    @endif
    @if ($popup)
        @includeFirst(['flute::partials.announcements.popup', 'announcements::popup'], ['a' => $popup])
    @endif
</div>
@if ($script)
    <script type="module" src="{{ $script }}" @nonce></script>
@endif
