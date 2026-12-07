<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

/**
 * Maps generic provider rejections (Bad request, Invalid token) to one credentials error; specific messages pass through.
 */
final class PanelErrors
{
    private const CREDENTIAL_PATTERNS = [
        'bad request',
        'invalid token',
        'wrong token',
        'incorrect token',
        'unknown token',
        'token error',
        'invalid key',
        'wrong key',
        'invalid api key',
        'bad key',
        'unauthorized',
        'unauthorised',
        'access denied',
        'forbidden',
        'authentication failed',
        'bad credentials',
        'invalid username',
        'invalid password',
        'wrong password',
    ];

    public static function message(string $raw): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return __('admin-server.import.errors.invalid_credentials');
        }

        $lower = strtolower($raw);

        foreach (self::CREDENTIAL_PATTERNS as $needle) {
            if (str_contains($lower, $needle)) {
                return __('admin-server.import.errors.invalid_credentials');
            }
        }

        return $raw;
    }
}
