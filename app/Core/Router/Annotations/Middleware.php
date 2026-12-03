<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Annotations;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Middleware
{
    /**
     * @var array The middleware to apply
     */
    private array $middleware;

    /**
     * @param array|string $middleware Middleware to apply to the route or controller
     */
    public function __construct(array|string $middleware)
    {
        $this->middleware = is_string($middleware) ? [$middleware] : $middleware;
    }

    public function getMiddleware(): array
    {
        return $this->middleware;
    }
}
