<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Middleware;

use Closure;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkGuard;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * `middleware: ['link', 'throttle:bearer,60,60']` on a module's own route called by
 * a game-server plugin: the server is in the request attribute {@see LinkGuard::ATTRIBUTE}.
 */
class LinkServerMiddleware extends BaseMiddleware
{
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        try {
            $request->attributes->set(LinkGuard::ATTRIBUTE, app(LinkGuard::class)->server($request));
        } catch (ApiException $e) {
            $response = ApiResponse::fromException($e);

            return LinkSignedResponseMiddleware::seal(
                $request,
                new JsonResponse($response->toArray(), $response->status),
            );
        }

        return LinkSignedResponseMiddleware::seal($request, $next($request));
    }
}
