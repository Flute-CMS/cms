<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers\Concerns;

use Flute\Core\Api\Auth\AuthChallenge;
use Flute\Core\Api\Auth\NewAccessToken;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Auth\UserProfilePresenter;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Exceptions\DuplicateEmailException;
use Flute\Core\Exceptions\DuplicateLoginException;
use Flute\Core\Exceptions\IncorrectPasswordException;
use Flute\Core\Exceptions\TemporaryUserException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Mail\EmailTemplateCatalog;
use Flute\Core\Modules\Auth\Events\LoginValidatingEvent;
use Flute\Core\Modules\Auth\Events\RegisterValidatingEvent;
use Flute\Core\Modules\Auth\Middlewares\StandardAuthMiddleware;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\Support\CurrentPasswordGuard;
use Flute\Core\Services\CaptchaService;
use Flute\Core\Support\FluteRequest;
use Nette\Schema\ValidationException;
use Throwable;

/**
 * Shared plumbing of {@see AuthApiController}: token issuance, the login/verify envelope, 2FA throttling and exception mapping.
 */
trait HandlesApiAuth
{
    private function assertEnabled(): void
    {
        if (!config('api.auth.enabled', true)) {
            throw ApiException::featureDisabled('The user API is disabled.');
        }
    }

    private function assertPasswordAuthAllowed(string $captchaAction): void
    {
        if (!StandardAuthMiddleware::standardAuthAllowed()) {
            throw ApiException::featureDisabled('Password sign-in is disabled on this site.');
        }

        if (app(CaptchaService::class)->isEnabled($captchaAction) && !config('api.auth.captcha_exempt', false)) {
            throw ApiException::featureDisabled('The site asks for a captcha here, which an API client cannot pass.');
        }
    }

    /** @param array<string, mixed> $data */
    private function assertExtensionsAccept(LoginValidatingEvent|RegisterValidatingEvent $event, array $data): void
    {
        events()->dispatch($event, $event::NAME);
        $errors = array_map(static fn($message): array => [(string) $message], $event->errors);

        if ($errors === [] && $event instanceof RegisterValidatingEvent && $event->rules !== []) {
            $validator = validator();
            if (!$validator->validate($data, $event->rules)) {
                $errors = $validator->getErrors()->toArray();
            }
        }

        if ($errors !== []) {
            throw ApiException::validationFailed($errors);
        }
    }

    /** @param array<string, mixed> $payload */
    private function issueToken(FluteRequest $request, User $user, array $payload): NewAccessToken
    {
        $name = $this->stringField($payload, 'device_name', required: false) ?: (
            $request->headers->get('User-Agent') ?: 'API token'
        );

        $abilities = array_key_exists('abilities', $payload) ? TokenAbilities::sanitize($payload['abilities']) : null;

        $ttl = isset($payload['ttl']) && is_numeric($payload['ttl']) ? (int) $payload['ttl'] : null;

        $new = app(PersonalAccessTokenService::class)->issue($user, $name, $abilities, $ttl);

        // Audit trail mirroring the web login's `auth.login.success`.
        logs()->info('auth.api.token_issued', [
            'user_id' => $user->id,
            'token_id' => $new->token->id,
            'ip' => $request->getClientIp(),
        ]);

        return $new;
    }

    /**
     * Issue a token for a verified user and shape the standard login/verify
     * response envelope ({token, user}, 201).
     *
     * @param array<string, mixed> $payload
     */
    private function tokenResponse(FluteRequest $request, User $user, array $payload): ApiResponse
    {
        $new = $this->issueToken($request, $user, $payload);

        return ApiResponse::ok(
            [
                'token' => $new->toArray(),
                'user' => UserProfilePresenter::present($user, includeEmail: true),
            ],
            [],
            201,
        );
    }

