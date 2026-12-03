{{-- Main module action leads, the rest under "More". --}}
@php
    $own = array_column(app(\Flute\Core\Players\PlayerCard::class)->actions($panel['player'], user()->getCurrentUser()), 'action');
    $surface = \Flute\Core\Players\PlayerCard::ACTIONS_SURFACE;
    $params = ['player' => $panel['player']->id] + ($serverId > 0 ? ['server_id' => $serverId] : []);
@endphp
<div class="staff-player__actions">
    <x-quick-actions :surface="$surface" :actions="array_slice($own, 0, 1)" :params="$params" lead size="md" />
    <x-dropdown id="staff-player-more" :label="__('staff.more')" placement="bottom-start" class="button--ghost">
        @foreach (array_slice($own, 1) as $action)
            @include('ui::partials.quick-action', ['class' => 'menu-item menu-item--' . ($action->variant === 'danger' ? 'danger' : 'default'), 'role' => 'menuitem'])
        @endforeach
        @include('flute::partials.staff.player-links')
    </x-dropdown>
</div>
