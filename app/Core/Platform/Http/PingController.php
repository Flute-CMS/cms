<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Http;

use Flute\Core\Platform\Cloud\CloudCallbackValidator;
use Flute\Core\Platform\Jobs\SyncPlatformJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * "Something changed, sync now" from the platform, signed s2c. It carries no data, so a forged
 * ping can do nothing but cause one more sync; at most one is queued per {@see WINDOW} seconds.
 */
final class PingController extends BaseController
{
    public const PATH = '/api/platform/ping';

    private const WINDOW = 10;

    private const QUEUED = 'platform.ping.queued';

    #[Route(
        uri: self::PATH,
        methods: ['POST'],
        name: 'api.platform.ping',
        middleware: ['throttle:ip,30,60'],
        withoutMiddleware: ['csrf'],
    )]
    public function ping(FluteRequest $request, CloudCallbackValidator $validator, QueueService $queue): Response
    {
        $headers = $request->headers;
        $valid = $validator->validate(
            (string) ( $headers->get('X-Flute-Key-Id') ?? $headers->get('X-Flute-Tenant', '') ),
            (string) $headers->get('X-Flute-Timestamp', ''),
            (string) $headers->get('X-Flute-Nonce', ''),
            (string) $headers->get('X-Flute-Signature', ''),
            self::PATH,
            (string) $request->getContent(),
        );
        if (!$valid) {
            return new Response('', 401);
        }

        try {
            if (!cache()->has(self::QUEUED)) {
                cache()->set(self::QUEUED, 1, self::WINDOW);
                $queue->push(SyncPlatformJob::class, []);
            }
        } catch (Throwable $e) {
            logs('platform')->warning('Platform ping not queued: ' . $e->getMessage());
        }

        return new Response('', 202);
    }
}
