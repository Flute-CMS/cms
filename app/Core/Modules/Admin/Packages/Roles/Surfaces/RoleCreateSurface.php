<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Surfaces;

use Flute\Admin\Packages\Roles\Handlers\CreateRoleAction;
use Flute\Admin\Packages\Roles\Support\RolePresets;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Radio;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/** A new role is asked its name and what it starts from, so it is never born as an unnamed blank. */
final class RoleCreateSurface implements AdminSurface
{
    public const ID = 'roles.create';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.roles');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('createRole')
                ->requiresElevation()
                ->authorize('admin.roles')
                ->handler(CreateRoleAction::class),
        );
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $bases = ['' => [
            (string) __('admin-roles.create.base_none'),
            (string) __('admin-roles.create.base_none_hint'),
        ]];
        foreach (RolePresets::keys() as $preset) {
            $bases[$preset] = [
                (string) __('admin-roles.editor.presets.' . $preset),
                (string) __('admin-roles.editor.preset_hint.' . $preset),
            ];
        }

        // Everything typed into a new role is unsaved by definition: the note and the close warning say nothing here.
        $form = Form::make('roles-create-form')
            ->dirtyGuard(false)
            ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=createRole'))
            ->method('post')
            ->fields([
                Input::make('name', __('admin-roles.create.name'))
                    ->required()
                    ->placeholder(__('admin-roles.create.name_placeholder')),
                Radio::make('preset', __('admin-roles.create.base'))
                    ->options($bases)
                    ->help(__('admin-roles.create.base_help')),
                Component::make('button', 'roles-create-submit')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'label' => 'admin-roles.editor.new_role_row',
                ]),
            ])
            ->rules(['name' => ['required', 'max:255']])
            ->bind(['name' => '', 'preset' => '']);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-roles.editor.new_role_row'),
            ]),
            $form,
        ]));
    }
}
