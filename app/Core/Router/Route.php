<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Closure;
use DI\Container;
use Exception;
use Flute\Core\Router\Contracts\RouteInterface;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class Route implements RouteInterface
{
    protected array $methods;

    protected string $uri;

    protected mixed $action;

    protected array $parameters = [];

    protected array $middleware = [];

    protected array $groupAttributes = [];

    protected ?string $name = null;

    protected array $requirements = [];

    protected array $defaults = [];

    protected \Symfony\Component\Routing\Route $symfonyRoute;

    protected ?Closure $afterModifyCallback = null;

    protected bool $isAdmin = false;

    public function __construct(array $methods, string $uri, mixed $action)
    {
        $normalizedMethods = array_map('strtoupper', $methods);
        if (in_array('GET', $normalizedMethods, true) && !in_array('HEAD', $normalizedMethods, true)) {
            $normalizedMethods[] = 'HEAD';
        }

        $this->methods = $normalizedMethods;
        $this->uri = $uri;
        $this->action = $action;

        $this->symfonyRoute = new \Symfony\Component\Routing\Route(
            $this->uri,
            ['_controller' => $this->action],
            $this->requirements,
            [],
            '',
            [],
            $this->methods,
        );
    }

    public function run(FluteRequest $request, array $parameters, Container $container): Response
    {
        $action = $this->action;

        if ($action instanceof Closure) {
            return $this->normalizeControllerResponse($container->call($action, $parameters), $request);
        }

        if (is_string($action)) {
            if (!str_contains($action, '@') && is_callable($action)) {
                return $this->normalizeControllerResponse($container->call($action, $parameters), $request);
            }

            // An invokable controller given by its class name: `->match([...], '/metrics', MetricsController::class)`.
            $action = !str_contains($action, '@') && method_exists($action, '__invoke')
                ? [$action, '__invoke']
                : explode('@', $action, 2);
        }

        if (is_array($action)) {
            if (!isset($action[0], $action[1]) || !is_string($action[1])) {
                throw new InvalidArgumentException('Invalid route action');
            }

            [$controller, $method] = $action;

            if (is_object($controller)) {
                $controllerInstance = $controller;
            } elseif (is_string($controller)) {
                if (!class_exists($controller) && !$container->has($controller)) {
                    throw new Exception("Controller {$controller} not found.");
                }

                $controllerInstance = $container->get($controller);
            } else {
                throw new InvalidArgumentException('Invalid route action');
            }

            if (method_exists($controllerInstance, $method)) {
                $response = $container->call([$controllerInstance, $method], $parameters);

                return $this->normalizeControllerResponse($response, $request);
            }

            throw new Exception("Method {$method} not found in controller " . $controllerInstance::class);
        }

        if (is_object($action) && method_exists($action, '__invoke')) {
            return $this->normalizeControllerResponse($container->call([$action, '__invoke'], $parameters), $request);
        }

        throw new Exception('Invalid route action');
    }

    public function setAfterModifyCallback(Closure $callback): self
    {
        $this->afterModifyCallback = $callback;

        return $this;
    }

    public function middleware(array|string|null $middleware): self
    {
        if (is_null($middleware)) {
            return $this;
        }

        $this->middleware = array_merge($this->middleware, (array) $middleware);

        $defaults = $this->symfonyRoute->getDefaults();
        $defaults['_middleware'] = $this->middleware;
        $this->symfonyRoute->setDefaults($defaults);

        $this->executeAfterModifyCallback();

        return $this;
    }

    public function name(string $name): self
    {
        $this->name = $name;

        $defaults = $this->symfonyRoute->getDefaults();
        $defaults['_route'] = $name;

        $this->symfonyRoute->setDefaults($defaults);

        $this->executeAfterModifyCallback();

        return $this;
    }

    public function where(string|array $parameter, ?string $pattern = null): self
    {
        if (is_array($parameter)) {
            $this->requirements = array_merge($this->requirements, $parameter);
        } else {
            $this->requirements[$parameter] = $pattern;
        }

        $this->symfonyRoute->setRequirements($this->requirements);

        $this->executeAfterModifyCallback();

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    public function getMethods(): array
    {
        return $this->methods;
    }

    public function setParameters(array $parameters): void
    {
        $this->parameters = $parameters;
    }

    public function getMiddleware(): array
    {
        $middleware = $this->middleware;

        if (isset($this->groupAttributes['middleware'])) {
            $groupMiddleware = (array) $this->groupAttributes['middleware'];
            $middleware = array_merge($groupMiddleware, $middleware);
        }

        $unique = [];
        $seen = [];

        foreach ($middleware as $item) {
            if (is_string($item)) {
                if (isset($seen[$item])) {
                    continue;
                }

                $seen[$item] = true;
            }

            $unique[] = $item;
        }

        return $unique;
    }

    public function getExcludedMiddleware(): array
    {
        return $this->groupAttributes['excluded_middleware'] ?? [];
    }

    public function getRequirements(): array
    {
        return $this->requirements;
    }

    public function getAction(): mixed
    {
        return $this->action;
    }

    public function setGroupAttributes(array $attributes): void
    {
        $this->groupAttributes = $attributes;

        if (isset($attributes['prefix'])) {
            $prefix = trim($attributes['prefix'], '/');
            if (!empty($prefix)) {
                $this->uri = '/' . trim($prefix, '/') . '/' . trim(ltrim($this->uri, '/'), '/');
                $this->symfonyRoute->setPath($this->uri);
            }
        }

        if (isset($attributes['middleware'])) {
            $this->middleware($attributes['middleware']);
        }

        $this->executeAfterModifyCallback();
    }

    public function defaults(string $key, mixed $value): self
    {
        $this->defaults[$key] = $value;

        $currentDefaults = $this->symfonyRoute->getDefaults();
        $currentDefaults[$key] = $value;
        $this->symfonyRoute->setDefaults($currentDefaults);

        $this->executeAfterModifyCallback();

        return $this;
    }

    public function getDefaults(): array
    {
        return $this->defaults;
    }

    public function getSymfonyRoute(): \Symfony\Component\Routing\Route
    {
        return $this->symfonyRoute;
    }

    public function setSymfonyRoute(\Symfony\Component\Routing\Route $symfonyRoute): void
    {
        $this->symfonyRoute = $symfonyRoute;
        $this->methods = $symfonyRoute->getMethods();
        $this->uri = $symfonyRoute->getPath();
        // The route a request matched is rebuilt from the Symfony one: its own defaults (a route flag such as
        // WriteGuard::ACTION_ROUTE) live only there.
        $this->defaults = array_diff_key($symfonyRoute->getDefaults(), array_flip([
            '_controller',
            '_route',
            '_middleware',
            '_excluded_middleware',
        ]));
    }

    /**
     * @param array|string $middleware Middleware to exclude
     */
    public function withoutMiddleware(array|string $middleware): self
    {
        $excludedMiddleware = $this->getExcludedMiddleware();
        $newExcluded = is_array($middleware) ? $middleware : [$middleware];

        $this->groupAttributes['excluded_middleware'] = array_merge($excludedMiddleware, $newExcluded);

        // Mirror into the Symfony defaults: dispatch rebuilds the Route from them, so exclusions would be lost.
        $defaults = $this->symfonyRoute->getDefaults();
        $defaults['_excluded_middleware'] = $this->groupAttributes['excluded_middleware'];
        $this->symfonyRoute->setDefaults($defaults);

        $this->executeAfterModifyCallback();

        return $this;
    }

    public function setIsAdmin(bool $isAdmin): self
    {
        $this->isAdmin = $isAdmin;

        return $this;
    }

    public function getIsAdmin(): bool
    {
        return $this->isAdmin;
    }

    protected function executeAfterModifyCallback(): void
    {
        if ($this->afterModifyCallback !== null) {
            call_user_func($this->afterModifyCallback, $this);
        }
    }

    private function normalizeControllerResponse(mixed $response, FluteRequest $request): Response
    {
        if ($response instanceof View) {
            try {
                $content = $response->render();

                return new Response($request->getMethod() === 'HEAD' ? '' : $content, 200, [
                    'Content-Type' => 'text/html; charset=UTF-8',
                ]);
            } catch (Throwable $e) {
                $root = $e;
                while ($root->getPrevious() !== null) {
                    $root = $root->getPrevious();
                }

                if ($root !== $e) {
                    throw $root;
                }

                throw $e;
            }
        }

        if (is_string($response)) {
            return new Response($request->getMethod() === 'HEAD' ? '' : $response);
        }

        if ($response instanceof Response) {
            return $response;
        }

        throw new InvalidArgumentException('Controller action must return a response or string.');
    }
}
