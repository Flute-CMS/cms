<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\Htmx\Response\HtmxClientRedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class IsAuthenticatedMiddleware extends BaseMiddleware
{
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (!user()->isLoggedIn()) {
            if ($request->isOnlyHtmx()) {
                return new HtmxClientRedirectResponse(route('login'));
            }

            return $this->error()->unauthorized();
        }

        return $next($request); // @mago-expect mixed-return-statement
    }
}
