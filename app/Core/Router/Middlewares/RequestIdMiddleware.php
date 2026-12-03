<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Monolog\LogRecord;
use Symfony\Component\HttpFoundation\Response;

/**
 * Request-id correlation: reuses a sanitized inbound
 * X-Request-Id or generates one, exposes it via the `request_id` request
 * attribute, echoes it back on the response and adds it to Monolog context.
 */
class RequestIdMiddleware extends BaseMiddleware
{
    public const HEADER = 'X-Request-Id';
    public const ATTRIBUTE = 'request_id';

    private const MAX_LENGTH = 64;
    private const ALLOWED_PATTERN = '/^[A-Za-z0-9._-]+$/';

    /** Current id, read by the Monolog processor; RequestScope resets it per request. */
    private static string $currentId = '';

    /** Monolog processor adding the current request id to `extra.request_id`. */
    public static function logProcessor(): callable
    {
        return static function (LogRecord $record): LogRecord {
            if (self::$currentId !== '') {
                $record->extra['request_id'] = self::$currentId;
            }

            return $record;
        };
    }

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        $requestId = $this->resolveRequestId($request);

        $request->attributes->set(self::ATTRIBUTE, $requestId);
        self::$currentId = $requestId;

        $response = $next($request);
        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }

    private function resolveRequestId(FluteRequest $request): string
    {
        $inbound = trim((string) $request->headers->get(self::HEADER, ''));

        if (
            $inbound !== ''
            && strlen($inbound) <= self::MAX_LENGTH
            && preg_match(self::ALLOWED_PATTERN, $inbound) === 1
        ) {
            return $inbound;
        }

        return bin2hex(random_bytes(8));
    }
}
