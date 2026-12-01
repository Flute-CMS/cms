<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Controllers\HealthController;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\SystemHealth\EnvironmentProbes;
use Flute\Core\SystemHealth\SystemHealthCheck;

class SystemHealthServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SystemHealthCheck::class => \DI\create(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        $this->registerHealthRoutes($container);

        $surfaces = $container->get(SurfaceRegistry::class);
        foreach (EnvironmentProbes::ALL as $probe) {
            $surfaces->add(SurfaceKeys::HEALTH_PROBE, $probe);
        }

        if (function_exists('is_cli') && is_cli()) {
            $container->get(SystemHealthCheck::class)->run();
        }
    }

    public function bootRequest(\DI\Container $container): void
    {
        if (function_exists('is_admin_path') && !is_admin_path()) {
            return;
        }

        $container->get(SystemHealthCheck::class)->run();
    }

    /**
     * /health/live is registered here: the liveness probe must skip the default middleware group (maintenance would 503 it, throttle touches the cache).
     */
    private function registerHealthRoutes(\DI\Container $container): void
    {
        $router = $container->get(Router::class);

        $router->registerAttributeRoutesFromClass(HealthController::class);

        $router
            ->get('/health/live', [HealthController::class, 'live'])
            ->name('health.live')
            ->withoutMiddleware(['maintenance', 'throttle', 'ban.check']);
    }
}
