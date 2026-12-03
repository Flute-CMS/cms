<?php

declare(strict_types = 1);

namespace Flute\Core\Api\OAuth;

use RuntimeException;

/**
 * An OAuth 2.0 error: the RFC 6749 `error` code and the HTTP status to map it to.
 * Rendered as JSON at the token endpoint, or as an `error=` redirect at the authorize endpoint.
 */
final class OAuthException extends RuntimeException
{
    private function __construct(
        public readonly string $error,
        public readonly int $httpStatus,
        string $description,
    ) {
        parent::__construct($description);
    }

    public static function invalidRequest(string $description): self
    {
        return new self('invalid_request', 400, $description);
    }

    public static function invalidClient(string $description = 'Client authentication failed.'): self
    {
        return new self('invalid_client', 401, $description);
    }

    public static function invalidGrant(string $description): self
    {
        return new self('invalid_grant', 400, $description);
    }

    public static function unauthorizedClient(string $description): self
    {
        return new self('unauthorized_client', 400, $description);
    }

    public static function unsupportedGrantType(string $grant): self
    {
        return new self('unsupported_grant_type', 400, "Grant type '{$grant}' is not supported.");
    }

    public static function invalidScope(string $description = 'The requested scope is invalid.'): self
    {
        return new self('invalid_scope', 400, $description);
    }

    public static function accessDenied(string $description = 'The user denied the request.'): self
    {
        return new self('access_denied', 403, $description);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return ['error' => $this->error, 'error_description' => $this->getMessage()];
    }
}
