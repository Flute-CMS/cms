@php
    /** @var \Flute\Core\Database\Entities\Server $server */
@endphp
<div class="sv-link-row">
    <p class="sv-link-row__text">{{ __('admin-server.plugins.link.queue_desc') }}</p>
    <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
        data-flute-surface-open="{{ \Flute\Admin\Packages\Server\Surfaces\ServerLinkCommandSurface::ID }}"
        data-row-id="{{ $server->id }}"
        data-surface-params='@json(['type' => 'modal', 'title' => __('admin-server.link.send_title')])'>
        <span>{{ __('admin-server.plugins.link.send') }}</span>
    </button>
</div>
