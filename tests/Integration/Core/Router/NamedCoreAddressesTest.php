<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Router;

use Exception;
use Flute\Core\Router\Router;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NamedCoreAddressesTest extends IntegrationTestCase
{
    public function test_core_addresses_resolve_by_name(): void
    {
        $this->bootApp();

        self::assertSame('/login', route('login'));
        self::assertSame('/social/steam', route('auth.social', ['provider' => 'steam']));
        self::assertSame('/profile/7', route('profile.show', ['id' => 7]));
        self::assertSame('/wire', route('wire.action'));
        self::assertSame('/wire', route('wire.fragment'));
        self::assertSame('/admin/ui/action?_surface=x', route('admin.ui.action', ['_surface' => 'x']));
        self::assertSame('/admin/players/5', route('admin.players.show', ['player' => 5]));
        self::assertSame('/admin/players/user/9', route('admin.players.user', ['user' => 9]));
        self::assertSame('/admin/servers/deliveries?server=2', route('admin.servers.deliveries', ['server' => 2]));
        self::assertSame('/admin/servers/4', route('admin.servers.show', ['id' => 4]));
        self::assertSame('/admin/main-settings', route('admin.main-settings'));
        self::assertSame('/admin/marketplace', route('admin.marketplace'));
        self::assertSame('/admin/servers', route('admin.servers.index'));
    }

    public function test_an_address_answers_when_no_route_carries_the_name(): void
    {
        $this->bootApp();
        $router = new Router(\app()->getContainer());
        $router->address('zz.screen', '/admin/zz/{id}');

        self::assertSame('/admin/zz/3?tab=a', $router->url('zz.screen', ['id' => 3, 'tab' => 'a']));

        $router->get('/zz/{id}', static fn() => null)->name('zz.screen');
        self::assertSame('/zz/3', $router->url('zz.screen', ['id' => 3]));

        $this->expectException(Exception::class);
        $router->url('zz.unknown');
    }
}
