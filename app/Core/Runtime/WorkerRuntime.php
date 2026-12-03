<?php

declare(strict_types = 1);

namespace Flute\Core\Runtime;

use Flute\Core\App;
use Flute\Core\Support\ProjectPath;
use Throwable;

/**
 * Serves requests from a booted App that stays alive between them, which is the
 * whole point: the ~470 ms Flute spends registering providers, modules, the ORM
 * schema and translations is paid once per worker instead of once per request.
 *
 * Correctness rests entirely on {@see RequestScope} — read it before adding a
 * service that touches the request, the session or the current user.
 */
final class WorkerRuntime
{
    private const DEFAULT_MAX_REQUESTS = 500;

    private const GENERATION_FILE = 'storage/app/worker_generation';

    private readonly RequestScope $scope;

    /** @var null|callable():bool */
    private $preflight;

    /** @var null|callable():bool */
    private $updateGate;

    /** @var null|callable():void */
    private readonly mixed $afterResponse;

    private readonly string $bootGeneration;

    /** Set in the process that asked for the restart, or once this worker found settings saved by another. */
    private static bool $retiring = false;

    /** A request is running in this worker: a restart it asks for is swept once the answer is out. */
    private static bool $inRequest = false;

    /** After this answer, take the refusals of the other stale workers. */
    private static bool $sweep = false;

    /** A restart asked for once this request is done. */
    private static bool $pending = false;

    /**
     * @param null|callable():bool $preflight Runs before routing; returning true means it already answered the
     *                                        request. Carries the maintenance and dev-reload gates that
     *                                        public/index.php runs per request.
     * @param null|string $epochFile bumped by whatever changes what a worker booted with (a module switched on
     *                               or off, `cache:clear`); defaults to the cache epoch file. A saved setting
     *                               restarts the workers through {@see restartAll()} instead.
     * @param null|string $bootGeneration the generation file as it was before the app booted; read now when null
     * @param null|callable():bool $updateGate true when an engine update holds the site and it answered; runs
     *                                         before anything else, so the refusal loads no class this worker
     *                                         does not hold already
     * @param null|callable():void $afterResponse
     */
    public function __construct(
        private readonly App $app,
        ?callable $preflight = null,
        ?RequestScope $scope = null,
        private readonly ?string $epochFile = null,
        private readonly ?string $generationFile = null,
        ?string $bootGeneration = null,
        ?callable $updateGate = null,
        ?callable $afterResponse = null,
    ) {
        $this->preflight = $preflight;
        $this->updateGate = $updateGate;
        $this->afterResponse = $afterResponse;
        $this->scope = $scope ?? new RequestScope();
        $this->bootGeneration = $bootGeneration ?? $this->generation();
        self::$retiring = false;
        self::$inRequest = false;
        self::$sweep = false;
        self::$pending = false;
    }

    public static function isSupported(): bool
    {
        return function_exists('frankenphp_handle_request');
    }

    public function serve(): void
    {
        $max = $this->maxRequests();
        $handled = 0;

        // macOS has one execution timer per process: it would fire in a thread PHP does not own and stop the server.
        if (PHP_OS_FAMILY === 'Darwin') {
            @set_time_limit(0);
        }

        $ranApp = false;
        $handler = function () use (&$ranApp): void {
            $ranApp = $this->handle();
        };
        $bootEpoch = $this->epoch();

        while (\frankenphp_handle_request($handler)) {
            $handled++;

            if ($ranApp && $this->afterResponse !== null) {
                try {
                    ( $this->afterResponse )();
                } catch (Throwable $e) {
                    error_log('Worker post-response task failed: ' . $e::class);
                }
            }

            // The answer is out: the idle stale workers spend their refusals on probes, not on visitors.
            if (self::$sweep) {
                self::$sweep = false;
                WorkerSweep::sweep(self::siteUrl(), $this->generationFile ?? (string) self::generationPath());
            }

            gc_collect_cycles();

            // Recycled rather than trusted forever: a leak anywhere in 20k files
            // of app + vendor would otherwise grow until the box swaps.
            if ($max > 0 && $handled >= $max) {
                break;
            }

            // This worker or another changed what it booted with; FrankenPHP starts a fresh one.
            if (self::$retiring || $this->epoch() !== $bootEpoch || $this->generation() !== $this->bootGeneration) {
                break;
            }
        }
    }

    private function handle(): bool
    {
        // Checked before the generation too: a worker that read the journal before the update wrote it and the
        // generation after would take itself for fresh.
        if ($this->updateGate !== null && ( $this->updateGate )() === true) {
            self::$retiring = true;

            return false;
        }

        // Settings saved elsewhere since the boot: services built from the old ones would serve this request beside
        // the new config. Nothing of the app runs; the client retries on a freshly booted worker.
        $probe =
            isset($_SERVER['HTTP_' . strtoupper(str_replace('-', '_', WorkerSweep::HEADER))])
            && ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'HEAD';

        $generation = $this->generation();
        if ($generation !== $this->bootGeneration) {
            self::$retiring = true;
            // Whoever wrote the signal (a console, another server) may not have swept: the first refusal does.
            self::$sweep = !$probe;
            self::answerRestarting($generation);

            return false;
        }

        if ($probe) {
            http_response_code(204);
            header('Cache-Control: no-store');
            header(WorkerSweep::HEADER . ': ' . WorkerSweep::marker($generation));

            return false;
        }

        self::$inRequest = true;

        try {
            $this->scope->reset($this->app->getContainer());

            if ($this->preflight !== null && ( $this->preflight )() === true) {
                return false;
            }

            $this->app->run();
        } catch (Throwable $e) {
            $this->renderFailure($e);
        } finally {
            $this->scope->finish();
            if (self::$pending) {
                self::$pending = false;
                self::restartAll();
            }
            self::$inRequest = false;
        }

        return true;
    }

