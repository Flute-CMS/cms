<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

class TokenMiddleware extends BaseMiddleware
{
    public function handle(
        FluteRequest $request,
        Closure $next,
        mixed ...$args,
    ): \Symfony\Component\HttpFoundation\Response {
        $token = $request->getAuthorizationBearerToken();
        $optional = isset($args[0]) && $args[0] === 'optional';

        if (!$token) {
            return $optional ? $next($request) : $this->deny('unauthorized', 'A valid API key is required.');
        }

        $findToken = $this->resolveApiKey($token);

        if (!$findToken) {
            // 401, not 400: the request is well-formed, the credential is not valid.
            return $this->deny('invalid_token', 'The supplied API key is unknown or revoked.');
        }

        // As a personal token answers for its account's block, a key answers for its owner's.
        $owner = $findToken->ownerId === null ? null : User::findByPK($findToken->ownerId);
        if ($owner instanceof User && $owner->isBlocked()) {
            return $this->deny('forbidden', 'The owner of this API key is blocked.', 403);
        }

        $this->touchApiKey($findToken);

        $request->attributes->set(ApiActor::REQUEST_ATTRIBUTE, $this->buildActor($findToken));

        if ($this->syntheticUserEnabled()) {
            $this->installSyntheticUser($findToken);
        }

        return $next($request);
    }

    /**
     * Refusals use the same `{data, meta, errors}` envelope as the rest of the API,
     * so a caller sees one error shape regardless of which layer rejected it.
     */
    protected function deny(string $code, string $message, int $status = 401): JsonResponse
    {
        return new JsonResponse(ApiResponse::error($code, $message, $status)->toArray(), $status);
    }

    protected function resolveApiKey(string $token): ?ApiKey
    {
        return ApiKey::findByPlainKey($token, true);
    }

    protected function touchApiKey(ApiKey $apiKey): void
    {
        $apiKey->updateLastUsed();
    }

    protected function buildActor(ApiKey $apiKey): ApiActor
    {
        return new ApiActor(
            keyId: $apiKey->id,
            permissions: array_values(array_map(
                static fn(Permission $permission): string => $permission->name,
                $apiKey->permissions,
            )),
            name: $apiKey->name,
            scopes: $apiKey->scopeList(),
            ownerId: $apiKey->ownerId,
        );
    }

    protected function syntheticUserEnabled(): bool
    {
        return (bool) config('app.api_synthetic_user', false);
    }

    /**
     * Legacy path: installs a synthetic
     * User(id=PHP_INT_MIN) as the current user, only when
     * app.api_synthetic_user is on; prefer the ApiActor request attribute.
     */
    protected function installSyntheticUser(ApiKey $apiKey): void
    {
        logs()->debug(
            'TokenMiddleware: deprecated synthetic API user (id=PHP_INT_MIN) installed; set app.api_synthetic_user=false and consume the api_actor request attribute instead.',
        );

        $apiUser = new User();
        $apiUser->name = 'API REQUEST';
        $apiUser->id = PHP_INT_MIN;

        $apiRole = new Role();
        $apiRole->name = 'API ROLE';
        $apiRole->priority = 50;

        foreach ($apiKey->permissions as $perm) {
            $apiRole->addPermission($perm);
        }

        $apiUser->addRole($apiRole);

        user()->setCurrentUser($apiUser);
    }
}
