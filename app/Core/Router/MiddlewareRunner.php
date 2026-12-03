<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Closure;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

class MiddlewareRunner
{
    protected array $middleware;

    protected FluteRequest $request;

    protected Closure $destination;

    protected int $current = 0;

    public function __construct(array $middleware, FluteRequest $request, Closure $destination)
    {
        $this->middleware = $middleware;
        $this->request = $request;
        $this->destination = $destination;
    }

    public function run(): Response
    {
        return $this->process($this->request);
    }

    protected function process(FluteRequest $request): Response
    {
        if ($this->current >= count($this->middleware)) {
            return ( $this->destination )($request);
        }

        $middleware = $this->middleware[$this->current];
        $this->current++;

        try {
            return $middleware($request, fn($request) => $this->process($request));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException $e) { // @mago-expect non-existent-catch-type, no-valid-catch-type-found
            throw $e;
        } catch (\Throwable $e) {
            if (function_exists('is_debug') && is_debug()) {
                throw $e;
            }

            \Flute\Core\Support\ExceptionReporter::report($e, 'middleware');

            return response()->error(500, __('def.internal_server_error'));
        }
    }
}
