<?php

declare(strict_types = 1);

// Loaded only inside a separate process: the app's debug switch, set by the test, and a logger that records.

function config(?string $key = null, mixed $default = null): mixed
{
    return $key === 'app.debug' ? $GLOBALS['zz_lint_debug'] : $default;
}

function logs(string $channel = 'flute'): object
{
    return new class {
        public function warning(string $message): void
        {
            $GLOBALS['zz_lint_logs'][] = $message;
        }
    };
}
