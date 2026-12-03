<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Handlers\ReorderServerGroupAction;
use Flute\Admin\Packages\Server\Handlers\SaveServerGroupsAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerGroups;

/**
 * Move to group modal: the keyboard and touch path of the drag between groups.
 */
final class ServerGroupsSurface implements AdminSurface
{
    public const ID = 'server.groups';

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
            ActionDescriptor::make('save')
                ->authorize('admin.servers')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => Server::findByPK((int) $c->input('id')),
                    'servers.update',
                    'admin.servers',
                )
                ->handler(SaveServerGroupsAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return Server::findByPK((int) $context->input('id'));
    }

    public function recordAbility(): ?string
    {
        return 'servers.update';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.servers';
    }

    public function render(PageContext $context): ?string
    {
        $server = Server::findByPK((int) $context->input('id'));
        if ($server === null) {
            return null;
        }

        $fields = [];
        if (ReorderServerGroupAction::ordered() !== []) {
            $fields[] = Picker::make('groups', __('admin-server.groups.title'))
                ->source('server-groups')
                ->help(__('admin-server.groups.move_help'))
                ->value(array_map('strval', app(ServerGroups::class)->groupIdsFor($server->id)));
        }
        $fields[] = Input::make('new_group', __('admin-server.groups.new_name'))->placeholder(__(
            'admin-server.groups.new_name_placeholder',
        ));
        $fields[] = Component::make('button', 'server-groups-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => 'def.save',
        ]);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-server.groups.move_title', ['name' => $server->name]),
                'icon' => 'sl.linear.layers-minimalistic',
            ]),
            Form::make('server-groups-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=save&id=' . $server->id))
                ->method('post')
                ->fields($fields),
        ]));
    }
}
