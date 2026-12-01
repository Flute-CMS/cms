<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Debug\Exception\FluteExceptionPageRenderer;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\ExceptionReporter;
use Symfony\Component\ErrorHandler\ErrorHandler;

/**
 * Dev error handler: Symfony ErrorHandler for debug requests outside the CLI; production keeps its own error pages.
 * It escalates warnings and notices to exceptions, which is why ScssCompilation keeps its demotion guard.
 * A worker boots before any visitor and serves many: there the handler is set up by the first debug request and
 * every request decides for itself whether it escalates and whether it sees the detailed page.
 */
class SymfonyErrorHandlerServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    // Never deprecations: error_reporting already excludes them in bootstrap/app.php.
    private const THROW_AT = \E_ALL & ~\E_DEPRECATED & ~\E_USER_DEPRECATED;

    private static ?ErrorHandler $handler = null;

    private static bool $answered = false;

    public function boot(\DI\Container $container): void
    {
        if (is_cli() || self::isWorker() || !is_debug()) {
            return;
        }

        self::install();
    }

    public function bootRequest(\DI\Container $container): void
    {
        self::$answered = false;

        if (is_cli() || !self::isWorker()) {
            return;
        }

        $debug = self::isDebugRequest();

        if ($debug && self::$handler === null) {
            self::install();
        }

        self::$handler?->throwAt($debug ? self::THROW_AT : 0, true);
    }

    public static function handleUncaught(\Throwable $e): void
    {
        try {
            if (class_exists(ExceptionReporter::class)) {
                ExceptionReporter::report($e, 'uncaught');
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause Reporting must never mask the original throwable.
        }

        if (!self::isDebugRequest()) {
            // One answer per request: Symfony falls back to its own page for the next throwable (the fatal PHP makes of
            // this one at shutdown), and PHP would print that fatal with its path; the visitor gets the first page only.
            self::$handler?->setExceptionHandler([self::class, 'handleUncaught']);
            @ini_set('display_errors', '0');

            if (!self::$answered && !headers_sent() && function_exists('flute_render_emergency_page')) {
                self::$answered = true;
                flute_render_emergency_page(500, 'Internal Server Error');
            }

            return;
        }

        $page = ( new FluteExceptionPageRenderer() )->render($e);

        if (!headers_sent()) {
            http_response_code($page['status']);
            header('Content-Type: text/html; charset=UTF-8', true);
        }

        echo $page['html'];
    }

    private static function install(): void
    {
        $GLOBALS['__flute_symfony_error_handler_registered'] = true;

        $handler = ErrorHandler::register();
        $handler->throwAt(self::THROW_AT, true);

        if (function_exists('logs')) {
            $handler->setDefaultLogger(logs());
        }

        $handler->setExceptionHandler([self::class, 'handleUncaught']);

        self::$handler = $handler;
    }

    private static function isWorker(): bool
    {
        return defined('FLUTE_WORKER') && FLUTE_WORKER;
    }

    private static function isDebugRequest(): bool
    {
        try {
            return is_debug();
        } catch (\Throwable) {
            return false;
        }
    }
}
