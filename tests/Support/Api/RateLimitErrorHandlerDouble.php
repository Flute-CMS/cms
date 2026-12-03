<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

use Flute\Core\Support\ErrorHandler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Skips the __() lookup, which needs a booted translator; the rest is the production path.
 */
final class RateLimitErrorHandlerDouble extends ErrorHandler
{
    public function tooManyRequests(?string $message = null): Response
    {
        return $this->middleware->respondWithError($message ?? 'Too many requests.', 429);
    }
}
