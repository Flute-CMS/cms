<?php

declare(strict_types = 1);

namespace Flute\Core\Listeners;

use Flute\Core\Database\DatabaseTimingLogger;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Services\PerformanceStatsService;

use function defined;

use const FLUTE_DB_SETUP_END;
use const FLUTE_DEFERRED_SAVE_END;
use const FLUTE_DISPATCH_END;
use const FLUTE_EVENTS_END;
use const FLUTE_ROUTER_START;

class RequestTimingListener
{
    public static function onRouteResponse(ResponseEvent $event): void
    {
        if (!is_development()) {
            return;
        }

        $req = request();
        if ($req->isPrefetch()) {
            return;
        }

        $now = microtime(true);

        // Worker mode: the FLUTE_* constants were define()d once at boot, so they are
        // stale for every request after the first. Reporting no phase breakdown beats
        // reporting a growing fiction.
        $workerStart = isset($_SERVER['FLUTE_REQUEST_START']) ? (float) $_SERVER['FLUTE_REQUEST_START'] : null;

        // Start the clock where the visitor's wait starts, before autoload and providers; phases stay relative to the router.
        $routerStart = defined('FLUTE_ROUTER_START') ? (float) FLUTE_ROUTER_START : $now;
        $start = $workerStart ?? ( defined('FLUTE_START') ? (float) FLUTE_START : $routerStart );
        $total = max(0.0, $now - $start);
        $boot = max(0.0, $routerStart - $start);

        // Phase timings (may be null if constants are not defined)
        $dbSetupEnd = $workerStart === null && defined('FLUTE_DB_SETUP_END') ? (float) FLUTE_DB_SETUP_END : null;
        $dispatchEnd = $workerStart === null && defined('FLUTE_DISPATCH_END') ? (float) FLUTE_DISPATCH_END : null;
        $eventsEnd = $workerStart === null && defined('FLUTE_EVENTS_END') ? (float) FLUTE_EVENTS_END : null;
        $deferredEnd = $workerStart === null && defined('FLUTE_DEFERRED_SAVE_END')
            ? (float) FLUTE_DEFERRED_SAVE_END
            : null;

        $db = DatabaseTimingLogger::getTotalTime();
        $dbCount = DatabaseTimingLogger::getTotalCount();
        $dbPct = $total > 0 ? round(( $db / $total ) * 100, 1) : 0.0;

        $mem = memory_get_peak_usage(true);
        $memMb = round($mem / ( 1024 * 1024 ), 1);

        $path = $req->getRequestUri();
        $method = $req->getMethod();
        $ip = $req->getClientIp();
        $userId = user()->isLoggedIn() ? (int) user()->id : null;

        $totalMs = (int) round($total * 1000);

        $context = [
            'method' => $method,
            'path' => $path,
            'ip' => $ip,
            'user_id' => $userId,
            'total_ms' => $totalMs,
            'db_ms' => (int) round($db * 1000),
            'db_count' => $dbCount,
            'db_pct' => $dbPct,
            'mem_mb' => $memMb,
            'phase_boot_ms' => (int) round($boot * 1000),
            'phase_db_setup_ms' => $dbSetupEnd ? (int) round(( $dbSetupEnd - $routerStart ) * 1000) : null,
            'phase_dispatch_ms' => $dbSetupEnd && $dispatchEnd
                ? (int) round(( $dispatchEnd - $dbSetupEnd ) * 1000)
                : null,
            'phase_events_ms' => $dispatchEnd && $eventsEnd ? (int) round(( $eventsEnd - $dispatchEnd ) * 1000) : null,
            'phase_deferred_ms' => $eventsEnd && $deferredEnd
                ? (int) round(( $deferredEnd - $eventsEnd ) * 1000)
                : null,
        ];

        logs()->info('request.summary', $context);

        PerformanceStatsService::saveRouteStats();
    }
}
