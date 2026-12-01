<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns;

use Closure;
use Composer\InstalledVersions;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Router\CompiledRouteDumper;
use Flute\Core\Router\DefinedRoutes;
use Symfony\Component\Routing\Route as SymfonyRoute;
use Throwable;

/**
 * Outside debug mode registration only records what it would put into the route tables. A request that
 * matches through the compiled matcher and links through the compiled generator never builds them; anything
 * that reads a table replays the record first, in registration order, so the tables are what eager
 * registration would have left. The compiled files are named by a fingerprint of the record.
 */
trait DefersRouteTables
{
    /** @var array<string, list<Closure(): void>> */
    private array $routeRegistrations = [];

    /** @var array<string, true> */
    private array $appliedRouteRegistrations = [];

    /** @var list<Closure(): void>|null */
    private ?array $recordingRouteRegistration = null;

    public function reuseRouteRegistration(string $key, Closure $register): void
    {
        $this->materializeRoutes();

        if (isset($this->appliedRouteRegistrations[$key])) {
            return;
        }

        if (isset($this->routeRegistrations[$key])) {
            foreach ($this->routeRegistrations[$key] as $apply) {
                $apply();
            }

            $this->routesAddedSinceBoot = true;
            $this->routePathIndex = null;
            $this->urlGenerator = null;
        } else {
            $outer = $this->recordingRouteRegistration;
            $this->recordingRouteRegistration = [];
            try {
                $register();
                $this->routeRegistrations[$key] = $this->recordingRouteRegistration;
            } finally {
                $this->recordingRouteRegistration = $outer;
            }
        }

        $this->appliedRouteRegistrations[$key] = true;
    }

    /** null = outside debug, on the web, outside a resident worker */
    public static ?bool $deferTables = null;

    /** @var list<array{0: string, 1: mixed, 2: mixed, 3: mixed}>|null */
    private ?array $deferred = null;

    private int $deferredTracked = 0;

    private ?string $fingerprint = null;

    /** @var array<string, array<int, mixed>>|null */
    private ?array $compiledUrls = null;

    private ?string $compiledUrlsOf = null;

    /**
     * @param array<string, list<array<string, mixed>>> $routes
     * @param array<string, mixed> $index {@see DefinedRoutes::index()}
     * @param list<string> $skipped controllers of the index already registered by an earlier scan
     */
    public function addDefinedRoutes(array $routes, array $index, array $skipped = []): void
    {
        if ($this->deferred === null || $this->groupStack !== []) {
            foreach ($routes as $className => $definitions) {
                /** @var array{methods: list<string>|string, uri: string, method: string} $definition */
                foreach ($definitions as $definition) {
                    $this->addDefinedRoute($className, $definition);
                }
            }

            return;
        }

        foreach ((array) ( $index['sections'] ?? [] ) as $key => $default) {
            $this->sectionSlug((string) $key, (string) $default);
        }

        $this->deferred[] = ['defs', $routes, $index, $skipped];
        if ($this->routePathIndex !== null) {
            $this->indexDefinedPaths($routes);
        }
        $this->routesAddedSinceBoot = true;
        $this->fingerprint = null;
    }

    public function materializeRoutes(): void
    {
        if ($this->deferred === null) {
            return;
        }

        $record = $this->deferred;
        $this->deferred = null;
        $this->fingerprint = null;
        $this->compiledUrls = null;
        $stack = $this->groupStack;
        $this->groupStack = [];

        try {
            foreach ($record as $entry) {
                if ($entry[0] === 'route') {
                    $entry[1]();

                    continue;
                }
                foreach ($entry[1] as $className => $definitions) {
                    /** @var array{methods: list<string>|string, uri: string, method: string} $definition */
                    foreach ($definitions as $definition) {
                        $this->addDefinedRoute($className, $definition);
                    }
                }
            }
        } finally {
            $this->groupStack = $stack;
        }

        $this->routePathIndex = null;
        $this->urlGenerator = null;
    }

    public function hasNamedRoute(string $name): bool
    {
        if ($this->deferred !== null) {
            $route = $this->deferredRoute($name);
            if ($route !== false) {
                return $route !== null;
            }
            $this->materializeRoutes();
        }

        return $this->routes->get($name) !== null;
    }

    /**
     * Applies a table change now, or records it with the routes it puts under a name in the main table.
     *
     * @param array<string, SymfonyRoute> $added
     * @param list<string> $removed
     */
    protected function place(Closure $apply, array $added, array $removed = []): void
    {
        if ($this->deferred === null) {
            if ($this->recordingRouteRegistration !== null) {
                $this->recordingRouteRegistration[] = $apply;
            }
            $apply();

            return;
        }

        $this->deferred[] = ['route', $apply, $added, $removed];
        $this->fingerprint = null;
        foreach ($this->routePathIndex !== null ? $added : [] as $route) {
            $this->routePathIndex[$route->getPath()][] = $route->getMethods();
        }
    }

