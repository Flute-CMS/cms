<?php

declare(strict_types = 1);

namespace Flute\Core\Router\ActiveRouter;

use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\FluteStr;
use Illuminate\Support\Str;

class ActiveRouter
{
    protected string $activeClass = 'active';

    public function __construct(
        protected FluteRequest $request,
        protected RouterInterface $router,
    ) {
    }

    public function isActive(string|array $routes): bool
    {
        $routes = is_array($routes) ? $routes : func_get_args();

        [$routes, $ignoredRoutes] = $this->parseIgnoredRoutes($routes);

        if ($this->isPath($routes) || $this->isFullPath($routes) || $this->isRoute($routes)) {
            return !(
                count($ignoredRoutes)
                && (
                    $this->isPath($ignoredRoutes)
                    || $this->isFullPath($ignoredRoutes)
                    || $this->isRoute($ignoredRoutes)
                )
            );
        }

        return false;
    }

    public function getRouter(): RouterInterface
    {
        return $this->router;
    }

    public function active(string|array $routes, ?string $class = null, ?string $fallbackClass = null): ?string
    {
        if ($this->isActive((array) $routes)) {
            return $this->getActiveClass($class);
        }

        return $fallbackClass ?: null;
    }

    /**
     * @return array{0: string, 1: ?string}|null
     */
    public function currentCallback(): ?array
    {
        $action = $this->router->getCurrentRoute()?->getAction();

        if (is_string($action)) {
            $action = Str::parseCallback($action);
        }

        if (!is_array($action) || !isset($action[0]) || !is_string($action[0])) {
            return null;
        }

        return [$action[0], isset($action[1]) && is_string($action[1]) ? $action[1] : null];
    }

    public function isPath(string|array $routes): bool
    {
        $routes = is_array($routes) ? $routes : func_get_args();

        return in_array($this->request->getPathInfo(), $routes);
    }

    public function isFullPath(string|array $routes): bool
    {
        $routes = is_array($routes) ? $routes : func_get_args();

        return in_array($this->request->getUri(), $routes);
    }

    public function isRoute(string|array $routes): bool
    {
        $currentRoute = $this->router->getCurrentRoute();

        if (!$currentRoute) {
            return false;
        }

        $currentRouteName = $currentRoute->getName();

        if (!$currentRouteName) {
            return false;
        }

        $routes = is_array($routes) ? $routes : func_get_args();

        return in_array($currentRouteName, $routes);
    }

    protected function getActiveClass(?string $class = null): string
    {
        return $class ?: $this->activeClass;
    }

    /**
     * @return array{0: array, 1: list<string>}
     */
    private function parseIgnoredRoutes(array $routes): array
    {
        $ignoredRoutes = [];

        foreach ($routes as $index => $route) {
            if (FluteStr::startsWith($route, 'not:')) {
                $ignoredRoute = substr($route, 4);

                unset($routes[$index]);

                $ignoredRoutes[] = $ignoredRoute;
            }
        }

        return [$routes, $ignoredRoutes];
    }
}
