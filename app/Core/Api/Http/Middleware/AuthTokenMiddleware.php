<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Middleware;

use Closure;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a REST request as the owner of a personal-access token; `api.auth:optional` allows anonymous calls.
 *
 * Usage: `middleware: ['api.auth']`; abilities are checked in the controller.
 */
class AuthTokenMiddleware extends BaseMiddleware
{
    public const REQUEST_ATTRIBUTE = 'api_user_token';

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (!config('api.auth.enabled', true)) {
            return $this->deny('feature_disabled', 'The user API is disabled.', 404);
        }

        $optional = in_array('optional', $args, true);
        $plain = $request->getAuthorizationBearerToken();

        if (!$plain) {
            return $optional ? $next($request) : $this->deny('unauthorized', 'A bearer token is required.', 401);
        }

        $token = app(PersonalAccessTokenService::class)->resolve($plain);

        if (!$token instanceof PersonalAccessToken) {
            return $optional
                ? $next($request)
                : $this->deny('invalid_token', 'The bearer token is invalid or expired.', 401);
        }

        // The token answers for its own account's block: ban.check runs after this and passes it.
        if ($token->user->isBlocked()) {
            return $this->deny('forbidden', 'This account is blocked.', 403);
        }

        $token->updateLastUsed($request->getClientIp());

        $request->attributes->set(self::REQUEST_ATTRIBUTE, $token);
        user()->setCurrentUser($token->user);

        return $next($request);
    }

    /** @param array<string, mixed> $details */
    private function deny(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        return new JsonResponse(ApiResponse::error($code, $message, $status, $details)->toArray(), $status);
    }
}
