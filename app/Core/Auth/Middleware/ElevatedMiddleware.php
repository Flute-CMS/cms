<?php

declare(strict_types = 1);

namespace Flute\Core\Auth\Middleware;

use Closure;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level sudo gate (`elevated` alias): 403 with `X-Elevation-Required: <password|2fa|none>`, which the client answers, then retries.
 *
 * `elevated` is strict. `elevated:moderation,<route parameter>` asks for the moderation class; the parameter names
 * the account acted on, and an action on one's own account stays strict.
 */
final class ElevatedMiddleware extends BaseMiddleware
{
    public function __construct(
        private ElevationService $elevation,
    ) {
    }

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        $class = ElevationClass::tryFrom((string) ( $args[0] ?? '' )) ?? ElevationClass::Strict;
        $account = is_string($args[1] ?? null) ? $request->attributes->get($args[1]) : null;

        if (
            !$this->elevation->isEnabled()
            || $this->elevation->passes($class, is_numeric($account) ? (int) $account : null)
        ) {
            return $next($request);
        }

        if ($request->isMethod('GET') && !$request->expectsJson() && !$request->isAjax()) {
            $door = is_admin_path() ? '/admin/reauth' : '/reauth';

            return new RedirectResponse($door . '?next=' . rawurlencode($request->getRequestUri()));
        }

        $response = new JsonResponse([
            'error' => __('auth.reauth.title'),
            'key' => 'elevation_required',
        ], Response::HTTP_FORBIDDEN);
        $response->headers->set('X-Elevation-Required', $this->elevation->method());

        return $response;
    }
}
