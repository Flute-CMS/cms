<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Handlers\SaveServerGroupAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

final class ServerGroupCreateSurface implements AdminSurface
{
    public const ID = 'server-group.create';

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
            ActionDescriptor::make('save')->authorize('admin.servers')->handler(SaveServerGroupAction::class),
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

    /** @return list<int> */
    public static function ids(string $csv): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $csv)), static fn(int $id): bool => $id > 0));
    }

    public function render(PageContext $context): ?string
    {
        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=save');

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-server.groups.create'),
            'description' => __('admin-server.groups.create_hint'),
            'icon' => 'sl.linear.layers-minimalistic',
        ]);

        return AdminUI::renderer()->render(Schema::make([
            $heading,
            ServerGroupFormBuilder::form(null, $action, self::ids((string) $context->input('servers', ''))),
        ]));
    }
}
