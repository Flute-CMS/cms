<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Providers;

use DI\Container;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Debug\DebugProfilerController;
use Flute\Core\Debug\FluteDebugErrors;
use Flute\Core\Debug\Profiler\Collector\DumpCollector;
use Flute\Core\Debug\Profiler\Collector\LogsCollector;
use Flute\Core\Debug\Profiler\Stack\StackProfiler;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Registers the dev-only debug profiler endpoint.
 *
 * Controllers under app/Core are not auto-scanned, so the route is wired here explicitly.
 * A worker boots before any visitor: there each debug request attaches the collectors (once per process) and the
 * route; whatever they capture is shown only to a request that is_debug() itself.
 */
final class DebugServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function boot(Container $container): void
    {
        if (!self::isWorker()) {
            $this->attach($container);
        }
    }

    public function bootRequest(Container $container): void
    {
        if (self::isWorker()) {
            // A classic request starts the call graph at the front controller; a worker's per-request
            // window begins here, before routes and controllers.
            StackProfiler::startIfRequested();

            $this->attach($container);
        }
    }

    private function attach(Container $container): void
    {
        if (function_exists('is_cli') && is_cli()) {
            return;
        }

        if (!function_exists('is_debug') || !is_debug()) {
            return;
        }

        FluteDebugErrors::boot();

        // Attach the in-memory Monolog buffer EARLY so the profiler's Logs panel
        // captures this request's records (collectors run after the response).
        LogsCollector::boot();

        // Intercept dump()/dd() before controllers run so the Dump panel can
        // capture values instead of leaving them in the response body.
        DumpCollector::register();

        $container->get(Router::class)->registerAttributeRoutesFromClass(DebugProfilerController::class);
    }

    private static function isWorker(): bool
    {
        return defined('FLUTE_WORKER') && FLUTE_WORKER;
    }
}
