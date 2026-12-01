<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Controllers\MetricsController;
use Flute\Core\Metrics\MetricRegistry;
use Flute\Core\Metrics\MetricsCollector;
use Flute\Core\Metrics\PrometheusRenderer;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Wires the Prometheus metrics endpoint.
 * Gating mirrors HealthController::deep():
 *   - config('metrics.token') set → route registered WITHOUT can:admin; the
 *     controller enforces the token (lets a tokenless Prometheus scraper reach it).
 *   - token null (default) → route registered WITH the can:admin middleware, so
 *     only authenticated admins can scrape. NEVER unauthenticated + tokenless.
 */
class MetricsServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            MetricRegistry::class => \DI\autowire(),
            // Singleton collector so app code can push counters/gauges through
            // the same registry that the scrape renders.
            MetricsCollector::class => \DI\factory(
                static fn(Container $c): MetricsCollector => new MetricsCollector(
                    $c->get(MetricRegistry::class),
                    $c->get(SurfaceRegistry::class),
                ),
            ),
            PrometheusRenderer::class => \DI\autowire(),
        ]);
    }

    public function boot(Container $container): void
    {
        if (function_exists('is_cli') && is_cli()) {
            return;
        }

        $router = $container->get(Router::class);

        $token = config('metrics.token');
        $hasToken = is_string($token) && $token !== '';

        $route = $router->match(['GET', 'HEAD'], '/metrics', MetricsController::class)->name('metrics');

        // Token absent → fall back to admin-only gating (defense in depth: the
        // controller still serves the body only after this passes).
        if (!$hasToken) {
            $route->middleware('can:admin');
        }
    }
}
