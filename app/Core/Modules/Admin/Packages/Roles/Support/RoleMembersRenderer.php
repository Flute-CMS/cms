<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Flute\Admin\Packages\User\Surfaces\UserRolesPanel;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Database\Entities\Role;

/** The Members tab: the list (re-rendered in place after add/remove) and the add form. */
final class RoleMembersRenderer
{
    public static function render(Role $role): string
    {
        return (string) view('admin-roles::editor.members-list', [
            'role' => $role,
            'members' => PermissionCatalogPresenter::members($role),
        ])->toHtml();
    }

    /**
     * @return array{role: int, total: int, label: string}
     */
    public static function counts(Role $role): array
    {
        $total = PermissionCatalogPresenter::memberCounts([$role->id])[$role->id] ?? 0;

        return [
            'role' => $role->id,
            'total' => $total,
            'label' => (string) __('admin-roles.editor.member_count', ['count' => $total]),
        ];
    }

    /** Picker of users + term (forever / days / until a date), same terms as "Assign role". */
    public static function addForm(Role $role): string
    {
        $terms = [];
        foreach (UserRolesPanel::TERMS as $term) {
            $terms[$term] = __('admin-players.modal.term.' . ( ctype_digit($term) ? 'days' : $term ), [
                'count' => $term,
            ]);
        }

        $form = Form::make('role-members-form')
            ->action((string) url('/admin/roles?_action=addRoleMembers'))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                Hidden::make('id')->value((string) $role->id),
                Picker::make('users', __('admin-roles.members.add_label'))
                    ->source('users-manageable')
                    ->placeholder(__('admin-roles.members.add_placeholder')),
                ButtonGroup::make('term', __('admin-players.modal.duration'))->options($terms)->value('forever'),
                Component::make('when', 'role-members-custom')
                    ->props(['field' => 'term', 'value' => 'custom'])
                    ->child(DatePicker::make('until', __('admin-users.roles.until_date'))->withTime()),
                Component::make('button', 'role-members-submit')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'icon' => 'sl.linear.user-plus',
                    'label' => 'admin-roles.members.add',
                ]),
            ]);

        return AdminUI::renderer()->render(Schema::make([$form]));
    }
}
