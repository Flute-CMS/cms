<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Surfaces;

use Flute\Admin\Packages\User\Handlers\AddUserRoleAction;
use Flute\Admin\Packages\User\Surfaces\UserRolesPanel;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\User;

/** Assign a role for a term (GrantService: expiry, re-timing, expiry warnings). */
final class PlayerRoleSurface extends PlayerModalSurface
{
    public const ID = 'players.role';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.users') && $context->can('admin.roles');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            $this->descriptor('assign', 'admin.roles', new AddUserRoleAction())->requiresElevation(),
        );
    }

    protected function body(User $user): array
    {
        $terms = [];
        foreach (UserRolesPanel::TERMS as $term) {
            $terms[$term] = __('admin-players.modal.term.' . ( ctype_digit($term) ? 'days' : $term ), [
                'count' => $term,
            ]);
        }

        $roles = [];
        foreach ($user->getSortedRoles() as $role) {
            $roles[] = ['name' => (string) $role->name, 'color' => $role->color ?: null];
        }

        return [
            $this->title('admin-players.modal.role.title', $user),
            $this->preview('role', ['label' => __('admin-players.roles'), 'roles' => $roles]),
            Form::make('player-role-form')
                ->action($this->actionUrl('assign', $user))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Picker::make('role', __('admin-users.roles.role'))
                        ->source('roles')
                        ->only(array_keys(UserRolesPanel::assignableRoles()))
                        ->single()
                        ->required()
                        ->placeholder(__('admin-players.modal.role.pick')),
                    ButtonGroup::make('term', __('admin-players.modal.duration'))->options($terms)->value('forever'),
                    Component::make('when', 'player-role-custom')
                        ->props(['field' => 'term', 'value' => 'custom'])
                        ->child(DatePicker::make('until', __('admin-users.roles.until_date'))->withTime()),
                    Hidden::make('id')->value((string) $user->id),
                    Component::make('button', 'player-role-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'icon' => 'sl.linear.shield-user',
                        'label' => 'admin-players.modal.role.submit',
                    ]),
                ])
                ->rules(['role' => ['required']]),
        ];
    }
}
