<?php

// ponytail: deliberately NOT strict_types — the only such file in app/Core (allow-listed in CoreHygieneTest).

namespace Flute\Core\Support;

/**
 * Invokes a module-supplied callback with weak scalar coercion, so a DB int reaches a `string` parameter without a TypeError.
 */
final class CoerciveCall
{
    public static function invoke(callable $callback, mixed ...$args): mixed
    {
        return $callback(...$args);
    }
}
