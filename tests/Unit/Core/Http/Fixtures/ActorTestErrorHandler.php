<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http\Fixtures;

use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\ErrorHandler;
use Symfony\Component\HttpFoundation\Response;

final class ActorTestErrorHandler extends ErrorHandler
{
    public function __construct(
        private BaseMiddleware $testMiddleware,
    ) {
        parent::__construct($testMiddleware);
    }

    public function unauthorized(?string $message = null): Response
    {
        return $this->testMiddleware->respondWithError($message, 401);
    }

    public function badRequest(?string $message = null): Response
    {
        return $this->testMiddleware->respondWithError($message, 400);
    }
}
