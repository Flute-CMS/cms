@php($row = $row ?? [])
<a class="pay-player-cell" href="{{ url(route('admin.players.user', ['user' => (int) ($row['userId'] ?? 0)])) }}">
    @include('admin::ui.cells.user-identity', ['row' => $row])
</a>
