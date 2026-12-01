<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

use Cycle\Database\Exception\StatementExceptionInterface;
use Flute\Core\Database\DatabaseTimingLogger;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Throwable;

/**
 * Dev-only snapshot of everything useful when rendering an exception page.
 */
final class FluteExceptionContext
{
    private const MAX_CHAIN = 10;
    private const MAX_BODY = 8000;
    private const MAX_ITEMS = 80;
    private const MAX_DEPTH = 5;

    /**
     * @return array<string, mixed>
     */
    public static function fromThrowable(Throwable $exception): array
    {
        $flatten = FlattenException::createFromThrowable($exception);
        $start = isset($_SERVER['FLUTE_REQUEST_START'])
            ? (float) $_SERVER['FLUTE_REQUEST_START']
            : ( defined('FLUTE_START') ? (float) constant('FLUTE_START') : microtime(true) );
        $elapsed = ( microtime(true) - $start ) * 1000;
        $chain = FluteExceptionBlade::fold(self::chain($exception));
        $lead = $chain[0];

        return [
            'status_code' => $flatten->getStatusCode(),
            'status_text' => $flatten->getStatusText(),
            'class' => $lead['class'],
            'message' => $lead['message'],
            'file' => $lead['file'],
            'file_abs' => $lead['file_abs'],
            'line' => $lead['line'],
            'trace' => $lead['trace'],
            'trace_string' => $lead['trace_string'],
            'chain' => $chain,
            'request' => self::requestBlock(),
            'route' => self::routeBlock(),
            'session' => self::sessionBlock(),
            'environment' => self::environmentBlock(),
            'server' => self::serverBlock(),
            'queries' => self::queriesBlock(),
            'metrics' => [
                'elapsed_ms' => round($elapsed, 1),
                'memory_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
                'included_files' => count(get_included_files()),
            ],
            'occurred_at' => date('Y-m-d H:i:s'),
            'request_id' => self::requestId(),
            'throw_code' => $lead['throw_code'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalizeTrace(array $trace, string $exceptionClass): array
    {
        $frames = [];
        $shortException = ( $pos = strrpos($exceptionClass, '\\') ) === false
            ? $exceptionClass
            : substr($exceptionClass, $pos + 1);

        foreach ($trace as $index => $frame) {
            $absFile = isset($frame['file']) ? (string) $frame['file'] : null;
            $file = $absFile !== null ? self::relativePath($absFile) : null;
            $line = isset($frame['line']) ? (int) $frame['line'] : null;
            $class = isset($frame['class']) && $frame['class'] !== '' ? (string) $frame['class'] : null;
            $type = isset($frame['type']) ? (string) $frame['type'] : '';
            $function = (string) ( $frame['function'] ?? '' );

            if ($function === '' && $class === null) {
                $call = 'throw new ' . $shortException;
            } else {
                $call = $class !== null ? $class . $type . $function . '()' : $function . '()';
            }

            $vendor = $file !== null && ( str_starts_with($file, 'vendor/') || str_contains($file, '/vendor/') );
            $view = !$vendor && $absFile !== null && str_starts_with((string) $file, 'storage/')
                ? FluteExceptionBlade::sourceOf($absFile)
                : null;

            $frames[] = [
                'index' => $index,
                'call' => $call,
                'class' => $class,
                'function' => $function,
                'file' => $file,
                'abs' => $absFile,
                'line' => $line,
                'vendor' => $vendor,
                'view' => $view !== null ? self::relativePath($view) : null,
                'view_abs' => $view,
                'args' => FluteExceptionArgFormatter::format(is_array($frame['args'] ?? null) ? $frame['args'] : []),
                'code' => $absFile !== null && $line !== null ? self::codeExcerpt($absFile, $line) : [],
            ];
        }

        // FlattenException prepends a synthetic frame for the throw location itself; it never
        // carries args, so borrow them from the call whose body is executing at that line.
        if (isset($frames[0], $frames[1]) && $frames[0]['function'] === '' && $frames[0]['class'] === null) {
            $frames[0]['args'] = $frames[1]['args'];
        }

        return $frames;
    }

    /**
     * Full exception chain: index 0 is the thrown exception, the rest are its previous ones.
     * Every link carries its own trace, so the UI can inspect frames and arguments everywhere.
     *
     * @return list<array<string, mixed>>
     */
    private static function chain(Throwable $exception): array
    {
        $chain = [];
        $current = $exception;

        while ($current instanceof Throwable && count($chain) < self::MAX_CHAIN) {
            $flatten = FlattenException::createFromThrowable($current);

            $chain[] = [
                'class' => $current::class,
                'short' => self::shortClass($current::class),
                'message' => $current->getMessage(),
                'code' => $current->getCode(),
                'file' => self::relativePath($current->getFile()),
                'file_abs' => $current->getFile(),
                'line' => $current->getLine(),
                'trace' => self::normalizeTrace($flatten->getTrace(), $current::class),
                'trace_string' => $flatten->getTraceAsString(),
                'throw_code' => self::codeExcerpt($current->getFile(), $current->getLine()),
                'query' => $current instanceof StatementExceptionInterface ? $current->getQuery() : null,
            ];

            $current = $current->getPrevious();
        }

        return $chain;
    }

    private static function shortClass(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }

    /**
     * @return array<string, mixed>
     */
    private static function requestBlock(): array
    {
        $method = strtoupper((string) ( $_SERVER['REQUEST_METHOD'] ?? 'CLI' ));
        $uri = self::redactQuery((string) ( $_SERVER['REQUEST_URI'] ?? '/' ));
        $contentType = (string) ( $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '' );
        $body = self::rawBody();

        return [
            'method' => $method,
            'uri' => $uri,
            'url' => self::fullUrl(),
            'ip' => (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '' ),
            'user_agent' => (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ),
            'content_type' => $contentType,
            'hx_request' => filter_var($_SERVER['HTTP_HX_REQUEST'] ?? 'false', FILTER_VALIDATE_BOOLEAN),
            'hx_target' => (string) ( $_SERVER['HTTP_HX_TARGET'] ?? '' ),
            'ajax' => ( $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '' ) === 'XMLHttpRequest',
            'query' => self::sanitize($_GET),
            'post' => self::sanitize($_POST),
            'json' => self::jsonBody($body, $contentType),
            'files' => self::sanitizeFiles($_FILES),
            'headers' => self::headers(),
            'raw_body' =>
                $body !== null && strlen($body) > self::MAX_BODY
                    ? substr($body, 0, self::MAX_BODY) . '…[truncated]'
                    : $body,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function routeBlock(): array
    {
        try {
            if (!function_exists('router')) {
                return [];
            }

            $route = router()->getCurrentRoute();
            if ($route === null) {
                return [];
            }

            $action = $route->getAction();

            return [
                'name' => $route->getName(),
                'uri' => $route->getUri(),
                'methods' => $route->getMethods(),
                'middleware' => $route->getMiddleware(),
                'action' => is_string($action)
                    ? $action
                    : ( is_array($action) ? json_encode($action, JSON_UNESCAPED_UNICODE) : get_debug_type($action) ),
            ];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function sessionBlock(): array
    {
        try {
            if (!function_exists('request')) {
                return [];
            }

            $session = request()->getSession();
            if (!$session->isStarted()) {
                return ['_note' => 'Session not started'];
            }

            return self::sanitize($session->all());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function environmentBlock(): array
    {
        $env = [
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
        ];

        try {
            $env['flute_debug'] = function_exists('is_debug') ? is_debug() : null;
            $env['development_mode'] = function_exists('is_development') ? is_development() : null;
        } catch (Throwable) {
            $env['flute_debug'] = null;
            $env['development_mode'] = null;
        }

        try {
            if (function_exists('config')) {
                $env['app_env'] = config('app.env');
                $env['app_url'] = config('app.url');
                $env['app_name'] = config('app.name');
                $env['timezone'] = config('app.timezone');
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the error page renders without what it cannot read.
        }

        if (class_exists(\Flute\Core\App::class)) {
            $env['flute_version'] = \Flute\Core\App::VERSION;
        }

        return $env;
    }

    /**
     * @return array<string, mixed>
     */
    private static function serverBlock(): array
    {
        $hostname = gethostname();

        return [
            'software' => (string) ( $_SERVER['SERVER_SOFTWARE'] ?? 'unknown' ),
            'os' => PHP_OS_FAMILY . ' ' . PHP_OS,
            'hostname' => is_string($hostname) && $hostname !== ''
                ? $hostname
                : (string) ( $_SERVER['SERVER_NAME'] ?? '' ),
            'memory_limit' => (string) ini_get('memory_limit'),
            'max_execution_time' => (string) ini_get('max_execution_time'),
        ];
    }

    /**
     * @return array<int, array{query: string, time: float}>
     */
    private static function queriesBlock(): array
    {
        if (!class_exists(DatabaseTimingLogger::class)) {
            return [];
        }

        return DatabaseTimingLogger::getQueries();
    }

    private static function requestId(): ?string
    {
        try {
            if (function_exists('request')) {
                $id = request()->headers->get('X-Request-Id');

                return is_string($id) && $id !== '' ? $id : null;
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the error page renders without what it cannot read.
        }

        return isset($_SERVER['HTTP_X_REQUEST_ID']) ? (string) $_SERVER['HTTP_X_REQUEST_ID'] : null;
    }

    /**
     * @return list<array{no: int, code: string, html: string, highlight: bool}>
     */
    private static function codeExcerpt(string $file, int $line, int $radius = 16): array
    {
        if ($file === '' || !is_readable($file)) {
            return [];
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            return [];
        }

        $start = max(1, $line - $radius);
        $end = min(count($lines), $line + $radius);
        $excerpt = [];

        for ($i = $start; $i <= $end; $i++) {
            $raw = (string) ( $lines[$i - 1] ?? '' );
            $excerpt[] = [
                'no' => $i,
                'code' => $raw,
                'html' => FluteSyntaxHighlighter::php($raw),
                'highlight' => $i === $line,
            ];
        }

        return $excerpt;
    }

    private static function relativePath(string $path): string
    {
        $base = defined('BASE_PATH') ? str_replace('\\', '/', rtrim(BASE_PATH, "\\/") . '/') : '';
        $normalized = str_replace('\\', '/', $path);

        return $base !== '' && str_starts_with($normalized, $base) ? substr($normalized, strlen($base)) : $normalized;
    }

    private static function fullUrl(): string
    {
        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $scheme = strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https' ? 'https' : 'http';
        }

        $host = (string) ( $_SERVER['HTTP_HOST'] ?? 'localhost' );
        $uri = self::redactQuery((string) ( $_SERVER['REQUEST_URI'] ?? '/' ));

        return $scheme . '://' . $host . $uri;
    }

    private static function redactQuery(string $uri): string
    {
        return (string) preg_replace_callback(
            '/([?&])([^=&#]*)=([^&#]*)/',
            static fn(array $m): string => (
                $m[1] . $m[2] . '=' . ( self::isSensitiveKey(urldecode($m[2])) ? '[REDACTED]' : $m[3] )
            ),
            $uri,
        );
    }

    private static function rawBody(): ?string
    {
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
            return null;
        }

        $body = @file_get_contents('php://input');

        return is_string($body) && $body !== '' ? $body : null;
    }

    private static function jsonBody(?string $rawBody, string $contentType): mixed
    {
        if ($rawBody === null || !str_contains(strtolower($contentType), 'json')) {
            return null;
        }

        $decoded = json_decode($rawBody, true);

        return json_last_error() === JSON_ERROR_NONE ? self::sanitize($decoded) : null;
    }

    /**
     * @return array<string, string>
     */
    private static function headers(): array
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            if ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH' || str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', preg_replace('/^HTTP_/', '', $key) ?? $key));
                $headers[$name] = self::isSensitiveKey($name) ? '[REDACTED]' : self::redactQuery((string) $value);
            }
        }

        ksort($headers);

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private static function sanitizeFiles(array $files): array
    {
        $result = [];

        foreach ($files as $field => $file) {
            if (!is_array($file)) {
                continue;
            }

            $result[$field] = [
                'name' => self::sanitize($file['name'] ?? null),
                'type' => self::sanitize($file['type'] ?? null),
                'size' => self::sanitize($file['size'] ?? null),
                'error' => self::sanitize($file['error'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * @return mixed
     */
    private static function sanitize(mixed $value, int $depth = 0): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            return '[MAX_DEPTH]';
        }

        if (is_array($value)) {
            $result = [];
            $count = 0;
            foreach ($value as $key => $item) {
                if ($count >= self::MAX_ITEMS) {
                    $result['__truncated'] = true;
                    break;
                }
                $stringKey = (string) $key;
                $result[$stringKey] = self::isSensitiveKey($stringKey)
                    ? '[REDACTED]'
                    : self::sanitize($item, $depth + 1);
                $count++;
            }

            return $result;
        }

        if (is_string($value)) {
            return strlen($value) > self::MAX_BODY ? substr($value, 0, self::MAX_BODY) . '…' : $value;
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        return is_object($value) ? $value::class : gettype($value);
    }

    private static function isSensitiveKey(string $key): bool
    {
        return (bool) preg_match(
            '/password|passwd|pwd|secret|token|csrf|key|auth|cookie|session|credential|dsn|api_key|authorization|signature|sign/i',
            $key,
        );
    }
}
