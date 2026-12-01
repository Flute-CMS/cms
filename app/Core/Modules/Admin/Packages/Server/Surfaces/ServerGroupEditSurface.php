<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Handlers\UpdateServerGroupAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\ServerGroup;

final class ServerGroupEditSurface implements AdminSurface
{
    public const ID = 'server-group.edit';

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
            ActionDescriptor::make('update')
                ->authorize('admin.servers')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? ServerGroup::findByPK($id)
                        : null,
                    'servers.update',
                    'admin.servers',
                )
                ->handler(UpdateServerGroupAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? ServerGroup::findByPK($id) : null;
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
        $id = (int) $context->input('id');
        $group = $id > 0 ? ServerGroup::findByPK($id) : null;
        if ($group === null) {
            return null;
        }

        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=update&id=' . $group->id);

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-server.groups.edit'),
            'icon' => 'sl.linear.layers-minimalistic',
        ]);

        return AdminUI::renderer()->render(Schema::make([
            $heading,
            ServerGroupFormBuilder::form($group, $action),
        ]));
    }
}
