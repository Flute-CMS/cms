<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Cache\CacheManager;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\EncryptService;
use Flute\Core\Services\FileSystemService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\Template;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\CacheInterface as SymfonyCacheInterface;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContainerBindingsTest extends IntegrationTestCase
{
    public function test_required_core_bindings_and_aliases_resolve_to_same_services(): void
    {
        $app = $this->bootApp();

        $expectedBindings = [
            ConfigurationService::class,
            FluteRequest::class,
            Request::class,
            RouterInterface::class,
            DatabaseManager::class,
            DatabaseConnection::class,
            CacheManager::class,
            CacheInterface::class,
            SymfonyCacheInterface::class,
            Template::class,
            EncryptService::class,
            FileSystemService::class,
            LoggerInterface::class,
            'configs',
            'router',
            'db.connection',
            'flute.view',
            'encrypt',
            'files',
            'logger',
        ];

        foreach ($expectedBindings as $binding) {
            self::assertTrue($app->has($binding), "Container binding {$binding} is missing.");
        }

        self::assertSame($app->get(ConfigurationService::class), $app->get('configs'));
        self::assertSame($app->get(RouterInterface::class), $app->get('router'));
        self::assertSame($app->get(DatabaseConnection::class), $app->get('db.connection'));
        self::assertInstanceOf(CacheInterface::class, $app->get(CacheInterface::class));
        self::assertInstanceOf(SymfonyCacheInterface::class, $app->get(SymfonyCacheInterface::class));
        self::assertSame($app->get(Template::class), $app->get('flute.view'));
        self::assertSame($app->get(EncryptService::class), $app->get('encrypt'));
        self::assertSame($app->get(FileSystemService::class), $app->get('files'));
        self::assertSame($app->get(FluteRequest::class), $app->get(Request::class));
    }

    public function test_global_helpers_resolve_booted_container_services(): void
    {
        $app = $this->bootApp();

        self::assertSame($app, app());
        self::assertSame($app->get(RouterInterface::class), router());
        self::assertSame($app->get(Template::class), template());
        self::assertSame($app->get(ConfigurationService::class)->get('app.name'), config('app.name'));
    }
}
