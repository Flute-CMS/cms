@php
    /**
     * One row per connected panel; with none, what a panel gives and the three steps to it (the panel choices follow).
     *
     * @var list<array{id: int, name: string, type: string, logo: string, url: ?string, servers: int, tone: string, state: string}> $rows
     * @var bool $canManage
     */
@endphp
<section class="sv-panels">
    @if($rows === [])
        <p class="sv-panels__lead">{{ __('admin-server.panels.empty') }}</p>
        <ol class="sv-panels__steps">
            @foreach(['connect', 'import', 'manage'] as $step)
                <li>
                    <span class="sv-panels__step-title">{{ __('admin-server.panels.steps.' . $step . '.title') }}</span>
                    <span class="sv-panels__step-text">{{ __('admin-server.panels.steps.' . $step . '.text') }}</span>
                </li>
            @endforeach
        </ol>
    @else
        <p class="sv-panels__lead">{{ __('admin-server.panels.lead') }}</p>
        <ul class="sv-plugin-list">
            @foreach($rows as $row)
                <li class="sv-plugin-row">
                    @include('admin-server::panels.logo', ['logo' => $row['logo']])
                    <span class="sv-plugin-row__text">
                        <span class="sv-plugin-row__name">{{ $row['name'] }} <span class="sv-plugin-row__sep">· {{ $row['type'] }}</span></span>
                        <span class="sv-plugin-row__status">
                            <span class="flute-dot flute-dot--{{ $row['tone'] }}" aria-hidden="true"></span>{{ $row['state'] }}
                            <span class="sv-plugin-row__sep">·</span>{{ __('admin-server.panels.servers', ['%count%' => $row['servers']]) }}
                        </span>
                        @if($row['url'])
                            <span class="sv-plugin-row__detail">{{ $row['url'] }}</span>
                        @endif
                    </span>
                    @if($canManage)
                        @php
                            $syncUrl = url('/admin/servers/import?step=stored&connection=' . $row['id']);
                            $broken = $row['tone'] === 'danger';
                        @endphp
                        @if($broken)
                            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-flute-action="editPanelConnection" data-row-id="{{ $row['id'] }}">
                                <x-icon path="sl.linear.pen" />
                                <span>{{ __('admin-server.panels.row.fix') }}</span>
                            </button>
                        @else
                            <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ $syncUrl }}">
                                <x-icon path="sl.linear.refresh" />
                                <span>{{ __('admin-server.panels.row.sync') }}</span>
                            </a>
                        @endif
                        <x-admin::more-menu quiet :items="[
                            ...($broken ? [['label' => 'admin-server.panels.row.sync', 'icon' => 'sl.linear.refresh', 'href' => $syncUrl]] : []),
                            ['label' => 'admin-server.panel.test', 'icon' => 'sl.linear.wi-fi-router-round', 'action' => 'testPanelConnection', 'rowId' => $row['id']],
                            ['label' => 'def.edit', 'icon' => 'sl.linear.pen', 'action' => 'editPanelConnection', 'rowId' => $row['id']],
                            ['label' => 'admin-server.panels.row.disconnect', 'icon' => 'sl.linear.trash-bin-trash', 'action' => 'deletePanelConnection', 'rowId' => $row['id'], 'confirm' => 'admin-server.panel.confirm_delete', 'danger' => true],
                        ]" />
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
