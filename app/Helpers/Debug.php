<?php

use Flute\Core\Debug\FluteDebugMessages;

if (!function_exists('bdump')) {
    /**
     * Dumps a value into the debug bar's Dumps tab and returns it, so it can be inlined. No-op outside debug mode.
     *
     * @template T
     * @param T $value
     * @return T
     */
    function bdump(mixed $value, ?string $label = null): mixed
    {
        return FluteDebugMessages::dump($value, $label);
    }
}

if (!function_exists('dbg')) {
    /**
     * Dumps one or more values; returns the first (or the list) so it can be inlined.
     */
    function dbg(mixed ...$values): mixed
    {
        foreach ($values as $value) {
            FluteDebugMessages::dump($value);
        }

        return count($values) === 1 ? $values[0] : $values;
    }
}

if (!function_exists('debug_message')) {
    /**
     * Pushes a leveled log line (info | warning | error | success) into the debug bar.
     */
    function debug_message(string $text, string $level = 'info'): void
    {
        FluteDebugMessages::message($text, $level);
    }
}

if (!function_exists('measure')) {
    /**
     * Time a callback and surface it in the debug bar Timeline.
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    function measure(string $label, callable $callback): mixed
    {
        $start = microtime(true);

        try {
            return $callback();
        } finally {
            FluteDebugMessages::measure($label, ( microtime(true) - $start ) * 1000);
        }
    }
}
