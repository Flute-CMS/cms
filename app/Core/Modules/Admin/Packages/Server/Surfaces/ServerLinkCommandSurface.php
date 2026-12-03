<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Support\LinkTabBuilder;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Server;

/**
 * Send-a-command modal; posts to server.edit sendLinkCommand, which queues it and reloads the queue.
 */
final class ServerLinkCommandSurface implements AdminSurface
{
    public const ID = 'server.link-command';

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
        return new ActionRegistry();
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? Server::findByPK($id) : null;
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
        $server = $this->resolveRecord($context);

        return (
            $server instanceof Server
                ? AdminUI::renderer()->render(Schema::make([LinkTabBuilder::sendForm($server)]))
                : null
        );
    }
}
