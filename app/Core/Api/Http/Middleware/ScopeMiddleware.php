<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Middleware;

use Closure;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces an API scope on a versioned REST route, e.g. `middleware: ['token', 'scope:users,read']`.
 *
 * Scopes are the sole gate for api/v1: a key lacking `<resource>:<access>` is refused even with broad permissions.
 * `write` implies `read`; a legacy key with no scopes reaches nothing.
 */
class ScopeMiddleware extends BaseMiddleware
{
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        $resource = isset($args[0]) ? trim((string) $args[0]) : '';
        $access = isset($args[1]) ? trim((string) $args[1]) : ScopeRegistry::READ;

        if ($resource === '') {
            return $this->deny('server_error', 'Scope middleware misconfigured: missing resource.', 500);
        }

        $actor = $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE);

        if (!$actor instanceof ApiActor) {
            return $this->deny('unauthorized', 'A valid API key is required.', 401);
        }

        $scopes = app(ScopeRegistry::class);

        if (!$scopes->satisfies($actor->scopes, $resource, $access)) {
            return $this->deny(
                'insufficient_scope',
                "This key is missing the required scope '{$resource}:{$access}'.",
                403,
                ['required' => $resource . ':' . $access],
            );
        }

        return $next($request);
    }

    /** @param array<string, mixed> $details */
    private function deny(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        return new JsonResponse(ApiResponse::error($code, $message, $status, $details)->toArray(), $status);
    }
}
