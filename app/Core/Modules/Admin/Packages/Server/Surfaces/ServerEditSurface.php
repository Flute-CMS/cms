<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Handlers\UpdateServerAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Server;

/**
 * Action host for one server's mutations; render() exists only for callers opening the surface directly.
 *
 * IDOR gate: id is authorized by SurfaceController before render; the update mutation re-resolves and re-authorizes it.
 */
final class ServerEditSurface implements AdminSurface
{
    public const ID = 'server.edit';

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
                        ? Server::findByPK($id)
                        : null,
                    'servers.update',
                    'admin.servers',
                )
                ->handler(UpdateServerAction::class),
        );

        $registry->register(
            ActionDescriptor::make('sendPanelCommand')
                ->authorize('admin.servers')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Server::findByPK($id)
                        : null,
                    'servers.update',
                    'admin.servers',
                )
                ->requiresElevation()
                ->handler(\Flute\Admin\Packages\Server\Handlers\SendPanelCommandAction::class),
        );

        $registry->register(
            ActionDescriptor::make('applyScan')
                ->authorize('admin.servers')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Server::findByPK($id)
                        : null,
                    'servers.update',
                    'admin.servers',
                )
                ->handler(\Flute\Admin\Packages\Server\Handlers\ApplyServerScanAction::class),
        );

        foreach ([
            'resetConnectToken' => \Flute\Admin\Packages\Server\Handlers\ResetConnectTokenAction::class,
            'revokeConnectToken' => \Flute\Admin\Packages\Server\Handlers\RevokeConnectTokenAction::class,
            'saveLinkSettings' => \Flute\Admin\Packages\Server\Handlers\SaveLinkSettingsAction::class,
            'sendLinkCommand' => \Flute\Admin\Packages\Server\Handlers\SendLinkCommandAction::class,
        ] as $connectAction => $connectHandler) {
            $registry->register(
                ActionDescriptor::make($connectAction)
                    ->authorize('admin.servers')
                    ->authorizeRecord(
                        static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                            ? Server::findByPK($id)
                            : null,
                        'servers.update',
                        'admin.servers',
                    )
                    ->requiresElevation($connectAction === 'resetConnectToken' || $connectAction === 'sendLinkCommand')
                    ->handler($connectHandler),
            );
        }

        return $registry;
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

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-server.title.edit'),
            'icon' => 'sl.linear.server',
        ]);

        return AdminUI::renderer()->render(Schema::make([
            $heading,
            ServerFormBuilder::form($server, self::updateUrl($server)),
        ]));
    }

    public static function updateUrl(Server $server): string
    {
        return (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=update&id=' . $server->id);
    }
}
