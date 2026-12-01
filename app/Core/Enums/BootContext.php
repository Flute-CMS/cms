<?php

declare(strict_types = 1);

namespace Flute\Core\Enums;

/**
 * Request boot context for service providers.
 *
 * Backed values must stay identical: provider contexts() arrays and the compiled manifest rely on them.
 */
enum BootContext: string
{
    case Always = 'always';
    case Cli = 'cli';
    case Front = 'front';
    case Admin = 'admin';
    case Api = 'api';

    /**
     * Resolve the boot context: CLI wins, then /admin, then /api, otherwise front.
     *
     * @param bool        $isCli Whether the app runs under the CLI SAPI.
     * @param string|null $path  Request path info; `null` when unavailable.
     */
    public static function resolve(bool $isCli, ?string $path): self
    {
        if ($isCli) {
            return self::Cli;
        }

        if ($path === null) {
            return self::Front;
        }

        return self::fromPath($path);
    }

    /** Whole segments only: `/apidocs` and `/administration` are front pages. */
    public static function fromPath(string $path): self
    {
        foreach ([self::Admin, self::Api] as $context) {
            $prefix = (string) $context->pathPrefix();
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $context;
            }
        }

        return self::Front;
    }

    public function pathPrefix(): ?string
    {
        return match ($this) {
            self::Admin => '/admin',
            self::Api => '/api',
            default => null,
        };
    }

    /**
     * Whether a provider declaring the given contexts should boot in this one.
     *
     * `always` always wins.
     *
     * @param list<self|string> $contexts
     */
    public function shouldBoot(array $contexts): bool
    {
        foreach ($contexts as $context) {
            $value = $context instanceof self ? $context->value : (string) $context;

            if ($value === self::Always->value || $value === $this->value) {
                return true;
            }
        }

        return false;
    }
}
