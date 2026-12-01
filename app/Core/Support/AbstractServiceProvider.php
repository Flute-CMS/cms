<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Clickfwd\Yoyo\Yoyo;
use Flute\Core\App;
use Flute\Core\Contracts\ServiceProviderInterface;
use Flute\Core\Router\Contracts\RouterInterface;

abstract class AbstractServiceProvider implements ServiceProviderInterface
{
    protected array $listen = [];

    protected App $app;

    public function setApp(App $app): void
    {
        $this->app = $app;
    }

    public function getEventListeners(): array
    {
        return $this->listen;
    }

    /**
     * @return list<string>
     */
    public function contexts(): array
    {
        return ['always'];
    }

    public function loadRoutesFrom(string $relativePath): void
    {
        $basePath = $this->app->getBasePath();
        $fullPath = $basePath . DIRECTORY_SEPARATOR . ltrim($relativePath, DIRECTORY_SEPARATOR);

        $router = $this->app->make(RouterInterface::class);

        if (file_exists($fullPath)) {
            require $fullPath;
        } else {
            if (function_exists('logs')) {
                logs()->warning("Routes from {$relativePath} wasn't found");
            }
        }
    }

    public function addNamespace(string $namespace, string|array $hints): void
    {
        try {
            template()->addNamespace($namespace, $hints);
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning("Failed to register view namespace {$namespace}: " . $e->getMessage());
            }
        }
    }

    public function registerComponents(array $components): void
    {
        Yoyo::registerComponents($components);
    }

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
    }

    public function boot(\DI\Container $container): void
    {
    }

    /**
     * Default no-op, so declaring RequestBootableInterface never breaks an existing provider.
     */
    public function bootRequest(\DI\Container $container): void
    {
    }
}
