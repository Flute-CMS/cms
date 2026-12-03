<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\HostingPanels;
use Flute\Core\Modules\Installer\Services\PanelConnect;
use Flute\Tests\Support\FluteTestCase;

final class HostingPanelsTest extends FluteTestCase
{
    public function test_a_panel_directory_on_the_server_names_the_panel(): void
    {
        $panels = new HostingPanels(
            '/var/www/bob/data/www/site.ru/',
            static fn(string $path): bool => $path === '/usr/local/mgr5',
        );

        self::assertSame('isp', $panels->detect());
    }

    public function test_a_site_path_only_one_panel_uses_names_the_panel(): void
    {
        $nothing = static fn(string $path): bool => false;

        self::assertSame('hestia', ( new HostingPanels('/home/admin/web/site.ru/public_html/', $nothing) )->detect());
        self::assertSame('cpanel', ( new HostingPanels('/home/bob/public_html/', $nothing) )->detect());
        self::assertSame('plesk', ( new HostingPanels('/var/www/vhosts/site.ru/httpdocs/', $nothing) )->detect());
    }

    public function test_a_path_two_panels_share_is_not_guessed(): void
    {
        $panels = new HostingPanels('/var/www/bob/data/www/site.ru/', static fn(string $path): bool => false);

        self::assertNull($panels->detect());
    }

    public function test_the_database_prefix_is_the_hosting_account(): void
    {
        $nothing = static fn(string $path): bool => false;

        self::assertSame(
            'admin_',
            ( new HostingPanels('/home/admin/web/site.ru/public_html/', $nothing) )->prefix('hestia'),
        );
        self::assertSame('bob_', ( new HostingPanels('/home/bob/public_html/', $nothing) )->prefix('cpanel'));
        self::assertSame('', ( new HostingPanels('/home/bob/public_html/', $nothing) )->prefix('fast'));
        self::assertSame('', ( new HostingPanels('/srv/site/', $nothing) )->prefix('cpanel'));
    }

    public function test_an_extension_is_asked_for_by_its_package_name(): void
    {
        self::assertSame('php8.3-intl', PanelConnect::package('intl', '8.3'));
        self::assertSame('php8.3-mysql', PanelConnect::package('pdo_mysql', '8.3'));
        self::assertSame('php8.3-common', PanelConnect::package('sodium', '8.3'));
    }
}
