<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Support\ErrorHandler;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Counts legacy HTML refusals instead of running them (they need a booted session); the test checks which branch is taken.
 */
final class RateLimitRefusalMiddlewareDouble extends RateLimiterMiddleware
{
    public int $legacyRefusals = 0;

    public function __construct()
    {
        parent::__construct(new RateLimiterFactory([
            'id' => 'phpunit',
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute',
        ], new InMemoryStorage()));
    }

    protected function error(): ErrorHandler
    {
        return new RateLimitErrorHandlerDouble($this);
    }

    public function respondWithError(?string $message = null, int $status = 403): Response
    {
        $this->legacyRefusals++;

        return new Response('<html>legacy</html>', $status);
    }

    public function refuse(FluteRequest $request, object $limit): Response
    {
        return $this->tooMany($request, $limit, []);
    }

    public function looksLikeApi(FluteRequest $request): bool
    {
        return $this->isApiRequest($request);
    }
}
