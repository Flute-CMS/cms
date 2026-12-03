<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Annotations;

use Attribute;
use Closure;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Route
{
    /**
     * @var string The route URI pattern
     */
    private string $uri;

    /**
     * @var array The HTTP methods this route responds to
     */
    private array $methods;

    /**
     * @var string|null The name of the route
     */
    private ?string $name;

    /**
     * @var array The middleware that should be applied to the route
     */
    private array $middleware;

    /**
     * @var array The route parameters constraints (regex patterns)
     */
    private array $where;

    /**
     * @var array Default values for route parameters
     */
    private array $defaults;

    /**
     * @var bool Whether this route is inherited from parent class
     */
    private bool $inherited;

    /**
     * @var array Middleware to exclude from the route (mirrors Route::withoutMiddleware())
     */
    private array $withoutMiddleware;

    /**
     * @var Closure|null Callback to be executed after route is modified
     */
    private ?Closure $afterModifyCallback = null;

    /**
     * @param string $uri The URI pattern for this route
     * @param array|string $methods HTTP methods this route responds to (GET, POST, etc.)
     * @param string|null $name Optional route name for URL generation
     * @param array|string|null $middleware Optional middleware to be applied
     * @param array $where Optional parameter constraints
     * @param array $defaults Optional default values for route parameters
     * @param bool $inherited Whether this route is inherited from parent class
     * @param array|string|null $withoutMiddleware Optional middleware to exclude
     */
    public function __construct(
        string $uri,
        array|string $methods = ['GET'],
        ?string $name = null,
        array|string|null $middleware = null,
        array $where = [],
        array $defaults = [],
        bool $inherited = false,
        array|string|null $withoutMiddleware = null,
    ) {
        $this->uri = $uri;
        $this->methods = is_string($methods) ? [$methods] : $methods;
        $this->name = $name;
        $this->middleware = is_string($middleware) ? [$middleware] : $middleware ?? [];
        $this->where = $where;
        $this->defaults = $defaults;
        $this->inherited = $inherited;
        $this->withoutMiddleware = is_string($withoutMiddleware) ? [$withoutMiddleware] : $withoutMiddleware ?? [];
    }

    public function setAfterModifyCallback(Closure $callback): self
    {
        $this->afterModifyCallback = $callback;

        return $this;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
        $this->executeAfterModifyCallback();

        return $this;
    }

    public function addMiddleware(array|string $middleware): self
    {
        $newMiddleware = is_string($middleware) ? [$middleware] : $middleware;
        $this->middleware = array_merge($this->middleware, $newMiddleware);
        $this->executeAfterModifyCallback();

        return $this;
    }

    public function where(string|array $parameter, ?string $pattern = null): self
    {
        if (is_array($parameter)) {
            $this->where = array_merge($this->where, $parameter);
        } else {
            $this->where[$parameter] = $pattern;
        }
        $this->executeAfterModifyCallback();

        return $this;
    }

    public function defaults(string $key, mixed $value): self
    {
        $this->defaults[$key] = $value;
        $this->executeAfterModifyCallback();

        return $this;
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    public function getMethods(): array
    {
        return $this->methods;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    public function getWhere(): array
    {
        return $this->where;
    }

    public function getDefaults(): array
    {
        return $this->defaults;
    }

    public function isInherited(): bool
    {
        return $this->inherited;
    }

    public function getWithoutMiddleware(): array
    {
        return $this->withoutMiddleware;
    }

    /**
     * @param Route $parent Parent route
     * @param Route $child Child route
     */
    public static function inherit(Route $parent, Route $child): Route
    {
        $uri = rtrim($parent->getUri(), '/') . '/' . ltrim($child->getUri(), '/');
        $uri = '/' . trim($uri, '/');

        $name = $parent->getName() . ( $child->getName() ?? '' );

        $middleware = array_merge($parent->getMiddleware(), $child->getMiddleware());

        $route = new self(
            $uri,
            $child->getMethods(),
            $name,
            $middleware,
            array_merge($parent->getWhere(), $child->getWhere()),
            array_merge($parent->getDefaults(), $child->getDefaults()),
            true,
            array_merge($parent->getWithoutMiddleware(), $child->getWithoutMiddleware()),
        );

        if ($child->afterModifyCallback !== null) {
            $route->setAfterModifyCallback($child->afterModifyCallback);
        }

        return $route;
    }

    protected function executeAfterModifyCallback(): void
    {
        if ($this->afterModifyCallback !== null) {
            call_user_func($this->afterModifyCallback, $this);
        }
    }
}
