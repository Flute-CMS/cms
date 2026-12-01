<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Server;

/**
 * Whether any server runs the GameLink plugin, and where an admin goes to install it.
 * Players, play time, retried deliveries and the in-game menu reach the site only through that plugin.
 */
final class LinkSetup
{
    public static function missing(): bool
    {
        return Server::query()->where('connect_token_prefix', '!=', null)->count() === 0;
    }

    /** The button of a hint or alert about the missing plugin; with no servers at all it offers to add one. */
    public static function button(string $id): Component
    {
        $servers = Server::query()->limit(2)->fetchAll();

        return Component::make('button', $id)->props([
            'label' => $servers === [] ? 'admin-server.hints.add_server' : 'admin-server.hints.link_action',
            'variant' => 'secondary',
            'href' => match (count($servers)) {
                0 => (string) url('/admin/servers/add'),
                1 => ServerViewPage::tabUrl($servers[0], 'plugins'),
                default => (string) url('/admin/servers'),
            },
        ]);
    }
}
