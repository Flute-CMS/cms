<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns;

use Flute\Core\Router\Contracts\RouteInterface;
use Flute\Core\Router\DefinedRoutes;
use Flute\Core\Router\Route;
use Flute\Core\Router\SectionAddress;
use Flute\Core\Router\ViewController;
use LogicException;
use Symfony\Component\Routing\Route as SymfonyRoute;
use Symfony\Component\Routing\RouteCollection;

trait HandlesRouteRegistration
{
    use DefersRouteTables;
    use HandlesSectionAddresses;

    /**
     * The route tables as the worker's boot left them.
     *
     * @var array{tables: array<string, RouteCollection>, dynamic: array<string, array<int, string>>}|null
     */
    private ?array $bootRoutes = null;

    private bool $routesAddedSinceBoot = false;

    public function restoreBootRoutes(): void
    {
        $this->materializeRoutes();
        $this->currentRoute = null;
        $this->groupStack = [];
        $this->resolvedMiddlewareCache = [];
        $this->appliedRouteRegistrations = [];
        $this->followSectionAddresses();

        if ($this->bootRoutes !== null && !$this->routesAddedSinceBoot) {
            return;
        }

        $copy = static fn(RouteCollection $table): RouteCollection => clone $table;

        $this->bootRoutes ??= [
            'tables' => array_map($copy, [
                'routes' => $this->routes,
                'compilable' => $this->compilableRoutes,
                'dynamic' => $this->dynamicRoutes,
                'frontCompilable' => $this->frontCompilableRoutes,
                'adminCompilable' => $this->adminCompilableRoutes,
                'frontDynamic' => $this->frontDynamicRoutes,
                'adminDynamic' => $this->adminDynamicRoutes,
            ]),
            'dynamic' => $this->registeredDynamicRoutes,
        ];

        // Copies again: the request about to run writes into what it is given.
        $tables = array_map($copy, $this->bootRoutes['tables']);
        $this->routes = $tables['routes'];
        $this->compilableRoutes = $tables['compilable'];
        $this->dynamicRoutes = $tables['dynamic'];
        $this->frontCompilableRoutes = $tables['frontCompilable'];
        $this->adminCompilableRoutes = $tables['adminCompilable'];
        $this->frontDynamicRoutes = $tables['frontDynamic'];
        $this->adminDynamicRoutes = $tables['adminDynamic'];

        $this->registeredDynamicRoutes = $this->bootRoutes['dynamic'];
        $this->routePathIndex = null;
        $this->urlGenerator = null;
        $this->routesAddedSinceBoot = false;
    }

    public function addRoute(array|string $methods, string $uri, array|string|object $action): Route
    {
        $methods = (array) $methods;
        $written = '/' . trim($uri, '/');
        $uri = $this->resolveSectionUri($written);

        if ($this->deferred === null) {
            $this->routePathIndex = null;
        }
        $this->routesAddedSinceBoot = true;
        $this->trackDynamicRoute($uri, $methods);

        $isAdminRoute = str_starts_with($uri, '/admin') && ( $uri === '/admin' || str_starts_with($uri, '/admin/') );
        if (!empty($this->groupStack)) {
            $group = end($this->groupStack);
            $prefix = '/' . trim((string) ( $group['prefix'] ?? '' ), '/');
            if ($prefix === '/admin' || str_starts_with($prefix, '/admin/')) {
                $isAdminRoute = true;
            }
        }

        $groupPrefix = empty($this->groupStack) ? '' : (string) ( end($this->groupStack)['prefix'] ?? '' );

        $routeName = 'route_' . md5(trim($groupPrefix, '/') . $uri . implode(',', $methods));

        $route = new Route($methods, $uri, $action);

        if (!empty($this->groupStack)) {
            $route->setGroupAttributes(end($this->groupStack));
        }

        $route->name($routeName);
        $route->setIsAdmin($isAdminRoute);

        $symfonyRoute = $route->getSymfonyRoute();
        if ($written !== $uri) {
            $symfonyRoute->setOption(SectionAddress::OPTION, $written);
        }
        $isCompilable = is_string($action) || is_array($action);
        $listed = $isCompilable ? $symfonyRoute : self::listedDynamic($symfonyRoute);
        $this->place(fn() => $this->putRoute($routeName, $symfonyRoute, $listed, $isCompilable, $isAdminRoute), [
            $routeName => $listed,
        ]);

        $registeredName = $routeName;

        $route->setAfterModifyCallback(function (Route $modifiedRoute) use (&$registeredName, &$listed) {
            $this->fingerprint = null;
            $currentName = $modifiedRoute->getName();

            if (
                ( !$currentName || $currentName === $registeredName )
                && $listed !== $modifiedRoute->getSymfonyRoute()
            ) {
                self::syncListed($listed, $modifiedRoute->getSymfonyRoute());
            }

            if ($currentName && $currentName !== $registeredName) {
                $previous = $registeredName;
                $registeredName = $currentName;
                $symfonyRoute = $modifiedRoute->getSymfonyRoute();
                $action = $modifiedRoute->getAction();
                $isCompilable = is_string($action) || is_array($action);
                $isAdminRoute = $modifiedRoute->getIsAdmin();
                $listed = $isCompilable ? $symfonyRoute : self::listedDynamic($symfonyRoute);

                $this->place(
                    function () use ($previous, $currentName, $symfonyRoute, $listed, $isCompilable, $isAdminRoute) {
                        foreach ([
                            $this->routes,
                            $this->frontCompilableRoutes,
                            $this->adminCompilableRoutes,
                            $this->frontDynamicRoutes,
                            $this->adminDynamicRoutes,
                        ] as $collection) {
                            if ($collection->get($previous)) {
                                $collection->remove($previous);
                            }
                        }
                        $this->putRoute($currentName, $symfonyRoute, $listed, $isCompilable, $isAdminRoute);
                    },
                    [$currentName => $listed],
                    [$previous],
                );
            }
        });

        return $route;
    }

