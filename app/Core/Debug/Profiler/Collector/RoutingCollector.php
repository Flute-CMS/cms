<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Router\Contracts\RouterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route as SymfonyRoute;

/**
 * Routing panel: the route matched for this request, plus every registered route.
 */
final class RoutingCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $router = function_exists('app') ? app(RouterInterface::class) : null;

        if (!$router instanceof RouterInterface) {
            $this->setData(['available' => false, 'matched' => [], 'routes' => [], 'count' => 0]);

            return;
        }

        try {
            $current = $router->getCurrentRoute();
            $collection = $router->getRoutes();

            $matchedName = (string) ( $current?->getName() ?? '' );

            // The Route wrapper built during dispatch keeps its path and methods only on the wrapped route, so read those from it.
            $symfonyMatched = $current !== null && method_exists($current, 'getSymfonyRoute')
                ? $current->getSymfonyRoute()
                : ( $matchedName !== '' ? $collection->get($matchedName) : null );

            $matched = [
                'name' => $matchedName,
                'controller' => $this->controllerName($current?->getAction()),
                'methods' => $symfonyMatched ? array_map('strval', $symfonyMatched->getMethods()) : [],
                'path' => (string) ( $symfonyMatched?->getPath() ?? '' ),
                'params' => $this->matchedParams($request, $symfonyMatched),
            ];

            $routes = [];
            foreach ($collection->all() as $name => $route) {
                $methods = $route->getMethods();
                $routes[] = [
                    'name' => (string) $name,
                    'path' => $route->getPath(),
                    'methods' => $methods === [] ? 'ANY' : implode('|', $methods),
                    'controller' => $this->controllerName($route->getDefault('_controller')),
                ];
            }
            usort($routes, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));

            $this->setData([
                'available' => true,
                'matched' => $matched,
                'routes' => $routes,
                'count' => count($routes),
            ]);
        } catch (\Throwable) {
            $this->setData(['available' => false, 'matched' => [], 'routes' => [], 'count' => 0]);
        }
    }

    public function getName(): string
    {
        return 'routing';
    }

    /**
     * No value next to the sidebar entry.
     */
    public function getToolbarSegment(): ?string
    {
        return null;
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<circle cx="6" cy="19" r="2"></circle><circle cx="18" cy="5" r="2"></circle>'
            . '<path d="M12 19h4.5a3.5 3.5 0 0 0 0 -7h-8a3.5 3.5 0 0 1 0 -7h3.5"></path></svg>'
        );
    }

    /**
     * Placeholder values bound to the matched route for this request. Read from
     * the request attributes for exactly the route's own path variables, so
     * framework internals don't leak in.
     *
     * @return array<string,string>
     */
    private function matchedParams(Request $request, ?SymfonyRoute $route): array
    {
        if ($route === null) {
            return [];
        }

        $out = [];
        try {
            foreach ($route->compile()->getPathVariables() as $var) {
                if ($request->attributes->has($var)) {
                    $v = $request->attributes->get($var);
                    $out[$var] = is_scalar($v) || $v === null
                        ? (string) $v
                        : (string) ( json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '' );
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * Normalise a route action (string / [class, method] / Closure / the literal
     * "dynamic" marker) into a readable controller string. Mirrors the logic in
     * {@see RequestCollector}.
     */
    private function controllerName(mixed $action): string
    {
        return match (true) {
            is_string($action) => $action,
            is_array($action) => implode('::', array_map(static fn($p) => is_object($p)
                ? $p::class
                : (string) $p, $action)),
            $action instanceof \Closure => 'Closure',
            is_object($action) => $action::class,
            default => '',
        };
    }
}
