<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities\Exceptions;

use RuntimeException;

/**
 * A call was refused before it ran: missing permission, write attempted in a
 * read-only run, or the capability is outside the run's scope.
 */
final class CapabilityDenied extends RuntimeException
{
    public static function permission(string $capability, string $method, string $permission): self
    {
        return new self("Permission '{$permission}' is required for {$capability}.{$method}().");
    }

    public static function readonly(string $capability, string $method): self
    {
        return new self("{$capability}.{$method}() writes data and this run is read-only.");
    }

    public static function scope(string $capability): self
    {
        return new self("Capability '{$capability}' is outside the scope of this run.");
    }

    /** @param list<string> $methods what the capability does have, so a misread tool name is put right at once */
    public static function unknown(string $capability, ?string $method = null, array $methods = []): self
    {
        return match (true) {
            $method === null => new self("Unknown capability '{$capability}'."),
            $methods === [] => new self("Capability '{$capability}' has no callable method '{$method}'."),
            default => new self(
                "Capability '{$capability}' has no method '{$method}'; it has: " . implode(', ', $methods) . '.',
            ),
        };
    }
}
