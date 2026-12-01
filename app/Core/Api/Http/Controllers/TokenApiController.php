<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Auth\UserProfilePresenter;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Http\Controllers\Concerns\HandlesApiAuth;
use Flute\Core\Modules\Auth\Services\Support\CurrentPasswordGuard;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

final class TokenApiController extends ApiController
{
    use HandlesApiAuth;

    #[Route(
        uri: '/api/v1/auth/me',
        methods: ['GET'],
        name: 'api.v1.auth.me',
        middleware: ['api.auth', 'throttle:ip,120,60'],
    )]
    public function me(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->requireAbility($request, TokenAbilities::PROFILE_READ);
            $user = $token->user;

            $includeBalance = $token->hasAbility(TokenAbilities::BALANCE_READ);

            return ApiResponse::ok([
                'user' => UserProfilePresenter::present($user, includeBalance: $includeBalance, includeEmail: true),
                'token' => [
                    'id' => $token->id,
                    'name' => $token->name,
                    'abilities' => $token->abilityList(),
                    'created_ip' => $token->createdIp,
                    'last_used_ip' => $token->lastUsedIp,
                    'last_used_at' => $token->lastUsedAt?->format(DATE_ATOM),
                    'expires_at' => $token->expiresAt?->format(DATE_ATOM),
                ],
            ]);
        });
    }

    #[Route(
        uri: '/api/v1/auth/logout',
        methods: ['POST'],
        name: 'api.v1.auth.logout',
        middleware: ['api.auth', 'throttle:ip,60,60'],
    )]
    public function logout(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->apiUserToken($request);
            $payload = $this->payload($request);
            $service = app(PersonalAccessTokenService::class);

            if (( $payload['all'] ?? false ) === true) {
                $token = $this->requireAbility($request, TokenAbilities::TOKENS_MANAGE);
                $revoked = $service->revokeAll($token->user);

                return ApiResponse::ok(['revoked' => $revoked, 'scope' => 'all']);
            }

            $service->revoke($token->user, $token->id);

            return ApiResponse::ok(['revoked' => 1, 'scope' => 'current']);
        });
    }

    #[Route(
        uri: '/api/v1/auth/password',
        methods: ['POST'],
        name: 'api.v1.auth.password',
        middleware: ['api.auth', 'throttle:ip,10,60'],
    )]
    public function changePassword(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->requireAbility($request, TokenAbilities::TOKENS_MANAGE);
            $user = $token->user;
            $payload = $this->payload($request);

            $current = $this->stringField($payload, 'current_password');
            $new = $this->stringField($payload, 'new_password');

            $this->assertCurrentPassword($user, $current, CurrentPasswordGuard::tokenSource(), $request);

            $min = (int) config('auth.validation.password.min_length', 8);
            if (mb_strlen($new) < $min) {
                throw ApiException::validationFailed(['new_password' => ["Must be at least {$min} characters."]]);
            }

            $user->setPassword($new);
            auth()->claimCredentialChange($user, static fn() => $user->saveOrFail());

            $revoked = app(PersonalAccessTokenService::class)->revokeAll($user, $token->id);
            auth()->revokeSignIns($user, keepTokenId: $token->id);

            return ApiResponse::ok(['changed' => true, 'revoked_tokens' => $revoked]);
        });
    }

    #[Route(
        uri: '/api/v1/auth/tokens',
        methods: ['GET'],
        name: 'api.v1.auth.tokens.index',
        middleware: ['api.auth', 'throttle:ip,60,60'],
    )]
    public function tokens(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->requireAbility($request, TokenAbilities::TOKENS_MANAGE);

            return ApiResponse::ok(app(PersonalAccessTokenService::class)->listFor($token->user));
        });
    }

    #[Route(
        uri: '/api/v1/auth/tokens',
        methods: ['POST'],
        name: 'api.v1.auth.tokens.store',
        middleware: ['api.auth', 'throttle:ip,30,60'],
    )]
    public function createToken(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->requireAbility($request, TokenAbilities::TOKENS_MANAGE);
            $payload = $this->payload($request);

            // A child token may never out-scope its parent.
            $requested = TokenAbilities::sanitize($payload['abilities'] ?? null);
            $abilities = TokenAbilities::intersect($requested, $token->abilityList());

            // issue() re-sanitises, and sanitize([]) falls back to the defaults: a child stronger than its parent.
            if ($abilities === []) {
                throw ApiException::insufficientAbility(implode(', ', $requested));
            }

            // Nor outlive it: a short-lived (e.g. OAuth) parent must not mint a permanent child.
            $ttl = $token->expiresAt === null ? null : max(1, $token->expiresAt->getTimestamp() - time());

            $new = app(PersonalAccessTokenService::class)->issue(
                $token->user,
                $this->stringField($payload, 'name', required: false) ?: 'API token',
                $abilities,
                $ttl,
            );

            return ApiResponse::ok($new->toArray(), [], 201);
        });
    }

    #[Route(
        uri: '/api/v1/auth/tokens/{id}',
        methods: ['DELETE'],
        name: 'api.v1.auth.tokens.destroy',
        middleware: ['api.auth', 'throttle:ip,60,60'],
    )]
    public function revokeToken(FluteRequest $request, string $id): JsonResponse
    {
        return $this->respond(function () use ($request, $id) {
            $token = $this->requireAbility($request, TokenAbilities::TOKENS_MANAGE);

            $revoked = app(PersonalAccessTokenService::class)->revoke($token->user, (int) $id);

            if (!$revoked) {
                throw ApiException::notFound('token', $id);
            }

            return ApiResponse::ok(['deleted' => true, 'id' => (int) $id]);
        });
    }

    #[Route(
        uri: '/api/v1/auth/refresh',
        methods: ['POST'],
        name: 'api.v1.auth.refresh',
        middleware: ['api.auth', 'throttle:ip,30,60'],
    )]
    public function refresh(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->requireAbility($request, TokenAbilities::TOKENS_MANAGE);
            $payload = $this->payload($request);

            $ttl = isset($payload['ttl']) && is_numeric($payload['ttl']) ? (int) $payload['ttl'] : null;

            $new = app(PersonalAccessTokenService::class)->rotate($token, $ttl);

            return ApiResponse::ok($new->toArray(), [], 201);
        });
    }
}
