<form method="post" action="{{ $action }}" data-flute-form="game-menu-item-reset">
    <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
    <button type="submit" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small"
        data-confirm="{{ __('admin-server.menu.confirm_reset_item') }}">
        <x-icon path="sl.linear.restart" />
        <span>{{ __('admin-server.menu.reset_item') }}</span>
    </button>
</form>
