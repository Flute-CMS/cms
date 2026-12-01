<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Middleware;

use Closure;
use Flute\Core\Api\GameLink\LinkGuard;
use Flute\Core\Api\GameLink\LinkSignature;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs every answer to a game-server plugin, bound to its request's nonce: a plugin
 * platform that does not check the TLS certificate would otherwise run whatever a
 * man in the middle answers. First in the route's list, so a throttle refusal is signed too.
 */
class LinkSignedResponseMiddleware extends BaseMiddleware
{
    private const HEADER_SIGNED = 'X-Flute-Signed';

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        return self::seal($request, $next($request));
    }

    public static function seal(FluteRequest $request, Response $response): Response
    {
        $nonce = (string) $request->headers->get(LinkSignature::HEADER_NONCE, '');
        if (preg_match(LinkSignature::NONCE_PATTERN, $nonce) !== 1) {
            return $response;
        }

        $server = app(LinkGuard::class)->claimed($request);
        if (!$server instanceof Server || $response->headers->has(self::HEADER_SIGNED)) {
            return $response;
        }

        $body = (string) $response->getContent();
        $response->setContent((string) json_encode([
            'signed' => $body,
            'signature' => LinkSignature::signResponse(
                (string) $server->connect_token,
                $nonce,
                $response->getStatusCode(),
                $body,
            ),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $response->headers->set(self::HEADER_SIGNED, '1');

        return $response;
    }
}
