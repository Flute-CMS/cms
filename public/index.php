<?php

use Flute\Core\App;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

// `flute serve` falls back to PHP's built-in server, which runs this file as the
// router for every request. Returning false hands static assets back to the server
// instead of booting the whole app for a .css file.
if (PHP_SAPI === 'cli-server') {
    $requestedPath = urldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $requested = __DIR__ . $requestedPath;

    // The raw request path is not normalised here: `/../composer.json` would read outside public/.
    if (!in_array('..', explode('/', str_replace('\\', '/', $requestedPath)), true) && is_file($requested)) {
        // The built-in server sends no validators and compresses nothing, so the browser re-downloaded every
        // asset, in full, on every page load. Known types are served here: `?v=<mtime>` URLs change with the
        // file, so they are immutable; a script or stylesheet without it revalidates (304), a font is kept a
        // year (as in .htaccess), an image a week. Text is gzipped, or sent as its brotli copy when there is one.
        $types = [
            'css' => 'text/css',
            'js' => 'text/javascript',
            'mjs' => 'text/javascript',
            'json' => 'application/json',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'ico' => 'image/x-icon',
            'woff2' => 'font/woff2',
            'woff' => 'font/woff',
            'ttf' => 'font/ttf',
        ];
        $extension = strtolower(pathinfo($requested, PATHINFO_EXTENSION));
        $type = $types[$extension] ?? null;

        if ($type === null || ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'GET') {
            return false;
        }

        $accepts = (string) ( $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '' );
        // A built file's brotli copy (Template\Precompressed) goes out as is.
        $brotli =
            in_array($extension, ['css', 'js', 'svg'], true)
            && str_contains($accepts, 'br')
            && is_file($requested . '.br')
            && filemtime($requested . '.br') >= filemtime($requested);
        $gzip =
            !$brotli
            && in_array($extension, ['css', 'js', 'mjs', 'json', 'svg', 'ico'], true)
            && filesize($requested) > 1024
            && str_contains($accepts, 'gzip');

        $mtime = (int) filemtime($requested);
        $etag =
            '"'
            . dechex($mtime)
            . '-'
            . dechex((int) filesize($requested))
            . ( $brotli ? '-br' : ( $gzip ? '-gzip' : '' ) )
            . '"';
        header_remove('X-Powered-By');
        header('Content-Type: ' . $type);
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        header('Vary: Accept-Encoding');
        if (isset($_GET['v']) || str_contains($requested, '/assets/img/cache/sizes/')) {
            header('Cache-Control: public, max-age=31536000, immutable');
        } elseif (in_array($extension, ['css', 'js', 'mjs', 'json'], true)) {
            header('Cache-Control: no-cache');
        } elseif (in_array($extension, ['woff2', 'woff', 'ttf'], true)) {
            header('Cache-Control: public, max-age=31536000');
        } else {
            header('Cache-Control: public, max-age=604800');
        }

        if (( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) === $etag) {
            http_response_code(304);

            return true;
        }

        $body = (string) file_get_contents($requested . ( $brotli ? '.br' : '' ));
        if ($brotli) {
            header('Content-Encoding: br');
        } elseif ($gzip) {
            $body = (string) gzencode($body, 6);
            header('Content-Encoding: gzip');
        }

        header('Content-Length: ' . strlen($body));
        echo $body;

        return true;
    }
}

// Checked before anything is required: every bootstrap file below is written
// against modern syntax and would fail to parse instead of reporting this.
// This file itself must stay parseable by PHP 7 (no match, arrow functions or catch without a variable).
if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('Flute requires PHP 8.2 or newer. This server runs PHP ' . PHP_VERSION . '.');
}

$basePath = dirname(__DIR__) . DIRECTORY_SEPARATOR;

if (!defined('BASE_PATH')) {
    define('BASE_PATH', $basePath);
}

