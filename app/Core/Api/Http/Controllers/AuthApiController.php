<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Auth\AuthChallenge;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Auth\UserProfilePresenter;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Http\Controllers\Concerns\HandlesApiAuth;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Repositories\UserRepository;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Legal\Consents;
use Flute\Core\Modules\Auth\Events\LoginValidatingEvent;
use Flute\Core\Modules\Auth\Events\RegisterValidatingEvent;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * User-facing REST auth: login mints a personal access token; credential checks delegate to AuthenticationService.
 * Throttling and the verified/2FA gates are the web login's, so the API adds no weaker path.
 */
final class AuthApiController extends ApiController
{
    use HandlesApiAuth;

    #[Route(
        uri: '/api/v1/auth',
        methods: ['GET'],
        name: 'api.v1.auth.index',
        middleware: ['throttle:ip,60,60', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    public function index(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () {
            $this->assertEnabled();

            return ApiResponse::ok([
                'enabled' => true,
                'allow_register' => (bool) config('api.auth.allow_register', true),
                'token_prefix' => (string) config('api.auth.token_prefix', 'flute_pat_'),
                'abilities' => TokenAbilities::catalogue(),
                'two_factor_enabled' => (bool) config('auth.two_factor.enabled', false),
                'email_verification' => (bool) config('auth.registration.confirm_email', false),
                // Non-empty: `register` must carry `legal_consent: true` for these documents.
                'consent_documents' => app(Consents::class)->required(),
                'endpoints' => [
                    'login' => 'POST /api/v1/auth/login',
                    'two_factor' => 'POST /api/v1/auth/two-factor',
                    'register' => 'POST /api/v1/auth/register',
                    'verify' => 'POST /api/v1/auth/verify',
                    'verify.resend' => 'POST /api/v1/auth/verify/resend',
                    'me' => 'GET /api/v1/auth/me',
                    'logout' => 'POST /api/v1/auth/logout',
                    'refresh' => 'POST /api/v1/auth/refresh',
                    'change_password' => 'POST /api/v1/auth/password',
                    'social' => 'GET /api/v1/auth/social',
                    'social.start' => 'GET /api/v1/auth/social/{provider}/start?redirect=<deep-link>',
                    'social.exchange' => 'POST /api/v1/auth/social/exchange',
                    'session.exchange' => 'POST /api/v1/auth/session/exchange',
                    'tokens.index' => 'GET /api/v1/auth/tokens',
                    'tokens.store' => 'POST /api/v1/auth/tokens',
                    'tokens.destroy' => 'DELETE /api/v1/auth/tokens/{id}',
                ],
            ]);
        });
    }

