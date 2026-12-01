<?php

declare(strict_types = 1);

namespace Flute\Core\Enums;

/**
 * Application environment. Development-like values skip compiled artifacts and container compilation.
 */
enum AppEnvironment: string
{
    case Development = 'development';
    case Dev = 'dev';
    case Local = 'local';
    case Test = 'test';
    case Production = 'production';

    /**
     * Resolve from a case-insensitive name; unknown names fall back to Production.
     */
    public static function fromName(?string $name): self
    {
        $normalized = strtolower((string) ( $name ?? '' ));

        return self::tryFrom($normalized) ?? self::Production;
    }

    public function isDev(): bool
    {
        return match ($this) {
            self::Development, self::Dev, self::Local, self::Test => true,
            self::Production => false,
        };
    }
}
