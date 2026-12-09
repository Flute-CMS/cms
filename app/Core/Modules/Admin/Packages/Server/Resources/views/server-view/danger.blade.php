@php
    /**
     * Deleting is here; hiding the server is the form's own switch.
     *
     * @var \Flute\Core\Database\Entities\Server $server
     * @var bool $canDelete
     */
@endphp
@if($canDelete)
<section class="flute-ui-card sv-danger">
    <div class="flute-ui-card__header">
        <h3 class="flute-ui-card__title">{{ __('admin-server.page.danger_title') }}</h3>
    </div>
        <div class="sv-danger__row">
            <div>
                <p class="sv-danger__label">{{ __('admin-server.page.delete') }}</p>
                <p class="sv-danger__hint">{{ __('admin-server.page.delete_hint') }}</p>
            </div>
            <button type="button" class="flute-ui-button flute-ui-button--danger flute-ui-button--small" data-flute-action="deleteServer" data-row-id="{{ $server->id }}"
                data-confirm-title="{{ __('admin-server.page.confirm_delete_title', ['%name%' => $server->name]) }}"
                data-confirm="{{ __('admin-server.page.confirm_delete', ['%name%' => $server->name]) }}">
                <x-icon path="sl.linear.trash-bin-trash" />
                <span>{{ __('admin-server.page.delete') }}</span>
            </button>
        </div>
</section>
@endif
