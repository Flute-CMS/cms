<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Support\FluteRequest;

/**
 * "This request comes from a game server": the server is named by its key id and proven by the signature;
 * the token itself never travels (PROTOCOL.md §1.1).
 */
final class LinkGuard
{
    /** Request attribute the `link` middleware leaves the server under. */
    public const ATTRIBUTE = 'link_server';

    /** Route parameter {@see feed()} reads the key from. */
    public const FEED_PARAMETER = 'feedKey';

    public function __construct(
        private readonly ServerConnectTokenService $tokens,
    ) {
    }

    /** @throws ApiException unauthorized / invalid_signature */
    public function server(FluteRequest $request): Server
    {
        $server = $this->claimed($request);

        if (!$server instanceof Server || !$server->enabled) {
            throw ApiException::unauthorized('Invalid or missing server key.');
        }

        $signature = (string) $request->headers->get(LinkSignature::HEADER_SIGNATURE, '');
        $valid = LinkSignature::verify(
            (string) $server->connect_token,
            (string) $request->headers->get(LinkSignature::HEADER_TIMESTAMP, ''),
            $signature,
            $request->getMethod(),
            $request->getRequestUri(),
            (string) $request->getContent(),
            (string) $request->headers->get(LinkSignature::HEADER_NONCE, ''),
        );

        if (!$valid || !LinkSignature::consume($signature)) {
            throw ApiException::invalidSignature();
        }

        return $server;
    }

    /** The server the request names by its key id; not yet proof that it is that server. */
    public function claimed(FluteRequest $request): ?Server
    {
        $keyId = (string) $request->headers->get(LinkSignature::HEADER_KEY, '');

        return $keyId !== '' ? $this->tokens->resolveKeyId($keyId) : null;
    }

    /**
     * A game that fetches a file by URL cannot send headers: the server is named by
     * the read-only key in the route's `{feedKey}` ({@see ServerConnectTokenService::feedKey()}).
     * GET only, no signature; the key opens this one purpose and nothing else.
     *
     * @throws ApiException unauthorized
     */
    public function feed(FluteRequest $request, string $purpose): Server
    {
        $key = $request->attributes->get(self::FEED_PARAMETER);
        $server = $request->isMethod('GET') && is_string($key) ? $this->tokens->resolveFeed($key, $purpose) : null;

        if (!$server instanceof Server || !$server->enabled) {
            throw ApiException::unauthorized('Invalid feed key.');
        }

        return $server;
    }
}