    /**
     * Rate-limit second-factor attempts per (user, ip), per challenge and per
     * user, so a stolen challenge cannot brute-force the 6-digit code from many
     * IPs. Mirrors the web flow's `2fa_verify` bucket (5 tries / 5 min).
     */
    private function throttleTwoFactor(FluteRequest $request, int $userId, string $challenge): void
    {
        try {
            throttler()->throttle(
                ['action' => 'api_2fa_verify', 'uid' => $userId, 'ip' => $request->getClientIp()],
                5,
                300,
                2,
            );
            throttler()->throttle(
                ['action' => 'api_2fa_challenge', 'challenge' => AuthChallenge::fingerprint($challenge)],
                5,
                300,
                2,
            );
            throttler()->throttle(['action' => 'api_2fa_user', 'uid' => $userId], 15, 300, 2);
        } catch (TooManyRequestsException) {
            throw ApiException::tooManyRequests('Too many two-factor attempts; try again later.');
        }
    }

    private function assertCurrentPassword(User $user, mixed $password, string $source, FluteRequest $request): void
    {
        try {
            $matches =
                is_string($password)
                && app(CurrentPasswordGuard::class)->verify(
                    $user->id,
                    $user->password,
                    $password,
                    $source,
                    (string) $request->getClientIp(),
                );
        } catch (TooManyRequestsException) {
            throw ApiException::tooManyRequests('Too many password attempts; try again later.');
        }

        if (!$matches) {
            throw ApiException::invalidCredentials();
        }
    }

    private function sendVerificationEmail(User $user): void
    {
        try {
            $token = auth()->createVerificationToken($user)->rawToken;

            email()->sendTemplate(
                (string) $user->email,
                EmailTemplateCatalog::EMAIL_CONFIRMATION,
                [
                    'url' => url('confirm/' . $token)->get(),
                    'name' => $user->name,
                ],
                $user->locale,
            );
        } catch (Throwable $e) {
            logs()->warning('auth.api.verification_resend_failed: ' . $e->getMessage());
        }
    }

    /** @param array<string, mixed> $credentials */
    private function verify(array $credentials): User
    {
        try {
            return app(AuthenticationService::class)->verifyCredentials($credentials);
        } catch (UserNotFoundException|IncorrectPasswordException) {
            throw ApiException::invalidCredentials();
        } catch (AccountNotVerifiedException) {
            throw ApiException::accountNotVerified();
        } catch (TemporaryUserException) {
            throw ApiException::forbidden('account.active');
        } catch (TooManyRequestsException) {
            throw ApiException::tooManyRequests();
        } catch (ValidationException $e) {
            throw ApiException::validationFailed($this->validationMessages($e));
        }
    }

    /** @param array<string, mixed> $credentials */
    private function registerUser(array $credentials): User
    {
        try {
            return app(AuthenticationService::class)->register($credentials, establishSession: false);
        } catch (DuplicateEmailException) {
            throw ApiException::badRequest('That email is already registered.');
        } catch (DuplicateLoginException) {
            throw ApiException::badRequest('That login is already taken.');
        } catch (TooManyRequestsException) {
            throw ApiException::tooManyRequests();
        } catch (ValidationException $e) {
            throw ApiException::validationFailed($this->validationMessages($e));
        }
    }

    /** @return array<string, list<string>> */
    private function validationMessages(ValidationException $e): array
    {
        $errors = [];
        foreach ($e->getMessageObjects() as $message) {
            $errors[implode('.', $message->path) ?: 'payload'][] = $message->toString();
        }

        return $errors !== [] ? $errors : ['payload' => [$e->getMessage()]];
    }

    /**
     * Pull a required (or optional) string from the JSON payload.
     *
     * @param array<string, mixed> $payload
     */
    private function stringField(array $payload, string $key, bool $required = true): string
    {
        $value = $payload[$key] ?? null;

        if (!is_string($value) || trim($value) === '') {
            if ($required) {
                throw ApiException::badRequest("Field '{$key}' is required.");
            }

            return '';
        }

        return trim($value);
    }
}