// An engine update renames bootstrap/ and app/: while its journal holds the site, the runner it staged answers
// before any of them is loaded. Null: no update; false: the journal names no runner.
$fluteUpdateRunner = static function () use ($basePath) {
    $journal = @file_get_contents($basePath . 'storage/app/update/journal.json');
    $journal = is_string($journal) ? json_decode($journal, true) : null;
    $holding = array('switch', 'migrate', 'verify', 'finish', 'rollback', 'stuck');
    if (
        !is_array($journal)
        || ( $journal['format'] ?? null ) !== 1
        || !in_array($journal['phase'] ?? null, $holding, true)
    ) {
        return null;
    }
    $runner =
        $basePath
        . 'storage/app/update/'
        . basename((string) ( $journal['paths']['runner'] ?? '' ))
        . '/update-runner.php';
    if (!is_file($runner)) {
        return false;
    }
    require_once $runner;

    return true;
};
$fluteUpdate = $fluteUpdateRunner();
if ($fluteUpdate === false) {
    http_response_code(503);
    header('Retry-After: 30');
    header('Cache-Control: no-store');
    exit('The site is being updated.');
}
if ($fluteUpdate === true) {
    if (getenv('FLUTE_WORKER') === '1' && function_exists('frankenphp_handle_request')) {
        FluteUpdateRunner::enterWorker($basePath);

        return;
    }
    if (FluteUpdateRunner::enterHttp($basePath)) {
        exit();
    }
}

require_once $basePath . 'bootstrap/fatal-error-handler.php';
flute_register_fatal_handler();

// Must be known before bootstrap/app.php boots the providers: App::shouldBootProvider()
// stops gating by request context in worker mode, and providers move their
// request-dependent half to bootRequest(). Set by `flute serve --worker`.
if (!defined('FLUTE_WORKER')) {
    define('FLUTE_WORKER', getenv('FLUTE_WORKER') === '1' && function_exists('frankenphp_handle_request'));
}

// A worker's first pass is its boot, not a request: there is nobody to show the maintenance page to, and
// leaving here would keep the server from starting. Every request it serves runs these gates below.
require_once $basePath . 'bootstrap/maintenance-gate.php';
if (!FLUTE_WORKER && flute_maintenance_gate($basePath)) {
    exit();
}

// No vendor/ yet: show the installer instead of the front controller, which
// cannot boot without an autoloader.
require_once $basePath . 'bootstrap/vendor-gate.php';
if (flute_vendor_gate($basePath)) {
    exit();
}

require_once $basePath . 'bootstrap/dev-reload-gate.php';
if (!FLUTE_WORKER && flute_dev_reload_gate($basePath)) {
    exit();
}

// Read before the boot: settings saved while this worker boots must still count as newer than what it loaded.
// The autoloader is not there yet: the class and the one it calls are taken by hand.
$generationFile = null;
$bootGeneration = '';
if (FLUTE_WORKER) {
    require_once $basePath . 'app/Core/Support/ProjectPath.php';
    require_once $basePath . 'app/Core/Runtime/WorkerRuntime.php';
    $generationFile = \Flute\Core\Runtime\WorkerRuntime::generationFile($basePath);
    $bootGeneration = (string) @file_get_contents($generationFile);
}

// Opt-in call-graph profiling for the whole request. No Flute class exists yet: the autoloader
// arrives with the bootstrap require below, so the extension is enabled raw; the stack collector
// drains it once the response is ready. A resident worker starts it per request in bootRequest()
// instead. Kept in PHP-7-parseable form: the version gate above must still run.
if (!FLUTE_WORKER && getenv('FLUTE_STACK_PROFILER') === '1' && function_exists('xhprof_enable')) {
    // Anything a previous request left collecting in this process is abandoned, never merged.
    @xhprof_disable();
    xhprof_enable(defined('XHPROF_FLAGS_NO_BUILTINS') ? XHPROF_FLAGS_NO_BUILTINS : 0);
}

