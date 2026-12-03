<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Handlers\ResetConnectTokenAction;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Server;

/**
 * One-shot reveal of a freshly minted token: the session copy is read once, cleared, and never shown again.
 */
final class ServerConnectTokenSurface implements AdminSurface
{
    public const ID = 'server.connect-token';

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
        $id = (int) $context->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;
        if ($server === null) {
            return null;
        }

        $key = ResetConnectTokenAction::REVEAL_SESSION_PREFIX . $server->id;
        $token = (string) session()->get($key, '');
        session()->remove($key);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('raw', self::ID . '-body')->props([
                'html' => (string) view('admin-server::server-view.token-modal', [
                    'token' => $token,
                    'mod' => (string) $server->mod,
                ])->toHtml(),
            ]),
        ]));
    }
}
