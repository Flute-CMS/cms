<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns;

use Flute\Core\Router\Contracts\MiddlewareInterface;
use InvalidArgumentException;

trait HandlesMiddlewareResolution
{
    /**
     * Per-router cache of resolved middleware stacks. Instance-scoped on
     * purpose: a `static` cache here would leak resolved closures (bound to
     * an old container) across Router instances in long-running processes
     * and tests.
     * @var array<int|string,array>
     */
    private array $resolvedMiddlewareCache = [];

    public function aliasMiddleware(string $name, string $class): void
    {
        $this->middlewareAliases[$name] = $class;
    }

    public function middlewareGroup(string $name, array $middleware): void
    {
        $this->middlewareGroups[$name] = $middleware;
    }

    protected function gatherMiddleware(): array
    {
        $routeKey = $this->currentRoute?->getName() ?: spl_object_id($this->currentRoute);
        if (isset($this->resolvedMiddlewareCache[$routeKey])) {
            return $this->resolvedMiddlewareCache[$routeKey];
        }
        $middleware = array_merge($this->middlewareGroups['default'], $this->currentRoute->getMiddleware());

        $excluded = $this->currentRoute->getExcludedMiddleware();
        // A Game Link call comes from a game server, not a visitor: the closed-site page would read to the
        // plugin as an unsigned, broken answer (the plugin is told about maintenance in its sync instead).
        if ($this->middlewareListContains($this->currentRoute->getMiddleware(), 'link.sign')) {
            $excluded[] = 'maintenance';
        }
        if ($this->shouldApplyGlobalCsrf($middleware, $excluded)) {
            array_unshift($middleware, 'csrf');
        }

        $middleware = $this->filterExcluded($middleware, $excluded);

        $expandedMiddleware = [];
        foreach ($middleware as $m) {
            if (is_string($m) && isset($this->middlewareGroups[$m])) {
                $expandedMiddleware = array_merge($expandedMiddleware, $this->middlewareGroups[$m]);
            } else {
                $expandedMiddleware[] = $m;
            }
        }

        // Exclusions must also strip entries pulled in via group expansion
        // (e.g. withoutMiddleware('csrf') on a route using the 'web' group),
        // and identical duplicates (default group + explicit route entry)
        // must run once — a second 'throttle' would consume the rate limit
        // twice per request.
        $expandedMiddleware = $this->filterExcluded($expandedMiddleware, $excluded);
        $expandedMiddleware = $this->banCheckAfterTokens($this->dedupeMiddleware($expandedMiddleware));

        $resolvedMiddleware = [];
        foreach ($expandedMiddleware as $m) {
            if (is_string($m)) {
                if (str_contains($m, ':')) {
                    [$alias, $parameters] = explode(':', $m, 2);
                    $alias = trim($alias);
                    $parameters = array_values(array_filter(
                        array_map(static fn(string $parameter): string => trim($parameter), explode(',', $parameters)),
                        static fn(string $parameter): bool => $parameter !== '',
                    ));
                } else {
                    $alias = trim($m);
                    $parameters = [];
                }

                if ($alias === '') {
                    throw new InvalidArgumentException('Invalid middleware specified.');
                }

                if (isset($this->middlewareAliases[$alias])) {
                    $middlewareClass = $this->middlewareAliases[$alias];
                    $resolvedMiddleware[] = function ($request, $next) use ($middlewareClass, $parameters) {
                        $middleware = $this->container->get($middlewareClass);

                        if (!$middleware instanceof MiddlewareInterface) {
                            throw new InvalidArgumentException(
                                "Middleware {$middlewareClass} must implement MiddlewareInterface.",
                            );
                        }

                        return $middleware->handle($request, $next, ...$parameters);
                    };
                } else {
                    $middlewareClass = $alias;
                    $resolvedMiddleware[] = function ($request, $next) use ($middlewareClass) {
                        $middleware = $this->container->get($middlewareClass);

                        if (!$middleware instanceof MiddlewareInterface) {
                            throw new InvalidArgumentException(
                                "Middleware {$middlewareClass} must implement MiddlewareInterface.",
                            );
                        }

                        return $middleware->handle($request, $next);
                    };
                }
            } elseif (is_callable($m)) {
                $resolvedMiddleware[] = $m;
            } else {
                throw new InvalidArgumentException('Invalid middleware specified.');
            }
        }

        return $this->resolvedMiddlewareCache[$routeKey] = $resolvedMiddleware;
    }

