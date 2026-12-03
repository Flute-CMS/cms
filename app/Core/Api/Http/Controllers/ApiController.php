<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Contracts\ResourceInterface;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Http\Middleware\AuthTokenMiddleware;
use Flute\Core\Api\Policy\ApiPolicy;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Exceptions\AccessChangedException;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Shared base for the REST controllers: handlers run inside respond(), so an ApiException becomes the envelope, never a stack trace.
 * Scope is checked here, not in a middleware, because the resource is a runtime path segment.
 */
abstract class ApiController extends BaseController
{
    protected function respond(callable $handler): JsonResponse
    {
        try {
            $result = $handler();

            if ($result instanceof ApiResponse) {
                return $this->emit($result);
            }

            return $this->emit(ApiResponse::ok($result));
        } catch (ApiException $e) {
            return $this->emit(ApiResponse::fromException($e));
        } catch (AccessChangedException) {
            return $this->emit(ApiResponse::fromException(ApiException::unauthorized(
                'The account\'s sign-ins were ended or its password changed; sign in again.',
            )));
        } catch (\Symfony\Component\HttpFoundation\Exception\BadRequestException $e) {
            // `?limit[]=1` where a scalar is read: the caller's mistake.
            return $this->emit(ApiResponse::fromException(ApiException::badRequest($e->getMessage())));
        } catch (\Throwable $e) {
            logs()->error('api.v1.unhandled', ['error' => $e->getMessage(), 'class' => $e::class]);

            return $this->emit(ApiResponse::error('server_error', 'Internal error.', 500));
        }
    }

    private function emit(ApiResponse $response): JsonResponse
    {
        return new JsonResponse($response->toArray(), $response->status);
    }

    protected function actor(FluteRequest $request): ApiActor
    {
        $actor = $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE);

        if (!$actor instanceof ApiActor) {
            throw ApiException::forbidden('api');
        }

        return $actor;
    }

    /**
     * Assert the calling key holds `<resource>:<access>`. `write` implies `read`.
     */
    protected function requireScope(FluteRequest $request, string $resource, string $access): void
    {
        $actor = $this->actor($request);

        if (!app(ScopeRegistry::class)->satisfies($actor->scopes, $resource, $access)) {
            throw ApiException::insufficientScope($resource . ':' . $access);
        }
    }

    /** @param array<string, mixed> $payload */
    protected function requireFieldAbilities(FluteRequest $request, ResourceInterface $resource, array $payload): void
    {
        $actor = $this->actor($request);
        $policy = app(ApiPolicy::class);

        foreach ($resource->fields() as $field) {
            if (array_key_exists($field->name, $payload) && !$policy->allows($actor, null, $field)) {
                throw ApiException::forbidden((string) $field->abilityName());
            }
        }
    }

    protected function apiUserToken(FluteRequest $request): PersonalAccessToken
    {
        $token = $request->attributes->get(AuthTokenMiddleware::REQUEST_ATTRIBUTE);

        if (!$token instanceof PersonalAccessToken) {
            throw ApiException::unauthorized();
        }

        return $token;
    }

    /**
     * Assert the calling token carries a given ability ('*' satisfies any),
     * returning it for chaining. Use in user-gated module endpoints.
     */
    protected function requireAbility(FluteRequest $request, string $ability): PersonalAccessToken
    {
        $token = $this->apiUserToken($request);

        if (!$token->hasAbility($ability)) {
            throw ApiException::insufficientAbility($ability);
        }

        return $token;
    }

    /**
     * Decode a JSON request body into an array (empty array when absent/invalid).
     *
     * @return array<string, mixed>
     */
    protected function payload(FluteRequest $request): array
    {
        $raw = $request->getContent();

        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
