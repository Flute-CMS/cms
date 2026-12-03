<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class CanMiddleware extends BaseMiddleware
{
    /**
     * @param mixed ...$args
     */
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        // `can:a,b` requires all listed permissions, so each one is checked.
        $permissions = array_values(array_filter(
            array_map(static fn(mixed $arg): string => is_string($arg) ? trim($arg) : '', $args),
            static fn(string $permission): bool => $permission !== '',
        ));

        if ($permissions === []) {
            throw new InvalidArgumentException('Permission parameter is required.');
        }

        if (!user()->isLoggedIn()) {
            return $this->error()->unauthorized();
        }

        foreach ($permissions as $permission) {
            if (!user()->can($permission)) {
                // A logged-in account walking admin surface it cannot enter is the one signal
                // the success-only audit never records.
                logs('security')->warning('Access denied', [
                    'user' => user()->getCurrentUser()?->id,
                    'permission' => $permission,
                    'path' => (string) $request->getPathInfo(),
                ]);

                return $this->error()->forbidden(__('def.access_denied'));
            }
        }

        return $next($request);
    }
}
