<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Flute\Core\Router\Annotations\Middleware as MiddlewareAttribute;
use Flute\Core\Router\Annotations\Route as RouteAttribute;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;

/**
 * Loads routes declared via #[Route]/#[Middleware] attributes. Filesystem
 * discovery lives in {@see ControllerScanner}; this class extracts
 * serializable route definitions (cached), and registers them on the router.
 */
class AttributeRouteLoader
{
    private Router $router;

    private ControllerScanner $scanner;

    /**
     * @var array<string,bool> controller classes already registered this request
     */
    private array $registeredControllers = [];

    /**
     * @var array<string,array> per-class and per-method middleware memo
     */
    private array $middlewareCache = [];

    /**
     * @var array<string,?RouteAttribute> memoized class route chains
     */
    private array $classRouteCache = [];

    private RouteDefinitionBundle $bundle;

    /**
     * @param ?bool $bundled keep all definitions in one cache entry; null = outside debug mode
     */
    public function __construct(
        Router $router,
        ?ControllerScanner $scanner = null,
        private ?bool $bundled = null,
    ) {
        $this->router = $router;
        $this->scanner = $scanner ?? new ControllerScanner();
        $this->bundle = new RouteDefinitionBundle();
    }

    private function bundles(): bool
    {
        return $this->bundled ??= !is_debug();
    }

    /**
     * @param array $directories Directories to scan for controllers
     * @param string $namespace Base namespace for the controllers
     * @return int Number of routes registered
     */
    public function loadFromDirectories(array $directories, string $namespace): int
    {
        // Built when every directory existed: the key of the list as given, no stat needed.
        $trusted = $this->bundles() ? $this->bundle->trusted(self::directoriesBase($directories, $namespace)) : null;
        if ($trusted !== null) {
            return $this->registerRouteDefinitions($trusted);
        }

        $existingDirectories = $this->scanner->existingDirectories($directories);
        if ($existingDirectories === []) {
            return 0;
        }

        // The definitions follow a stat fingerprint of the controller tree in
        // every environment: adding or editing a #[Route] must take effect
        // without `cache:clear`. The walk is one stat per PHP controller file;
        // the reflection result behind it lives for a day outside debug mode.
        $scan = function () use ($existingDirectories, $namespace): array {
            $definitions = [];
            foreach ($this->scanner->scan($existingDirectories, $namespace) as $className) {
                $definitions = array_merge($definitions, $this->extractRouteDefinitions($className));
            }

            return $definitions;
        };

        try {
            if ($this->bundles()) {
                $newest = 0;
                $fingerprint = null;
                $print = function () use (&$fingerprint, &$newest, $existingDirectories): string {
                    return $fingerprint ??= $this->scanner->directoriesFingerprint($existingDirectories, $newest);
                };
                $routeDefinitions = $this->bundle->take(
                    self::directoriesBase($existingDirectories, $namespace),
                    static fn(mixed $stamp): bool => $stamp === $print(),
                    static function () use ($print, $scan, &$newest): array {
                        $stamp = $print();

                        return [$stamp, $scan(), (int) $newest];
                    },
                );
            } else {
                $routeDefinitions = DefinedRoutes::index(cache()->callback(
                    $this->buildDirectoriesCacheKey($existingDirectories, $namespace),
                    $scan,
                    30,
                ));
            }
        } catch (DirectoryNotFoundException $e) {
            if (function_exists('logs')) {
                logs('router')->warning('Attribute routes scan skipped (directory missing): ' . $e->getMessage());
            }

            return 0;
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs('router')->error('Attribute routes scan failed: ' . $e->getMessage(), ['exception' => $e]);
            }

            if (function_exists('is_debug') && is_debug()) {
                throw $e;
            }

            return 0;
        }

