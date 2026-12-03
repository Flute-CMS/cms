<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\UI\Schema\Component;

/** The Servers area tab strip: servers (with their groups), hosting panels, in-game menu, deliveries. */
final class ServersArea
{
    public static function tabs(): Component
    {
        return Component::make('page-tabs', 'servers-area-tabs')->props([
            'tabs' => [
                ['label' => 'admin-server.tabs.servers', 'href' => '/admin/servers', 'exact' => true],
                ['label' => 'admin-server.tabs.panels', 'href' => '/admin/servers/panels'],
                ['label' => 'admin-server.tabs.menu', 'href' => '/admin/servers/menu'],
                ['label' => 'admin-server.tabs.deliveries', 'href' => route('admin.servers.deliveries')],
            ],
        ]);
    }
}
