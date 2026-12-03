<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Handlers\AddServersToGroupAction;
use Flute\Admin\Packages\Server\Handlers\ReorderServerGroupAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/**
 * Adds the servers ticked on the list to one group, existing or new; their other groups stay.
 */
final class ServerGroupAddSurface implements AdminSurface
{
    public const ID = 'server.groups.add';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.servers');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();
        $registry->register(
            ActionDescriptor::make('add')->authorize('admin.servers')->handler(AddServersToGroupAction::class),
        );

        return $registry;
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
        $ids = ServerGroupCreateSurface::ids((string) $context->input('servers', ''));
        if ($ids === []) {
            return null;
        }

        $groups = [];
        foreach (ReorderServerGroupAction::ordered() as $group) {
            $groups[(string) $group->id] = ['label' => $group->name, 'color' => (string) $group->color];
        }

        $fields = [Hidden::make('servers')->value(implode(',', $ids))];
        if ($groups !== []) {
            $fields[] = Picker::make('group', __('admin-server.groups.add_existing'))
                ->options($groups)
                ->single()
                ->help(__('admin-server.groups.add_help', ['count' => count($ids)]));
        }
        $fields[] = Input::make(
            'new_group',
            __($groups !== [] ? 'admin-server.groups.add_new' : 'admin-server.groups.fields.name'),
        )->placeholder(__('admin-server.groups.new_name_placeholder'));
        $fields[] = Component::make('button', self::ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.layers-minimalistic',
            'label' => 'admin-server.groups.add_submit',
        ]);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-server.groups.add_title'),
                'icon' => 'sl.linear.layers-minimalistic',
            ]),
            Form::make('server-groups-add-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=add'))
                ->method('post')
                ->fields($fields),
        ]));
    }
}