    protected function routesFingerprint(): ?string
    {
        if ($this->deferred === null) {
            return null;
        }

        if ($this->fingerprint !== null) {
            return $this->fingerprint;
        }

        try {
            $hash = hash_init('xxh128');
            hash_update($hash, (string) InstalledVersions::getVersion('symfony/routing'));
            foreach ($this->deferred as $entry) {
                if ($entry[0] === 'defs') {
                    hash_update($hash, 'd' . $entry[2]['hash'] . implode(',', $entry[3] ?? []));

                    continue;
                }
                $routes = [];
                foreach ($entry[2] as $name => $route) {
                    $routes[$name] = [
                        $route->getPath(),
                        $route->getHost(),
                        $route->getMethods(),
                        $route->getSchemes(),
                        $route->getDefaults(),
                        $route->getRequirements(),
                        $route->getOptions(),
                        $route->getCondition(),
                    ];
                }
                hash_update($hash, serialize([$routes, $entry[3]]));
            }
            hash_update($hash, serialize($this->sectionAddresses()));
        } catch (Throwable) {
            return null;
        }

        return $this->fingerprint = hash_final($hash);
    }

    /**
     * The route registered under $name, built alone: null when none is, false when the record cannot tell.
     */
    protected function deferredRoute(string $name): SymfonyRoute|false|null
    {
        for ($i = count($this->deferred ?? []) - 1; $i >= 0; $i--) {
            $entry = $this->deferred[$i];
            if ($entry[0] === 'route') {
                if (isset($entry[2][$name])) {
                    return $entry[2][$name];
                }
                if (in_array($name, $entry[3], true)) {
                    return null;
                }

                continue;
            }

            [, $routes, $index] = $entry;
            $hit = $index['names'][$name] ?? null;
            if ($hit !== null && !isset($routes[DefinedRoutes::at($index['routes'], $hit)[0] ?? ''])) {
                return false;
            }
            foreach ($index['open'] ?? [] as $open) {
                [$class, $offset] = DefinedRoutes::at($index['routes'], $open) ?? ['', 0];
                if (( $hit === null || $open > $hit ) && isset($routes[$class][$offset])) {
                    $definition = $routes[$class][$offset];
                    $uri = $this->resolveSectionUri('/' . trim((string) $definition['uri'], '/'));
                    if (DefinedRoutes::name($uri, $definition) === $name) {
                        $hit = $open;
                    }
                }
            }
            if ($hit !== null) {
                [$class, $offset] = DefinedRoutes::at($index['routes'], $hit) ?? ['', 0];

                return isset($routes[$class][$offset])
                    ? $this->definedRoute($class, $routes[$class][$offset])[1]
                    : false;
            }
        }

        return null;
    }

    /** @return array<string, array<int, mixed>>|null null once the tables are built */
    protected function compiledUrls(): ?array
    {
        $fingerprint = $this->routesFingerprint();
        if ($fingerprint === null) {
            $this->materializeRoutes();

            return null;
        }

        if ($this->compiledUrlsOf === $fingerprint) {
            return $this->compiledUrls;
        }

        $urls = CompiledRouteDumper::urls(CompiledRouteDumper::named('urls', $fingerprint));
        if ($urls === null) {
            $this->materializeRoutes();
            $this->queueCompiledUrls($fingerprint);

            return null;
        }

        $this->compiledUrlsOf = $fingerprint;
        $this->compiledGenerator = null;

        return $this->compiledUrls = $urls;
    }

    protected function queueCompiledUrls(string $fingerprint): void
    {
        $routes = clone $this->routes;
        SWRQueue::queue('router.routes_compiled.urls', static function () use ($routes, $fingerprint): void {
            ( new CompiledRouteDumper() )->dumpUrls($routes, CompiledRouteDumper::named('urls', $fingerprint));
        });
    }

    protected function trackDeferredRoutes(): void
    {
        $record = $this->deferred ?? [];
        for ($count = count($record); $this->deferredTracked < $count; $this->deferredTracked++) {
            $entry = $record[$this->deferredTracked];
            if ($entry[0] !== 'defs') {
                continue;
            }
            foreach ($entry[1] as $definitions) {
                foreach ($definitions as $definition) {
                    $uri = $this->resolveSectionUri('/' . trim((string) $definition['uri'], '/'));
                    $this->trackDynamicRoute($uri, (array) $definition['methods']);
                }
            }
        }
    }

    /** Path => the methods of each route at it, kept up to date by every later registration. */
    protected function indexDeferredPaths(): void
    {
        $this->routePathIndex = [];
        foreach ($this->deferred ?? [] as $entry) {
            if ($entry[0] === 'defs') {
                $this->indexDefinedPaths($entry[1]);

                continue;
            }
            foreach ($entry[2] as $route) {
                $this->routePathIndex[$route->getPath()][] = $route->getMethods();
            }
        }
    }

    /** @param array<string, list<array<string, mixed>>> $routes */
    private function indexDefinedPaths(array $routes): void
    {
        foreach ($routes as $definitions) {
            foreach ($definitions as $definition) {
                $uri = $this->resolveSectionUri('/' . trim((string) $definition['uri'], '/'));
                $this->routePathIndex[$uri][] = self::definedVerbs((array) $definition['methods']);
            }
        }
    }

    protected static function deferringByDefault(): bool
    {
        return self::$deferTables ?? !is_debug() && !is_cli() && !( defined('FLUTE_WORKER') && FLUTE_WORKER );
    }
}