    private function filterExcluded(array $middleware, array $excluded): array
    {
        if (empty($excluded)) {
            return $middleware;
        }

        return array_filter($middleware, static function ($m) use ($excluded): bool {
            if (!is_string($m)) {
                return true;
            }

            $alias = str_contains($m, ':') ? explode(':', $m, 2)[0] : $m;

            return !in_array($alias, $excluded, true) && !in_array($m, $excluded, true);
        });
    }

    /**
     * Drop exact string duplicates, keeping the first occurrence. Entries
     * with different parameters ('can:a' vs 'can:b') are distinct and all run.
     */
    private function dedupeMiddleware(array $middleware): array
    {
        $seen = [];
        $result = [];
        // A route's own `throttle:...` or `ban.check:...` replaces the bare default-group entry: two throttles
        // double-count and the outer one overwrites the route's headers; a bare ban check would refuse first.
        $parameterised = [];
        foreach ($middleware as $m) {
            if (is_string($m) && str_contains($m, ':')) {
                $parameterised[trim(explode(':', $m, 2)[0])] = true;
            }
        }

        foreach ($middleware as $m) {
            if (is_string($m)) {
                $key = trim($m);
                if (in_array($key, ['throttle', 'ban.check'], true) && isset($parameterised[$key])) {
                    continue;
                }
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
            }

            $result[] = $m;
        }

        return $result;
    }

    /**
     * A request authenticated by a token answers for its own account's block, not for its address: on a route that
     * resolves one, `ban.check` runs right after that middleware and reads who it authenticated.
     */
    private function banCheckAfterTokens(array $middleware): array
    {
        $alias = static fn(mixed $m): ?string => is_string($m) ? trim(explode(':', $m, 2)[0]) : null;
        $last = null;
        foreach ($middleware as $i => $m) {
            if (in_array($alias($m), ['token', 'api.auth'], true)) {
                $last = $i;
            }
        }

        if ($last === null) {
            return $middleware;
        }

        $checks = array_filter($middleware, static fn(mixed $m): bool => $alias($m) === 'ban.check');
        $ordered = [];
        foreach ($middleware as $i => $m) {
            if (!isset($checks[$i])) {
                $ordered[] = $m;
            }
            if ($i === $last) {
                array_push($ordered, ...array_values($checks));
            }
        }

        return $ordered;
    }

    private function shouldApplyGlobalCsrf(array $middleware, array $excluded): bool
    {
        if (!$this->routeAcceptsUnsafeMethods()) {
            return false;
        }

        if ($this->middlewareListContains($excluded, 'csrf')) {
            return false;
        }

        if ($this->middlewareListContains($middleware, 'csrf')) {
            return false;
        }

        if ($this->middlewareListContains($middleware, 'token')) {
            return false;
        }

        return !$this->routeIsStatelessApi($middleware);
    }

    /**
     * /api/v1 is stateless (bearer tokens, no cookie), so CSRF is exempt there; a route using `auth` keeps it.
     */
    private function routeIsStatelessApi(array $middleware): bool
    {
        if (!method_exists($this->currentRoute, 'getUri')) {
            return false;
        }

        $uri = ltrim((string) $this->currentRoute->getUri(), '/');

        $isApi = $uri === 'api/v1' || str_starts_with($uri, 'api/v1/');
        // The OAuth token endpoint is a server-to-server call (client secret /
        // PKCE, no cookie); /oauth/authorize keeps CSRF via its `auth` middleware.
        $isOauth = str_starts_with($uri, 'oauth/');

        if (!$isApi && !$isOauth) {
            return false;
        }

        return !$this->middlewareListContains($middleware, 'auth');
    }

    private function routeAcceptsUnsafeMethods(): bool
    {
        if (!method_exists($this->currentRoute, 'getMethods')) {
            return true;
        }

        $methods = $this->currentRoute->getMethods();

        if ($methods === []) {
            return true;
        }

        foreach ($methods as $method) {
            if (!in_array(strtoupper((string) $method), ['GET', 'HEAD', 'OPTIONS'], true)) {
                return true;
            }
        }

        return false;
    }

    private function middlewareListContains(array $middleware, string $needle): bool
    {
        foreach ($middleware as $item) {
            if (!is_string($item)) {
                continue;
            }

            $alias = str_contains($item, ':') ? explode(':', $item, 2)[0] : $item;
            if (trim($alias) === $needle || trim($item) === $needle) {
                return true;
            }

            if (
                isset($this->middlewareGroups[$item])
                && $this->middlewareListContains($this->middlewareGroups[$item], $needle)
            ) {
                return true;
            }
        }

        return false;
    }
}
