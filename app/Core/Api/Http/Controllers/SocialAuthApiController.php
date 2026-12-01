<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Auth\SocialLoginBridge;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Http\Controllers\Concerns\HandlesApiAuth;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Services\Support\CurrentPasswordGuard;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Social sign-in for API clients: a webview session exchange, or a native deep link with a one-time code.
 * The native flow is gated by the `api.auth.social_return_allowlist` config.
 */
final class SocialAuthApiController extends ApiController
{
    use HandlesApiAuth;

    #[Route(
        uri: '/api/v1/auth/social',
        methods: ['GET'],
        name: 'api.v1.auth.social',
        middleware: ['throttle:ip,60,60', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    public function social(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () {
            $this->assertEnabled();

            $providers = [];
            foreach (social()->getAllProviders(true) as $provider) {
                $entity = $provider['entity'] ?? null;
                if ($entity === null) {
                    continue;
                }

                $providers[] = [
                    'key' => $entity->key,
                    'icon' => $entity->icon ?? null,
                    'authorize_url' => url(route('auth.social', ['provider' => $entity->key]))->get(),
                ];
            }

            return ApiResponse::ok([
                'providers' => $providers,
                'flow' =>
                    'Open authorize_url in a webview and exchange the session at POST /api/v1/auth/session/exchange '
                        . '(X-CSRF-Token of the page; password when the account has one), '
                        . 'OR (native, if enabled) open /api/v1/auth/social/{provider}/start?redirect=<deep-link> and swap the '
                        . 'returned ?code=… at POST /api/v1/auth/social/exchange.',
                'native_enabled' => app(SocialLoginBridge::class)->enabled(),
            ]);
        });
    }

    #[Route(
        uri: '/api/v1/auth/social/{provider}/start',
        methods: ['GET'],
        name: 'api.v1.auth.social.start',
        middleware: ['throttle:ip,30,60', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    public function start(FluteRequest $request, string $provider): Response
    {
        $bridge = app(SocialLoginBridge::class);

        if (!config('api.auth.enabled', true) || !$bridge->enabled()) {
            return new Response('Native social login is not enabled.', 404);
        }

        $redirect = (string) $request->query->get('redirect', '');
        if (!$bridge->isAllowedReturn($redirect)) {
            return new Response('The redirect target is not on the allowlist.', 400);
        }

        if (!$this->providerExists($provider)) {
            return new Response('Unknown social provider.', 404);
        }

        // Remember the app's deep-link for the OAuth round-trip; the browser
        // carries the session cookie through provider → callback.
        $bridge->storeReturn($redirect);

        return new RedirectResponse(url(route('auth.social', ['provider' => $provider]))->get());
    }

    #[Route(
        uri: '/api/v1/auth/social/exchange',
        methods: ['POST'],
        name: 'api.v1.auth.social.exchange',
        middleware: ['throttle:ip,10,60', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    public function exchange(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();

            $bridge = app(SocialLoginBridge::class);
            if (!$bridge->enabled()) {
                throw ApiException::featureDisabled('Native social login is not enabled.');
            }

            $payload = $this->payload($request);
            $user = $bridge->exchangeCode($this->stringField($payload, 'code'));

            if (!$user instanceof User) {
                throw ApiException::unauthorized('The social login code is invalid or has expired.');
            }

            return $this->tokenResponse($request, $user, $payload);
        });
    }

    #[Route(
        uri: '/api/v1/auth/session/exchange',
        methods: ['POST'],
        name: 'api.v1.auth.session.exchange',
        middleware: ['auth', 'csrf', 'throttle:ip,20,60'],
    )]
    public function exchangeSession(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();

            $user = user()->getCurrentUser();
            if (!$user instanceof User || session()->get(GameLinkAccountController::SESSION_FROM_GAME) === true) {
                throw ApiException::unauthorized('Sign in on the site to exchange this session.');
            }

            $payload = $this->payload($request);
            if (is_string($user->password) && $user->password !== '') {
                $this->assertCurrentPassword(
                    $user,
                    $payload['password'] ?? null,
                    CurrentPasswordGuard::sessionSource(session()->getId()),
                    $request,
                );
            }

            $requested = TokenAbilities::sanitize($payload['abilities'] ?? null);
            $abilities = TokenAbilities::intersect($requested, TokenAbilities::defaults());
            if ($abilities === []) {
                throw ApiException::insufficientAbility(implode(', ', $requested));
            }

            $ceiling = max(1, (int) config('api.auth.session_token_ttl', 2_592_000));
            $ttl = is_numeric($payload['ttl'] ?? null) && (int) $payload['ttl'] > 0
                ? min((int) $payload['ttl'], $ceiling)
                : $ceiling;

            return $this->tokenResponse($request, $user, [...$payload, 'abilities' => $abilities, 'ttl' => $ttl]);
        });
    }

    private function providerExists(string $provider): bool
    {
        foreach (social()->getAllProviders(true) as $entry) {
            $entity = $entry['entity'] ?? null;
            if ($entity !== null && strcasecmp((string) $entity->key, $provider) === 0) {
                return true;
            }
        }

        return false;
    }
}
