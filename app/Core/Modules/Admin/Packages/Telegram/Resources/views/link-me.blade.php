@php
    /** @var bool $pending */
    $variant ??= 'primary';
@endphp
<form class="flute-telegram-link" method="post" action="{{ url('/telegram/link') }}" target="_blank" data-telegram-link>
    <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
    <button type="submit" class="flute-ui-button flute-ui-button--{{ $variant }}">
        <span class="flute-ui-button__label">{{ __('admin-telegram.me.' . ($pending ? 'relink' : 'link')) }}</span>
    </button>
</form>
<script src="@at('Core/Modules/Admin/Packages/Telegram/Resources/assets/js/telegram-link.js', true)" defer @nonce></script>