        return $this->registerRouteDefinitions($routeDefinitions);
    }

    /**
     * @param string $className Fully qualified class name
     * @return int Number of routes registered
     */
    public function loadFromClass(string $className): int
    {
        if (isset($this->registeredControllers[$className])) {
            return 0;
        }

        // Same policy as loadFromDirectories: an edited controller is picked up
        // without `cache:clear`. Debug mode keys by stat + sha1 of the class file
        // and its parents (two saves within a second must both be seen); outside
        // it the stat of those files is enough.
        try {
            if ($this->bundles()) {
                $routeDefinitions = $this->bundle->take(
                    'class:' . $className,
                    fn(mixed $stamp): bool => (
                        is_array($stamp)
                        && $stamp !== []
                        && $stamp === $this->scanner->statOf(array_keys($stamp))
                    ),
                    function () use ($className): array {
                        $files = $this->scanner->classFiles($className);
                        $newest = $files === [] ? 0 : max(array_map('intval', $files));

                        return [$files, $this->extractRouteDefinitions($className), $newest];
                    },
                );
            } else {
                $fingerprint = $this->buildClassFingerprint($className);
                $routeDefinitions = DefinedRoutes::index(cache()->callback(
                    'route_loader_class_defs_v1_' . md5($className . '_' . $fingerprint),
                    fn() => $this->extractRouteDefinitions($className),
                    30,
                ));
            }
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs('router')->error('Attribute route reflection failed: ' . $e->getMessage(), ['exception' => $e]);
            }

            if (function_exists('is_debug') && is_debug()) {
                throw $e;
            }

            return 0;
        }

        return $this->registerRouteDefinitions($routeDefinitions);
    }

    private static function directoriesBase(array $directories, string $namespace): string
    {
        return 'dir:' . md5(implode('|', $directories) . '_' . $namespace);
    }

    protected function buildClassFingerprint(string $className): string
    {
        return $this->scanner->classFingerprint($className);
    }

    /**
     * Definition-cache key for a directory scan. Carries the controller-tree
     * fingerprint, so a new or edited controller lands on a fresh key.
     *
     * @param list<string> $directories
     */
    protected function buildDirectoriesCacheKey(array $directories, string $namespace): string
    {
        $fingerprint = $this->scanner->directoriesFingerprint($directories);

        return 'route_loader_defs_v1_' . md5(implode('|', $directories) . '_' . $namespace . '_' . $fingerprint);
    }

    private function extractRouteDefinitions(string $className): array
    {
        if (!class_exists($className)) {
            return [];
        }

        $definitions = [];

        try {
            $reflectionClass = new ReflectionClass($className);

            $inheritedClassRoute = $this->buildClassRouteChain($reflectionClass);

            $classMiddleware = $this->getInheritedClassMiddleware($reflectionClass);

            $publicMethods = $reflectionClass->getMethods(ReflectionMethod::IS_PUBLIC);

            foreach ($publicMethods as $method) {
                if ($method->isStatic()) {
                    continue;
                }
                $routeAttributes = $method->getAttributes(RouteAttribute::class, ReflectionAttribute::IS_INSTANCEOF);
                if (empty($routeAttributes)) {
                    continue;
                }

                $methodMiddleware = $this->getMethodMiddleware($method);
                $combinedMiddleware = array_merge($classMiddleware, $methodMiddleware);

                foreach ($routeAttributes as $routeAttribute) {
                    $methodRoute = $routeAttribute->newInstance();

                    $finalRoute = $inheritedClassRoute
                        ? RouteAttribute::inherit($inheritedClassRoute, $methodRoute)
                        : $methodRoute;

                    $allMiddleware = array_merge($combinedMiddleware, $finalRoute->getMiddleware());

                    $definitions[] = [
                        'class' => $className,
                        'method' => $method->getName(),
                        'methods' => $finalRoute->getMethods(),
                        'uri' => $finalRoute->getUri(),
                        'name' => $finalRoute->getName(),
                        'middleware' => $allMiddleware,
                        'where' => $finalRoute->getWhere(),
                        'defaults' => $finalRoute->getDefaults(),
                        'withoutMiddleware' => $finalRoute->getWithoutMiddleware(),
                    ];
                }
            }

            return $definitions;
        } catch (ReflectionException $e) {
            return [];
        }
    }

    /** @param array<string, mixed> $index {@see DefinedRoutes::index()} */
    private function registerRouteDefinitions(array $index): int
    {
        $routes = [];
        $skipped = [];
        $routeCount = 0;

        foreach ((array) ( $index['routes'] ?? [] ) as $className => $definitions) {
            if (isset($this->registeredControllers[$className])) {
                $skipped[] = $className;

                continue;
            }

            $this->registeredControllers[$className] = true;
            $routes[$className] = $definitions;
            $routeCount += count($definitions);
        }

        $this->router->addDefinedRoutes($routes, $index, $skipped);

        return $routeCount;
    }

    private function getInheritedClassMiddleware(ReflectionClass $class): array
    {
        $className = $class->getName();

        if (isset($this->middlewareCache[$className])) {
            return $this->middlewareCache[$className];
        }

        $middleware = [];
        $parent = $class->getParentClass();

        if ($parent) {
            $middleware = $this->getInheritedClassMiddleware($parent);
        }

        $middlewareAttributes = $class->getAttributes(MiddlewareAttribute::class, ReflectionAttribute::IS_INSTANCEOF);

        foreach ($middlewareAttributes as $attribute) {
            $middlewareInstance = $attribute->newInstance();
            $middleware = array_merge($middleware, $middlewareInstance->getMiddleware());
        }

        $this->middlewareCache[$className] = $middleware;

        return $middleware;
    }

    private function getMethodMiddleware(ReflectionMethod $method): array
    {
        $methodKey = $method->getDeclaringClass()->getName() . '::' . $method->getName();

        if (isset($this->middlewareCache[$methodKey])) {
            return $this->middlewareCache[$methodKey];
        }

        $middleware = [];
        $middlewareAttributes = $method->getAttributes(MiddlewareAttribute::class, ReflectionAttribute::IS_INSTANCEOF);

        foreach ($middlewareAttributes as $attribute) {
            $middlewareInstance = $attribute->newInstance();
            $middleware = array_merge($middleware, $middlewareInstance->getMiddleware());
        }

        $this->middlewareCache[$methodKey] = $middleware;

        return $middleware;
    }

    /**
     * Recursively builds the final Route (prefix + name, etc.) for the class,
     * starting with the highest parent and descending to the current class.
     */
    private function buildClassRouteChain(ReflectionClass $class): ?RouteAttribute
    {
        $className = $class->getName();

        if (array_key_exists($className, $this->classRouteCache)) {
            return $this->classRouteCache[$className];
        }

        $parent = $class->getParentClass();
        $parentRoute = null;

        if ($parent !== false) {
            $parentRoute = $this->buildClassRouteChain($parent);
        }

        $routeAttributes = $class->getAttributes(RouteAttribute::class, ReflectionAttribute::IS_INSTANCEOF);

        $classRoute = null;
        if (!empty($routeAttributes)) {
            $classRoute = $routeAttributes[0]->newInstance();
        }

        $result = null;
        if ($parentRoute && $classRoute) {
            $result = RouteAttribute::inherit($parentRoute, $classRoute);
        } elseif ($parentRoute) {
            $result = $parentRoute;
        } else {
            $result = $classRoute;
        }

        return $this->classRouteCache[$className] = $result;
    }
}
