<?php

declare(strict_types = 1);

/**
 * @author Flames <flamesworkk@gmail.com>
 *
 * @copyright 2026 Flute
 */

namespace Flute\Core\Kernel;

use Flute\Core\Delivery\DeliveryPolicy;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leaves compression to the web server when it does it ({@see DeliveryPolicy::encoding()}).
 */
final class ResponseCompressor
{
    public function compress(Response $response, FluteRequest $request): void
    {
        if (headers_sent() || $response->headers->has('Content-Encoding')) {
            return;
        }

        if (is_debug() && !$request->htmx()->isHtmxRequest()) {
            return;
        }

        $content = $response->getContent();
        if ($content === false || strlen($content) < 1024) {
            return;
        }

        $contentType = $response->headers->get('Content-Type', 'text/html');
        $compressible =
            str_contains($contentType, 'text/')
            || str_contains($contentType, 'application/json')
            || str_contains($contentType, 'application/javascript')
            || str_contains($contentType, 'application/xml')
            || str_contains($contentType, '+xml')
            || str_contains($contentType, '+json');

        if (!$compressible) {
            return;
        }

        $encoding = DeliveryPolicy::encoding(
            (string) $request->headers->get('Accept-Encoding', ''),
            $request->headers->get(DeliveryPolicy::PROBE_HEADER),
            html: str_contains($contentType, 'text/html'),
        );
        $compressed = $encoding === null ? null : DeliveryPolicy::compress($content, $encoding);

        if ($compressed !== null) {
            $response->setContent($compressed);
            $response->headers->set('Content-Encoding', (string) $encoding);
            $response->headers->remove('Content-Length');
        }

        // The server may compress what PHP left alone, so a cache in between keeps one copy per encoding either way.
        $this->addVaryHeader($response, 'Accept-Encoding');
    }

    private function addVaryHeader(Response $response, string $header): void
    {
        $vary = [];
        foreach (array_merge($response->getVary(), [$header]) as $value) {
            foreach (explode(',', (string) $value) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }

                $vary[strtolower($part)] = $part;
            }
        }

        $response->headers->remove('Vary');
        $response->setVary(array_values($vary), false);
    }
}
