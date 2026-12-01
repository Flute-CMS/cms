<?php

declare(strict_types = 1);

namespace Flute\Core\Debug;

/**
 * Request-scoped collector of PHP errors and exceptions for the debug bar.
 *
 * Three sources, all dev-only and fail-safe:
 *   - PHP warnings / notices / deprecations — via a chained set_error_handler
 *     (the previous handler is always called afterwards).
 *   - Fatal errors — via a shutdown function reading error_get_last().
 *   - Thrown exceptions — pushed by {@see \Flute\Core\Support\ExceptionReporter}.
 *
 * Nothing here ever changes how errors are actually handled; it only observes.
 */
final class FluteDebugErrors
{
    private const MAX = 60;

    /** @var array<int,array{type:string,message:string,file:string,line:int,trace:array<int,string>,ts:int,fatal:bool}> */
    private static array $errors = [];

    /** @var callable|null */
    private static $previous = null;

    /** @var callable|null */
    private static $previousException = null;

    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted || !function_exists('is_debug') || !is_debug()) {
            return;
        }
        self::$booted = true;

        self::$previous = set_error_handler(static function (int $no, string $str, string $file = '', int $line = 0) {
            // Respect the @ suppression operator and the active error_reporting mask.
            if (( error_reporting() & $no ) !== 0) {
                self::add(self::levelName($no), $str, $file, $line, [], false);
            }

            return self::$previous !== null ? ( self::$previous )($no, $str, $file, $line) : false;
        });

        // Uncaught exceptions, captured at the PHP level (chained to the previous handler).
        self::$previousException = set_exception_handler(static function (\Throwable $e): void {
            self::record($e, 'uncaught');
            if (self::$previousException !== null) {
                ( self::$previousException )($e);
            }
        });

        register_shutdown_function(static function (): void {
            $e = error_get_last();
            if (
                $e !== null
                && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)
            ) {
                self::add('fatal', (string) $e['message'], (string) $e['file'], (int) $e['line'], [], true);
            }
        });
    }

    /** Record a thrown/reported exception (called from ExceptionReporter). */
    public static function record(\Throwable $e, string $level = 'error'): void
    {
        if (!function_exists('is_debug') || !is_debug()) {
            return;
        }

        $type = ( $level === 'error' ? '' : $level . ': ' ) . self::shortClass($e::class);
        self::add($type, $e->getMessage(), $e->getFile(), $e->getLine(), self::trace($e), false);
    }

    /**
     * @param array<int,string> $trace
     */
    public static function add(
        string $type,
        string $message,
        string $file,
        int $line,
        array $trace = [],
        bool $fatal = false,
    ): void {
        if (count(self::$errors) >= self::MAX) {
            return;
        }

        self::$errors[] = [
            'type' => $type,
            'message' => $message,
            'file' => self::relPath($file),
            'line' => $line,
            'trace' => $trace,
            'ts' => time(),
            'fatal' => $fatal,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        return self::$errors;
    }

    public static function count(): int
    {
        return count(self::$errors);
    }

    /** @return array<int,string> compact "file:line  Class::method" frames */
    private static function trace(\Throwable $e): array
    {
        $out = [];
        foreach (array_slice($e->getTrace(), 0, 15) as $f) {
            $loc = isset($f['file']) ? self::relPath((string) $f['file']) . ':' . ( $f['line'] ?? 0 ) : '[internal]';
            $fn =
                ( isset($f['class']) ? self::shortClass((string) $f['class']) . '::' : '' ) . ( $f['function'] ?? '' );
            $out[] = $loc . '  ' . $fn . '()';
        }

        return $out;
    }

    private static function relPath(string $file): string
    {
        $norm = str_replace('\\', '/', $file);
        $pos = strpos($norm, '/app/');
        if ($pos !== false) {
            return substr($norm, $pos + 1);
        }
        $pos = strpos($norm, '/vendor/');

        return $pos !== false ? substr($norm, $pos + 1) : $norm;
    }

    private static function shortClass(string $class): string
    {
        $parts = explode('\\', $class);

        return end($parts);
    }

    private static function levelName(int $no): string
    {
        return match ($no) {
            E_WARNING, E_USER_WARNING, E_CORE_WARNING, E_COMPILE_WARNING => 'warning',
            E_NOTICE, E_USER_NOTICE => 'notice',
            E_DEPRECATED, E_USER_DEPRECATED => 'deprecated',
            E_STRICT => 'strict',
            default => 'error',
        };
    }
}
