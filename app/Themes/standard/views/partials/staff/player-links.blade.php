@foreach ($panel['links'] as $action)
    @include('ui::partials.quick-action', ['class' => 'menu-item menu-item--default', 'role' => 'menuitem'])
@endforeach
@if ($panel['steamId'] !== null)
    <button type="button" class="menu-item menu-item--default" role="menuitem" data-staff-copy="{{ $panel['steamId'] }}">
        <x-icon path="sl.linear.copy" aria-hidden="true" /><span>@t('staff.player.copy_steam')</span>
    </button>
@endif
