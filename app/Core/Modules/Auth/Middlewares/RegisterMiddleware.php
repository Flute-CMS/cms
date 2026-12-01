<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

class RegisterMiddleware extends BaseMiddleware
{
    /**
     * @param FluteRequest $request The request instance
     * @param Closure $next The next middleware
     * @param mixed ...$args Additional arguments
     */
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (config('auth.only_social')) {
            return $this->error()->notFound();
        }

        return $next($request);
    }
}
