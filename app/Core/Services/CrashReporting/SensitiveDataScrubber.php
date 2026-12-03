<?php

declare(strict_types = 1);

namespace Flute\Core\Services\CrashReporting;

class SensitiveDataScrubber
{
    private const SENSITIVE_KEYS = [
        'password',
        'passwd',
        'passphrase',
        'secret',
        'token',
        'key',
        'auth',
        'cookie',
        'session',
        'credential',
        'dsn',
        'api_key',
        'authorization',
        'private',
        'salt',
        'hash',
        'signature',
        'csrf',
        'otp',
        'recovery',
    ];

    public function scrubString(string $value): string
    {
        $value = (string) preg_replace('/\b(bearer|basic)\s+[^\s,;"\']{8,}/i', '$1 [REDACTED]', $value);

        foreach (self::SENSITIVE_KEYS as $key) {
            $value = (string) preg_replace(
                '/(' . preg_quote($key, '/') . '[\s]*[=:]\s*)[^\s,;]+/i',
                '$1[REDACTED]',
                $value,
            );
            $value = (string) preg_replace(
                '/((["\'])(?:(?!\2).)*'
                . preg_quote($key, '/')
                . '(?:(?!\2).)*\2\s*(?:=>|:)\s*)(["\'])(?:\\\\.|(?!\3).)*\3/i',
                '$1$3[REDACTED]$3',
                $value,
            );
        }

        return $value;
    }

    public function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(str_replace(['-', '.', ' '], '_', $key));

        foreach (self::SENSITIVE_KEYS as $sensitiveKey) {
            if ($normalized === $sensitiveKey || str_contains($normalized, $sensitiveKey)) {
                return true;
            }
        }

        return false;
    }
}
