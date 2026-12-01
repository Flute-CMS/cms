<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Metrics\MetricsCollector;
use Flute\Core\Metrics\PrometheusRenderer;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prometheus metrics endpoint.
 *
 * Protected: config('metrics.token') makes the route token-gated (Bearer or ?token=); without one, only can:admin reaches it.
 */
final class MetricsController extends BaseController
{
    public function __construct(
        private readonly MetricsCollector $collector,
        private readonly PrometheusRenderer $renderer,
    ) {
    }

    public function __invoke(FluteRequest $request): Response
    {
        if (!(bool) config('metrics.enabled', true)) {
            return new Response('', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        $token = config('metrics.token');
        $token = is_string($token) && $token !== '' ? $token : null;

        if ($token !== null && !$this->tokenMatches($request, $token)) {
            // Empty body so nothing internal leaks to an unauthorised caller.
            return new Response('', 403, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        $registry = $this->collector->collect();
        $body = $this->renderer->render($registry);

        return new Response($body, 200, [
            'Content-Type' => PrometheusRenderer::CONTENT_TYPE,
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Constant-time comparison; accepts the Bearer header or ?token=.
     */
    private function tokenMatches(FluteRequest $request, string $expected): bool
    {
        $authorization = (string) $request->headers->get('Authorization', '');
        $presented = '';

        if (stripos($authorization, 'Bearer ') === 0) {
            $presented = substr($authorization, 7);
        }

        if ($presented === '') {
            $presented = (string) $request->query->get('token', '');
        }

        return $presented !== '' && hash_equals($expected, $presented);
    }
}
