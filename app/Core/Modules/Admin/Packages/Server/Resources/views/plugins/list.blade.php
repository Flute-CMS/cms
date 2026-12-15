@php
    /**
     * @var list<array{id: int, plugin: array<string, mixed>, tone: string, text: string, detail: ?string}> $rows
     * @var bool $actions row "…" menu (test / edit / disconnect) — page actions of the server page
     */
    $actions = $actions ?? false;
@endphp
@if($rows !== [])
    <ul class="sv-plugin-list">
        @foreach($rows as $row)
            <li class="sv-plugin-row">
                @include('admin-server::plugins.logo', ['plugin' => $row['plugin']])
                <span class="sv-plugin-row__text">
                    <span class="sv-plugin-row__name">{{ $row['plugin']['label'] }}</span>
                    <span class="sv-plugin-row__status">
                        <span class="sv-plugin-row__state"><span class="flute-dot flute-dot--{{ $row['tone'] }}" aria-hidden="true"></span>{{ $row['text'] }}</span>
                    </span>
                    @if($row['detail'])
                        <span class="sv-plugin-row__detail">{{ $row['detail'] }}</span>
                    @endif
                </span>
                @if($actions)
                    <x-admin::more-menu quiet :items="[
                        ['label' => 'admin-server.plugins.row.test', 'icon' => 'sl.linear.refresh', 'action' => 'testStoredDbConnection', 'rowId' => $row['id']],
                        ['label' => 'admin-server.plugins.row.edit', 'icon' => 'sl.linear.pen', 'href' => url('/admin/servers/database?connection=' . $row['id'] . '&step=connect')],
                        ['label' => 'admin-server.plugins.row.remove', 'icon' => 'sl.linear.trash-bin-trash', 'action' => 'deleteDbConnection', 'rowId' => $row['id'], 'confirm' => 'admin-server.db_connection.delete.confirm', 'danger' => true],
                    ]" />
                @endif
            </li>
        @endforeach
    </ul>
@endif