    private function putRoute(
        string $name,
        SymfonyRoute $route,
        SymfonyRoute $listed,
        bool $isCompilable,
        bool $isAdminRoute,
    ): void {
        $this->reportRouteNameCollision($name, $listed);
        $side = $isCompilable
            ? ( $isAdminRoute ? $this->adminCompilableRoutes : $this->frontCompilableRoutes )
            : ( $isAdminRoute ? $this->adminDynamicRoutes : $this->frontDynamicRoutes );
        $side->add($name, $route);
        $this->routes->add($name, $listed);
    }

    /** A closure route changed after it was placed (a default, a requirement) changes the copy the main table names too. */
    private static function syncListed(SymfonyRoute $listed, SymfonyRoute $route): void
    {
        $listed->setPath($route->getPath());
        $listed->setMethods($route->getMethods());
        $listed->setRequirements($route->getRequirements());
        $listed->setOptions($route->getOptions());
        $listed->setDefaults([...$route->getDefaults(), '_controller' => 'dynamic']);
    }

    /** The main table names a closure route without holding the closure. */
    private static function listedDynamic(SymfonyRoute $route): SymfonyRoute
    {
        $listed = clone $route;
        $defaults = $listed->getDefaults();
        $defaults['_controller'] = 'dynamic';
        $listed->setDefaults($defaults);

        return $listed;
    }

    /**
     * A #[Route] definition put straight into the tables, skipping the fluent route and its double naming.
     *
     * @param array{methods: list<string>|string, uri: string, method: string, name?: ?string, middleware?: array<mixed>,
     *     where?: array<string, string>, defaults?: array<string, mixed>, withoutMiddleware?: array<mixed>} $definition
     */
    public function addDefinedRoute(string $className, array $definition): void
    {
        if (!empty($this->groupStack)) {
            $route = $this->addRoute($definition['methods'], $definition['uri'], [$className, $definition['method']]);
            if (!empty($definition['name'])) {
                $route->name($definition['name']);
            }
            if (!empty($definition['middleware'])) {
                $route->middleware($definition['middleware']);
            }
            foreach ($definition['where'] ?? [] as $param => $pattern) {
                $route->where($param, $pattern);
            }
            foreach ($definition['defaults'] ?? [] as $param => $value) {
                $route->defaults($param, $value);
            }
            if (!empty($definition['withoutMiddleware'])) {
                $route->withoutMiddleware($definition['withoutMiddleware']);
            }

            return;
        }

        if ($this->deferred !== null) {
            $this->addDefinedRoutes([$className => [$definition]], DefinedRoutes::index([
                ['class' => $className] + $definition,
            ]));

            return;
        }

        [$name, $symfonyRoute, $isAdminRoute, $uri] = $this->definedRoute($className, $definition);

        $this->routePathIndex = null;
        $this->routesAddedSinceBoot = true;
        $this->trackDynamicRoute($uri, (array) $definition['methods']);

        $this->place(fn() => $this->putRoute($name, $symfonyRoute, $symfonyRoute, true, $isAdminRoute), [
            $name => $symfonyRoute,
        ]);
    }

