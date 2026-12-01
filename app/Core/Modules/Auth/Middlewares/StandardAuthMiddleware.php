<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

class StandardAuthMiddleware extends BaseMiddleware
{
    /**
     * Whether login/password auth is offered at all. Shared with the /wire auth
     * surfaces: hiding the form and 404-ing the page is not enough when the
     * POST /wire action stays callable.
     */
    public static function standardAuthAllowed(): bool
    {
        if (!config('app.auth_enabled', true)) {
            return false;
        }

        return !config('auth.only_social', false) || social()->isEmpty();
    }

    /**
     * @param FluteRequest $request The request instance
     * @param Closure $next The next middleware
     * @param mixed ...$args Additional arguments
     */
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (!self::standardAuthAllowed()) {
            return $this->error()->notFound();
        }

        if (config('auth.only_modal') && !$request->htmx()->isHtmxRequest()) {
            return $this->error()->notFound();
        }

        return $next($request);
    }
}
