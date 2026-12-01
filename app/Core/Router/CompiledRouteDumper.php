<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Services\FileLockService;
use Symfony\Component\Routing\Generator\Dumper\CompiledUrlGeneratorDumper;
use Symfony\Component\Routing\Matcher\CompiledUrlMatcher;
use Symfony\Component\Routing\Matcher\Dumper\CompiledUrlMatcherDumper;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

/**
 * The compiled matcher of a route table, kept in a file named after the table it was built from.
 *
 * A request reads only the file of the table it holds itself: one written from an older table —
 * by a request that started before an address changed, by a worker that has not seen the change,
 * or still held by opcache — has another name and is never matched against.
 */
final class CompiledRouteDumper
{
    /** Where the files live; null = the site's cache. A test names its own directory. */
    public static ?string $directory = null;

    /** The file holding the compiled matcher of exactly these routes. */
    public static function file(string $side, RouteCollection $routes): string
    {
        $hash = hash_init('xxh128');
        foreach ($routes as $name => $route) {
            hash_update($hash, serialize([
                $name,
                $route->getPath(),
                $route->getHost(),
                $route->getMethods(),
                $route->getSchemes(),
                $route->getDefaults(),
                $route->getRequirements(),
                $route->getCondition(),
            ]));
        }

        return (
            ( self::$directory ?? path('storage/app/cache') ) . "/routes_compiled_{$side}_" . hash_final($hash) . '.php'
        );
    }

    /** The file of a table known by a fingerprint of its registrations rather than by its routes. */
    public static function named(string $side, string $fingerprint): string
    {
        return ( self::$directory ?? path('storage/app/cache') ) . "/routes_compiled_{$side}_{$fingerprint}.php";
    }

    /** @return array<string, array<int, mixed>>|null the compiled URL generator stored in $file */
    public static function urls(string $file): ?array
    {
        $compiled = @include $file;

        return is_array($compiled) ? $compiled : null;
    }

    /** The matcher stored in $file, or null when there is none yet. */
    public static function matcher(string $file, RequestContext $context): ?CompiledUrlMatcher
    {
        // include, not require: the file may be dropped between any check and the read.
        $compiled = @include $file;

        return is_array($compiled) ? new CompiledUrlMatcher($compiled, $context) : null;
    }

    /**
     * Remove the compiled matchers nobody will read again. Called by whatever changes which
     * address leads where — a module switched on or off, an address saved in the settings.
     * Housekeeping only: a table that changed already reads a file of another name.
     */
    public static function forget(): void
    {
        foreach (glob(( self::$directory ?? path('storage/app/cache') ) . '/routes_compiled_*.php') ?: [] as $file) {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($file, true);
            }
            @unlink($file);
        }
    }

    /**
     * Serializes the routes and atomically writes them to $cacheFile; under lock contention the dump is skipped.
     *
     * @param RouteCollection $routes Routes to compile.
     * @param string $cacheFile Absolute path of the target cache file.
     */
    public function dump(RouteCollection $routes, string $cacheFile): void
    {
        self::write($cacheFile, static fn(): string => ( new CompiledUrlMatcherDumper($routes) )->dump());
    }

    public function dumpUrls(RouteCollection $routes, string $cacheFile): void
    {
        self::write($cacheFile, static fn(): string => ( new CompiledUrlGeneratorDumper($routes) )->dump());
    }

    /** @param \Closure(): string $compile */
    private static function write(string $cacheFile, \Closure $compile): void
    {
        FileLockService::withLockOrFallback($cacheFile . '.lock', static function () use ($compile, $cacheFile): void {
            // Named after its table: whoever held the lock before already wrote this very content.
            try {
                if (is_array(@include $cacheFile)) {
                    return;
                }
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — a truncated file is written again below.
            }

            try {
                self::writeAtomically($cacheFile, $compile());
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs()->warning($e);
                }
            }
        });
    }

    private static function writeAtomically(string $cacheFile, string $contents): void
    {
        try {
            CompiledPaths::writeAtomic($cacheFile, $contents);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — best-effort: the router falls back to the UrlMatcher
        }
    }
}