    /**
     * @param array<string, mixed> $definition
     * @return array{0: string, 1: SymfonyRoute, 2: bool, 3: string} name, route, admin side, path
     */
    private function definedRoute(string $className, array $definition): array
    {
        $written = '/' . trim((string) $definition['uri'], '/');
        $uri = $this->resolveSectionUri($written);
        $name = DefinedRoutes::name($uri, $definition);

        $defaults = ['_controller' => [$className, $definition['method']], '_route' => $name];
        if (!empty($definition['middleware'])) {
            $defaults['_middleware'] = array_merge([], (array) $definition['middleware']);
        }
        foreach ($definition['defaults'] ?? [] as $param => $value) {
            $defaults[$param] = $value;
        }
        if (!empty($definition['withoutMiddleware'])) {
            $defaults['_excluded_middleware'] = (array) $definition['withoutMiddleware'];
        }

        $symfonyRoute = new SymfonyRoute(
            $uri,
            $defaults,
            $definition['where'] ?? [],
            [],
            '',
            [],
            self::definedVerbs((array) $definition['methods']),
        );
        if ($written !== $uri) {
            $symfonyRoute->setOption(SectionAddress::OPTION, $written);
        }

        return [$name, $symfonyRoute, $uri === '/admin' || str_starts_with($uri, '/admin/'), $uri];
    }

    /**
     * @param array<array-key, mixed> $methods
     * @return list<string>
     */
    private static function definedVerbs(array $methods): array
    {
        $verbs = array_values(array_map('strtoupper', $methods));
        if (in_array('GET', $verbs, true) && !in_array('HEAD', $verbs, true)) {
            $verbs[] = 'HEAD';
        }

        return $verbs;
    }

    public function get(string $uri, array|string|object $action): RouteInterface
    {
        return $this->addRoute('GET', $uri, $action);
    }

    public function post(string $uri, array|string|object $action): RouteInterface
    {
        return $this->addRoute('POST', $uri, $action);
    }

    public function put(string $uri, array|string|object $action): RouteInterface
    {
        return $this->addRoute('PUT', $uri, $action);
    }

    public function delete(string $uri, array|string|object $action): RouteInterface
    {
        return $this->addRoute('DELETE', $uri, $action);
    }

    public function any(string $uri, array|string|object $action): RouteInterface
    {
        $methods = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'OPTIONS'];

        return $this->addRoute($methods, $uri, $action);
    }

    public function match(array $methods, string $uri, array|string|object $action): RouteInterface
    {
        return $this->addRoute($methods, $uri, $action);
    }

    public function view(string $path, string $view, array $options = []): Route
    {
        return $this
            ->addRoute('GET', $path, [ViewController::class, 'show'])
            ->defaults('view', $view)
            ->defaults('viewData', $options);
    }

    public function redirect(string $path, string $destination, int $status = 302): Route
    {
        return $this->addRoute('GET', $path, static fn() => redirect($destination, $status));
    }

    /**
     * `RouteCollection::add()` silently overwrites, so the loser becomes
     * unreachable by name. Re-registering the very same target is a harmless
     * repeat; anything else is a bug — throw in debug, log in production.
     */
    protected function reportRouteNameCollision(string $name, SymfonyRoute $incoming): void
    {
        $existing = $this->routes->get($name);

        if ($existing === null) {
            return;
        }

        if (
            $existing->getPath() === $incoming->getPath()
            && $existing->getMethods() === $incoming->getMethods()
            && $existing->getDefault('_controller') === $incoming->getDefault('_controller')
        ) {
            return;
        }

        $message = sprintf(
            "Route name collision: '%s' is already registered for %s [%s]; re-registering it for %s [%s] makes the "
            . 'first route unreachable by that name.',
            $name,
            $existing->getPath(),
            implode('|', $existing->getMethods()),
            $incoming->getPath(),
            implode('|', $incoming->getMethods()),
        );

        if (is_debug()) {
            throw new LogicException($message);
        }

        logs('router')->error($message);
    }

    protected function trackDynamicRoute(string $uri, array|string $methods): void
    {
        if ($this->recordingRouteRegistration !== null) {
            $this->recordingRouteRegistration[] = fn() => $this->trackDynamicRoute($uri, $methods);
        }

        $uri = '/' . trim($uri, '/');
        $methods = array_map('strtoupper', (array) $methods);

        if (!isset($this->registeredDynamicRoutes[$uri])) {
            $this->registeredDynamicRoutes[$uri] = [];
        }

        $this->registeredDynamicRoutes[$uri] = array_unique(array_merge(
            $this->registeredDynamicRoutes[$uri],
            $methods,
        ));
    }
}
