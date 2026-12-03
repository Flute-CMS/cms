@include('ui::partials.quick-action', [
    'class' => 'profile__admin-dropdown-item' . ($action->variant === 'danger' ? ' profile__admin-dropdown-item--danger' : ''),
    'role' => 'menuitem',
    'surface' => \Flute\Core\Modules\Profile\UserCard::ACTIONS_SURFACE,
    'params' => ['user' => $user->id],
])
