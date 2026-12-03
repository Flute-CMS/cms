{{-- Items of a quick-actions menu drawn when it opens (`QuickActionSurface::MENU`). --}}
@forelse ($actions as $action)
    @include('ui::partials.quick-action', ['class' => 'menu-item menu-item--' . ($action->variant === 'danger' ? 'danger' : 'default'), 'role' => 'menuitem'])
@empty
    <span class="menu-item menu-item--default" role="menuitem" aria-disabled="true" data-disabled="true">{{ __('def.no_actions') }}</span>
@endforelse
