<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http\Fixtures;

use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Router\Middlewares\TokenMiddleware;
use Flute\Core\Support\ErrorHandler;
use Symfony\Component\HttpFoundation\Response;

final class ActorRecordingTokenMiddleware extends TokenMiddleware
{
    public bool $syntheticInstalled = false;

    public function __construct(
        private ?ApiKey $apiKey,
        private bool $syntheticEnabled,
    ) {
    }

    public function respondWithError(?string $message = null, int $status = 403): Response
    {
        return new Response($message ?? '', $status);
    }

    protected function resolveApiKey(string $token): ?ApiKey
    {
        return $this->apiKey;
    }

    protected function touchApiKey(ApiKey $apiKey): void
    {
    }

    protected function syntheticUserEnabled(): bool
    {
        return $this->syntheticEnabled;
    }

    protected function installSyntheticUser(ApiKey $apiKey): void
    {
        $this->syntheticInstalled = true;
    }

    protected function error(): ErrorHandler
    {
        return new ActorTestErrorHandler($this);
    }
}
