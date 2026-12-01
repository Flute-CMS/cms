<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use BadMethodCallException;
use Flute\Core\Router\Contracts\MiddlewareInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

abstract class BaseMiddleware implements MiddlewareInterface
{
    /**
     * @param string|null $message Error message
     * @param int $status HTTP status code
     */
    public function respondWithError(?string $message = null, int $status = 403): Response
    {
        if (request()->expectsJson() || request()->isAjax()) {
            return json([
                'error' => $message,
            ], $status);
        }

        throw new HttpException($status, $message ?? '');
    }

    /**
     * Dynamic method for handling errors through $this->error($message, $status)
     *
     * @return Response|ErrorHandler
     */
    public function __call(string $name, array $arguments): mixed
    {
        if ($name === 'error') {
            $message = $arguments[0] ?? null;
            $status = $arguments[1] ?? 403;

            return $this->errorResponse($message, $status);
        }

        throw new BadMethodCallException("Method {$name} does not exist.");
    }

    protected function error(): ErrorHandler
    {
        return new ErrorHandler($this);
    }

    protected function errorResponse(?string $message = null, int $status = 403): Response
    {
        return $this->respondWithError($message, $status);
    }
}
