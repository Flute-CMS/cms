@php
    /**
     * Module and theme updates: one dense row each, "Update all" in the head.
     *
     * @var list<array<string, mixed>> $components
     * @var string|null $busy composite id of the component being updated
     */
    use Flute\Admin\Packages\Update\Pages\UpdateNotesPage;

    $ids = array_map(static fn(array $row): string => (string) $row['id'], $components);
@endphp
@if($components !== [])
    <section class="up-card up-list" aria-labelledby="up-list-title">
        <header class="up-card__head">
            <h3 class="up-card__title" id="up-list-title">{{ __('admin-update.components') }}</h3>
            <span class="up-card__count">{{ count($components) }}</span>
            @if(count($components) > 1)
                <button
                    type="button"
                    class="flute-ui-button flute-ui-button--secondary flute-ui-button--small up-card__action"
                    data-flute-action="bulkApplyUpdates"
                    data-action-params='@json(['selected[]' => $ids])'
                    data-confirm="{{ __('admin-update.update_all_confirm') }}"
                    data-confirm-tone="primary"
                    @disabled($busy !== null)
                >
                    <span class="flute-ui-button__label">{{ __('admin-update.update_all') }}</span>
                </button>
            @endif
        </header>

        <ul class="up-list__rows">
            @foreach($components as $row)
                @php
                    $id = (string) $row['id'];
                    $notes = UpdateNotesPage::url($id);
                @endphp
                <li class="up-row">
                    <div class="up-row__id">
                        <a class="up-row__name" href="{{ $notes }}">{{ $row['name'] }}</a>
                        <span class="up-row__meta">
                            {{ __(($row['type'] ?? '') === 'theme' ? 'admin-update.kind.theme' : 'admin-update.kind.module') }}
                            @if(!empty($row['release_date']))
                                · {{ $row['release_date'] }}
                            @endif
                            @if(!empty($row['updates_blocked']))
                                · <span class="up-row__warn" data-tooltip="{{ __('admin-update.updates_blocked_hint') }}">{{ __('admin-update.updates_blocked_badge') }}</span>
                            @endif
                        </span>
                    </div>

                    <span class="up-row__versions">
                        @if(trim((string) ($row['current'] ?? '')) !== '')
                            <span class="up-row__from">{{ $row['current'] }}</span>
                            <span class="up-row__arrow" aria-hidden="true">→</span>
                        @endif
                        <span class="up-row__to">{{ $row['available'] !== '' ? $row['available'] : __('def.unknown') }}</span>
                    </span>

                    <div class="up-row__actions">
                        <a class="up-row__notes" href="{{ $notes }}">{{ __('admin-update.notes.open') }}</a>
                        @if(($row['packageState']['state'] ?? '') === 'preparing')
                            <span class="up-row__busy" role="status"><span class="up-spinner" aria-hidden="true"></span>{{ __('admin-marketplace.state.preparing') }}</span>
                        @elseif(!empty($row['packageState']['help_url']))
                            <span role="alert">{{ $row['packageState']['error'] }}</span>
                            <a href="{{ \Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException::DOCS_URL }}">{{ __('admin-marketplace.ioncube.install_guide') }}</a>
                        @elseif($busy === $id || in_array($row['packageState']['state'] ?? '', ['pending', 'queued', 'running'], true))
                            <span class="up-row__busy"><span class="up-spinner" aria-hidden="true"></span>{{ __('admin-update.row_updating') }}</span>
                        @else
                            <button
                                type="button"
                                class="flute-ui-button flute-ui-button--ghost flute-ui-button--small"
                                data-flute-action="applyUpdate"
                                data-row-id="{{ $id }}"
                                data-confirm="{{ __('admin-update.update_confirm') }}"
                                data-confirm-tone="primary"
                                @disabled($busy !== null)
                            >
                                <span class="flute-ui-button__label">{{ __('admin-update.update_action') }}</span>
                            </button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