try {
    /** @var App $app */
    $app = require_once $basePath . 'bootstrap/app.php';
    $booted = true;

    if (FLUTE_WORKER) {
        // The gates above already ran for the boot pass; re-run the request-scoped
        // ones for every request the resident worker serves.
        $preflight = static function () use ($basePath): bool {
            return flute_maintenance_gate($basePath) || flute_dev_reload_gate($basePath);
        };

        // A worker booted before the update holds the old classes: it answers and retires, the steps are left to
        // workers that boot during the update.
        $updateGate = static function () use ($basePath, $fluteUpdateRunner): bool {
            $loaded = $fluteUpdateRunner();
            if ($loaded === null) {
                return false;
            }
            if ($loaded === true) {
                $journal = FluteUpdateRunner::read($basePath);
                FluteUpdateRunner::answerMaintenance($basePath, ( $journal['phase'] ?? null ) === 'stuck');
            } else {
                http_response_code(503);
                header('Retry-After: 30');
                echo 'The site is being updated.';
            }

            return true;
        };

        ( new \Flute\Core\Runtime\WorkerRuntime(
            $app,
            $preflight,
            null,
            null,
            $generationFile,
            $bootGeneration,
            $updateGate,
            static function () use ($app): void {
                $app->get(\Flute\Core\Platform\Services\InstallationGrantService::class)->refreshIfDue();
                $app->get(\Flute\Core\ModulesManager\ModuleManager::class)->recheckLicences();
            },
        ) )->serve();
    } else {
        $app->run();
    }
} catch (\Throwable $e) {
    if ($e instanceof SuspiciousOperationException) {
        if (function_exists('logs')) {
            try {
                logs()->warning('Suspicious request rejected', [
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                    'host' => $_SERVER['HTTP_HOST'] ?? null,
                    'x_forwarded_host' => $_SERVER['HTTP_X_FORWARDED_HOST'] ?? null,
                    'x_forwarded_proto' => $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null,
                    'x_forwarded_port' => $_SERVER['HTTP_X_FORWARDED_PORT'] ?? null,
                    'x_forwarded_for' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
                    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? null,
                    'request_uri' => $_SERVER['REQUEST_URI'] ?? null,
                ]);
            } catch (\Throwable $loggingFailure) {
                @error_log('Failed to log suspicious request: ' . $loggingFailure->getMessage());
            }
        }

        http_response_code(400);
        exit('Bad Request');
    }

    // A worker that cannot boot (the database is down, a module is broken) must not leave: FrankenPHP stops
    // the whole server when its workers never start taking requests. It answers with the error page instead
    // and ends after a few seconds, so that a fresh worker tries the boot again.
    if (FLUTE_WORKER && !isset($booted)) {
        @error_log('Flute worker could not boot: ' . get_class($e) . ': ' . $e->getMessage());

        if (class_exists(\Flute\Core\Support\ExceptionReporter::class)) {
            try {
                \Flute\Core\Support\ExceptionReporter::report($e, 'worker.boot');
            } catch (\Throwable $reportFailure) {
                @error_log('Flute worker boot report failed: ' . $reportFailure->getMessage());
            }
        }

        $retryAt = time() + 5;
        $page = static function () use ($basePath, $e): void {
            if (!flute_maintenance_gate($basePath)) {
                flute_render_emergency_page(500, 'Internal Server Error', $e->getFile(), $e->getLine());
            }
        };

        do {
            $serving = \frankenphp_handle_request($page);
        } while ($serving && time() < $retryAt);

        return;
    }

    $isDebug = defined('FLUTE_DEBUG') && FLUTE_DEBUG;

    // In debug, re-throw so the registered debug handler owns both rendering
    // and reporting. Production keeps the emergency fallback below.
    if ($isDebug) {
        throw $e;
    }

    // Crash report/local diagnostics — try full service, fall back to primitive
    if (class_exists(\Flute\Core\Support\ExceptionReporter::class)) {
        \Flute\Core\Support\ExceptionReporter::report($e, 'index');
    } elseif (class_exists(\Flute\Core\Services\CrashReportService::class)) {
        \Flute\Core\Services\CrashReportService::capture($e, ['source' => 'index']);
    } else {
        $payload = flute_build_crash_payload(
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            (int) $e->getCode(),
            $e->getTrace(),
        );
        flute_crash_report($payload);
    }

    flute_render_emergency_page(500, 'Internal Server Error', null, null);
}