    /**
     * Scripts repeat on the marker header (admin-elevation.js) and never swap this in; the text is for a form sent
     * without them. No translator exists at this point, so it is picked from the browser's languages.
     */
    private static function answerRestarting(string $generation): void
    {
        if (headers_sent()) {
            return;
        }
        http_response_code(503);
        header('Retry-After: 1');
        header('X-Flute-Restarting: 1');
        header(WorkerSweep::HEADER . ': ' . WorkerSweep::marker($generation));
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            header('Refresh: 1');
        }

        $language = strtolower(substr((string) ( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '' ), 0, 2));
        echo
            match ($language) {
                'ru' => 'Сайт перезапускается, чтобы применить изменения. Повторите действие через секунду.',
                'uk' => 'Сайт перезапускається, щоб застосувати зміни. Повторіть дію за секунду.',
                default => 'The site is restarting to apply changes. Repeat the action in a second.',
            }
        ;
    }

    private function renderFailure(Throwable $e): void
    {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
        }

        if (function_exists('logs')) {
            try {
                logs()->error('Worker request failed: ' . $e->getMessage(), [
                    'exception' => $e::class,
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the logger itself failed: nowhere left to report.
            }
        }

        echo
            self::showsDetails()
                ? $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
                : 'Internal Server Error'
        ;
    }

    /**
     * FLUTE_DEBUG is fixed at worker boot, and is_debug() may still see the previous request when the reset
     * failed: details are shown only when both agree.
     */
    private static function showsDetails(): bool
    {
        if (!defined('FLUTE_DEBUG') || !FLUTE_DEBUG || !function_exists('is_debug')) {
            return false;
        }

        try {
            return is_debug();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Restarts every worker: a saved setting, a module or theme switched. Call it once, after the change is stored
     * and its caches are dropped: a worker that boots right after the write must already see the new state.
     * The cache stays, which the cache epoch would empty.
     */
    public static function restartAll(?string $generationFile = null): void
    {
        self::$retiring = true;
        $file = $generationFile ?? self::generationPath();
        if ($file === null || !self::writeGeneration($file)) {
            return;
        }

        if (self::$inRequest) {
            self::$sweep = true;
        } elseif (PHP_SAPI === 'cli' && getenv('FLUTE_TESTING') !== '1') {
            WorkerSweep::sweep(self::siteUrl(), $file);
        }
    }

    /**
     * {@see restartAll()} for a change whose last part runs after the answer (a module's schema refresh, queued for
     * then): once, when this request is done; at once in a console.
     */
    public static function restartAllAfterRequest(): void
    {
        if (PHP_SAPI === 'cli' && !self::$inRequest) {
            self::restartAll();

            return;
        }
        if (self::$pending) {
            return;
        }
        self::$pending = true;
        // Also covers a worker request that ended in exit() or a fatal error, which skips the request's own finally.
        register_shutdown_function(static function (): void {
            if (self::$pending) {
                self::$pending = false;
                self::restartAll();
            }
        });
    }

    private static function siteUrl(): string
    {
        try {
            return function_exists('config') ? (string) config('app.url', '') : '';
        } catch (Throwable) {
            return '';
        }
    }

    private static function writeGeneration(string $file): bool
    {
        if (@file_put_contents($file, (string) hrtime(true), LOCK_EX) !== false) {
            return true;
        }

        $message = 'Workers keep the old settings: the restart signal ' . $file . ' cannot be written';
        if (function_exists('logs')) {
            try {
                logs()->error($message);

                return false;
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the logger failed: the PHP log below still records it.
            }
        }
        @error_log($message);

        return false;
    }

    /** A test run points this elsewhere, so a setting saved by a test never restarts the workers of a site served from the same tree. */
    private static function generationPath(): ?string
    {
        return defined('BASE_PATH') ? self::generationFile(\BASE_PATH) : null;
    }

    /** Also read by public/index.php before the boot, when no helper is loaded yet. */
    public static function generationFile(string $basePath): string
    {
        return ProjectPath::resolve(getenv('WORKER_GENERATION_FILE') ?: self::GENERATION_FILE, $basePath);
    }

    private function epoch(): string
    {
        $file = $this->epochFile ?? ( function_exists('cache_epoch_path') ? cache_epoch_path() : null );

        return $file === null ? '' : (string) @file_get_contents($file);
    }

    private function generation(): string
    {
        $file = $this->generationFile ?? self::generationPath();

        return $file === null ? '' : (string) @file_get_contents($file);
    }

    private function maxRequests(): int
    {
        $configured = $_SERVER['FLUTE_WORKER_MAX_REQUESTS'] ?? getenv('FLUTE_WORKER_MAX_REQUESTS');

        if ($configured === false || $configured === '') {
            return self::DEFAULT_MAX_REQUESTS;
        }

        return max(0, (int) $configured);
    }
}
