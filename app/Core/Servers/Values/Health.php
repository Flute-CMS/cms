<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Values;

/**
 * Connection-card health: a word and a dot, never a stacktrace.
 */
enum Health: string
{
    case Ok = 'ok';
    case Warn = 'warn';
    case Error = 'error';
    case NotConfigured = 'not_configured';
}
