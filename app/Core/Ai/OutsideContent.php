<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

use Closure;

/**
 * Call read() when handing third-party text (a JSON source, a fetched page) to a reader: the assistant then closes code writing for that conversation.
 */
final class OutsideContent
{
    private static ?Closure $listener = null;

    public static function listen(?Closure $listener): void
    {
        self::$listener = $listener;
    }

    public static function read(): void
    {
        if (self::$listener !== null) {
            ( self::$listener )();
        }
    }
}