    #[Route(
        uri: '/api/v1/auth/login',
        methods: ['POST'],
        name: 'api.v1.auth.login',
        middleware: ['throttle:ip,10,60', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    public function login(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();
            $this->assertPasswordAuthAllowed('login');
            $payload = $this->payload($request);

            $credentials = [
                'login' => $this->stringField($payload, 'login'),
                'password' => $this->stringField($payload, 'password'),
                'remember_me' => false,
            ];
            $this->assertExtensionsAccept(
                new LoginValidatingEvent([
                    'loginOrEmail' => $credentials['login'],
                    'password' => $credentials['password'],
                ]),
                $credentials,
            );

            try {
                $user = $this->verify($credentials);
            } catch (TwoFactorRequiredException $e) {
                // Not a dead-end: hand back a stateless challenge the client
                // completes at POST /api/v1/auth/two-factor.
                $ttl = (int) config('api.auth.challenge_ttl', 300);

                return ApiResponse::ok([
                    'two_factor_required' => true,
                    'challenge' => AuthChallenge::issue($e->getUser(), $ttl),
                    'expires_in' => $ttl,
                ]);
            }

            return $this->tokenResponse($request, $user, $payload);
        });
    }

    #[Route(
        uri: '/api/v1/auth/two-factor',
        methods: ['POST'],
        name: 'api.v1.auth.two_factor',
        middleware: ['throttle:ip,10,60', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    public function twoFactor(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();
            $payload = $this->payload($request);

            $challenge = $this->stringField($payload, 'challenge');
            $userId = AuthChallenge::resolve($challenge);
            if ($userId === null || AuthChallenge::isConsumed($challenge)) {
                throw ApiException::invalidChallenge();
            }

            $this->throttleTwoFactor($request, $userId, $challenge);

            $user = User::query()->load(['roles', 'roles.permissions'])->fetchOne(['id' => $userId]);
            if (!$user instanceof User || !AuthChallenge::boundTo($challenge, $user)) {
                throw ApiException::invalidChallenge();
            }

            $code = $this->stringField($payload, 'code');
            $twoFactor = app(TwoFactorService::class);

            if (!$twoFactor->verifyCode($user, $code) && !$twoFactor->verifyRecoveryCode($user, $code)) {
                throw ApiException::invalidTwoFactorCode();
            }

            AuthChallenge::consume($challenge, (int) config('api.auth.challenge_ttl', 300));

            return $this->tokenResponse($request, $user, $payload);
        });
    }

    #[Route(
        uri: '/api/v1/auth/register',
        methods: ['POST'],
        name: 'api.v1.auth.register',
        middleware: ['throttle:ip,5,60'],
    )]
    public function register(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();

            if (!config('api.auth.allow_register', true)) {
                throw ApiException::registrationDisabled();
            }

            $this->assertPasswordAuthAllowed('register');

            $payload = $this->payload($request);
            $consents = app(Consents::class);
            $documents = $consents->required();
            if ($documents !== [] && !filter_var($payload[Consents::FIELD] ?? null, FILTER_VALIDATE_BOOLEAN)) {
                throw ApiException::validationFailed([
                    Consents::FIELD => "Must be true: the site's documents have to be accepted.",
                ]);
            }

            $credentials = [
                'email' => $this->stringField($payload, 'email'),
                'login' => $this->stringField($payload, 'login'),
                'name' => $this->stringField($payload, 'name'),
                'password' => $this->stringField($payload, 'password'),
                'remember_me' => false,
            ];
            $this->assertExtensionsAccept(new RegisterValidatingEvent($credentials), $credentials);

            $user = $this->registerUser($credentials);
            $consents->record($user, $documents, 'register');

            if (!$user->verified) {
                return ApiResponse::ok(
                    [
                        'user' => UserProfilePresenter::present($user, includeEmail: true),
                        'verification_required' => true,
                        'message' => 'Registration accepted; verify the email before requesting a token.',
                    ],
                    [],
                    202,
                );
            }

            return $this->tokenResponse($request, $user, $payload);
        });
    }

    #[Route(
        uri: '/api/v1/auth/verify',
        methods: ['POST'],
        name: 'api.v1.auth.verify',
        middleware: ['throttle:ip,10,60'],
    )]
    public function verifyEmail(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();
            $payload = $this->payload($request);
            $token = $this->stringField($payload, 'token');

            try {
                app(AuthenticationService::class)->verifyUser($token);
            } catch (AccountNotVerifiedException) {
                throw ApiException::invalidVerificationToken();
            }

            // No token here: a mailed link is not a login (no password, no 2FA).
            return ApiResponse::ok(['verified' => true]);
        });
    }

    #[Route(
        uri: '/api/v1/auth/verify/resend',
        methods: ['POST'],
        name: 'api.v1.auth.verify.resend',
        middleware: ['throttle:ip,3,60'],
    )]
    public function resendVerification(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();

            if (!config('auth.registration.confirm_email')) {
                throw ApiException::verificationNotRequired();
            }

            $payload = $this->payload($request);
            $identifier = $this->stringField($payload, 'login');
            $user = UserRepository::instance()->getByEmailOrLogin($identifier);

            // Always report success: never reveal whether an account exists.
            if ($user instanceof User && !$user->verified) {
                $this->sendVerificationEmail($user);
            }

            return ApiResponse::ok([
                'message' => 'If the account exists and is unverified, a new verification email has been sent.',
            ]);
        });
    }
}
