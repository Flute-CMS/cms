<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Contracts;

use Closure;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

interface MiddlewareInterface
{
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response;
}
