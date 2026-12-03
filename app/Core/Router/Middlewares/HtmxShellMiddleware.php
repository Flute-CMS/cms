<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\Htmx\Response\HtmxClientRedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A boosted htmx navigation that crosses between the public site and the admin
 * (e.g. a site notification linking to /admin/…) would swap the admin fragment
 * into the site's #main. Answer with HX-Redirect so the browser does a full load
 * of the other shell. Same-shell navigation is untouched.
 */
class HtmxShellMiddleware extends BaseMiddleware
{
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        $htmx = $request->htmx();

        if (!$htmx->isBoosted() || $htmx->isPrefetch()) {
            return $next($request);
        }

        $from = (string) parse_url((string) $htmx->getCurrentUrl(), PHP_URL_PATH);

        if (self::isAdmin($request->getPathInfo()) === self::isAdmin($from)) {
            return $next($request);
        }

        return new HtmxClientRedirectResponse($request->getRequestUri());
    }

    private static function isAdmin(string $path): bool
    {
        return $path === '/admin' || str_starts_with($path, '/admin/');
    }
}
