<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Any-of permission guard: the user must hold ONE of the listed permissions; a safety net under the controller's check.
 *
 *
 * Wire by alias in {@see \Flute\Core\Router\Router::$middlewareAliases}:
 *
 *   `can.any:cap1,cap2,cap3`
 *
 * Each comma-separated parameter becomes a positional arg, so the middleware
 * receives them as `...$args`.
 *
 * The middleware does NOT replace `auth` — when the user is not logged in it
 * returns 401 so the response is consistent with {@see CanMiddleware}; when
 * the user is logged in but holds none of the listed caps it returns 403.
 */
class CanAnyMiddleware extends BaseMiddleware
{
    /**
     * @param mixed ...$args list of cap names (one per `:`-separated segment)
     */
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        $caps = array_values(array_filter(
            array_map(static fn(mixed $arg): string => is_string($arg) ? trim($arg) : '', $args),
            static fn(string $cap): bool => $cap !== '',
        ));

        if ($caps === []) {
            throw new InvalidArgumentException(
                'CanAnyMiddleware requires at least one permission name (e.g. can.any:foo,bar).',
            );
        }

        if (!user()->isLoggedIn()) {
            return $this->error()->unauthorized();
        }

        foreach ($caps as $cap) {
            if (user()->can($cap)) {
                return $next($request);
            }
        }

        return $this->error()->forbidden(__('def.access_denied'));
    }
}
