<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Exceptions;

use RuntimeException;

final class ApiException extends RuntimeException
{
    private function __construct(
        public readonly string $errorCode,
        public readonly int $httpStatus,
        string $message,
        /** @var array<string, mixed> */
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function unknownField(string $key): self
    {
        return new self('unknown_field', 404, "Field '{$key}' is not part of the API.");
    }

    public static function notFound(string $resource, int|string $id): self
    {
        return new self('not_found', 404, "{$resource} #{$id} was not found.");
    }

    public static function unknownResource(string $name): self
    {
        return new self('unknown_resource', 404, "Resource '{$name}' does not exist.");
    }

    public static function badRequest(string $message): self
    {
        return new self('bad_request', 400, $message);
    }

    public static function methodNotAllowed(string $resource, string $operation): self
    {
        return new self(
            'method_not_allowed',
            405,
            "Resource '{$resource}' does not allow '{$operation}' through the API.",
            ['operation' => $operation],
        );
    }

    public static function notWritable(string $key): self
    {
        return new self('not_writable', 422, "Field '{$key}' is read-only.");
    }

    public static function sensitive(string $key): self
    {
        return new self('sensitive_field', 422, "Field '{$key}' is sensitive and cannot be changed through the API.");
    }

    public static function unsupportedValue(string $key): self
    {
        return new self('unsupported_value', 422, "Field '{$key}' only accepts a scalar value.");
    }

    /** @param array<string, mixed> $errors */
    public static function validationFailed(array $errors): self
    {
        return new self('validation_failed', 422, 'Validation failed.', ['errors' => $errors]);
    }

    public static function forbidden(string $ability): self
    {
        return new self('forbidden', 403, "Missing permission '{$ability}'.", ['ability' => $ability]);
    }

    /** The key's owner does not outrank the role or account the write acts on. */
    public static function outranked(string $target): self
    {
        return new self('forbidden', 403, "The key's owner does not outrank this {$target}.", ['reason' => 'rank']);
    }

    public static function insufficientScope(string $scope): self
    {
        return new self('insufficient_scope', 403, "This key is missing the required scope '{$scope}'.", [
            'required' => $scope,
        ]);
    }

    public static function unauthorized(string $message = 'Authentication is required.'): self
    {
        return new self('unauthorized', 401, $message);
    }

    public static function invalidCredentials(): self
    {
        return new self('invalid_credentials', 401, 'The supplied credentials are incorrect.');
    }

    public static function accountNotVerified(): self
    {
        return new self('account_not_verified', 403, 'This account is not verified yet.');
    }

    public static function twoFactorRequired(): self
    {
        return new self(
            'two_factor_required',
            403,
            'Two-factor authentication is enabled; the API login flow cannot complete it.',
        );
    }

    public static function insufficientAbility(string $ability): self
    {
        return new self('insufficient_ability', 403, "This token is missing the required ability '{$ability}'.", [
            'ability' => $ability,
        ]);
    }

    public static function tooManyTokens(int $max): self
    {
        return new self(
            'token_limit_reached',
            409,
            "You already hold the maximum of {$max} API tokens; revoke one first.",
            ['max' => $max],
        );
    }

    public static function idempotencyConflict(string $message): self
    {
        return new self('idempotency_conflict', 409, $message);
    }

    public static function tooManyRequests(string $message = 'Too many requests; slow down.'): self
    {
        return new self('too_many_requests', 429, $message);
    }

    public static function registrationDisabled(): self
    {
        return new self('registration_disabled', 403, 'Self-registration is disabled.');
    }

    public static function featureDisabled(string $message): self
    {
        return new self('feature_disabled', 404, $message);
    }

    public static function invalidTwoFactorCode(): self
    {
        return new self('invalid_two_factor_code', 401, 'The two-factor code is incorrect.');
    }

    public static function invalidChallenge(): self
    {
        return new self('invalid_challenge', 401, 'The two-factor challenge is invalid or has expired.');
    }

    public static function invalidVerificationToken(): self
    {
        return new self('invalid_verification_token', 400, 'The verification link is invalid or has expired.');
    }

    public static function verificationNotRequired(): self
    {
        return new self('verification_not_required', 409, 'Email verification is not enabled.');
    }

    public static function invalidSignature(): self
    {
        return new self('invalid_signature', 401, 'The request signature is missing, invalid, stale or replayed.');
    }

    public static function chargeDisabled(): self
    {
        return new self('charge_disabled', 403, 'Balance charges are not allowed for this server.');
    }

    public static function loginDisabled(): self
    {
        return new self('login_disabled', 403, 'Sign in on the site: signing in from the game is not available here.');
    }

    public static function purchasesBlocked(string $message): self
    {
        return new self('purchases_blocked', 403, $message);
    }

    public static function identityUnverified(): self
    {
        return new self(
            'identity_unverified',
            403,
            'This server does not authenticate player names; account actions are refused for this identity.',
        );
    }

    public static function notLinked(): self
    {
        return new self('not_linked', 404, 'This player is not linked to a site account.');
    }

    public static function unknownMenuItem(string $id): self
    {
        return new self('unknown_menu_item', 404, "Menu item '{$id}' is not available.");
    }

    public static function alreadyLinked(): self
    {
        return new self('already_linked', 409, 'This player is already linked to another account.');
    }

    public static function linkCodeInvalid(): self
    {
        return new self('link_code_invalid', 422, 'The link code is unknown, expired or already used.');
    }

    public static function insufficientFunds(float $needed): self
    {
        return new self('insufficient_funds', 422, 'Not enough balance.', ['needed' => round($needed, 2)]);
    }

    public static function menuItemDisabled(string $reason): self
    {
        return new self('menu_item_disabled', 422, 'This menu item is disabled.', ['reason' => $reason]);
    }
}
