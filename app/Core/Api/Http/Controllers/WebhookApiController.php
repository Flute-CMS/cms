<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Core\Webhooks\WebhookService;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Management of webhook subscriptions over the API. Events fan out site-wide
 * (every user's registrations, payments), so besides the `webhooks:manage` token
 * ability the owner must hold `admin.boss`. The signing secret is returned
 * exactly once, at creation — it is encrypted at rest and never listed again.
 */
final class WebhookApiController extends ApiController
{
    public const ABILITY = 'webhooks:manage';

    public const PERMISSION = 'admin.boss';

    #[Route(
        uri: '/api/v1/webhooks/events',
        methods: ['GET'],
        name: 'api.v1.webhooks.events',
        middleware: ['api.auth', 'throttle:ip,60,60'],
    )]
    public function events(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->requireWebhookAdmin($request);

            $out = [];
            foreach (WebhookEvents::all() as $event) {
                $out[] = [
                    'event' => $event,
                    'description' => WebhookEvents::CATALOGUE[$event] ?? WebhookEvents::label($event),
                ];
            }

            return ApiResponse::ok($out);
        });
    }

    #[Route(
        uri: '/api/v1/webhooks',
        methods: ['GET'],
        name: 'api.v1.webhooks.index',
        middleware: ['api.auth', 'throttle:ip,60,60'],
    )]
    public function index(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->requireWebhookAdmin($request);

            return ApiResponse::ok(app(WebhookService::class)->listFor($token->user));
        });
    }

    #[Route(
        uri: '/api/v1/webhooks',
        methods: ['POST'],
        name: 'api.v1.webhooks.store',
        middleware: ['api.auth', 'throttle:ip,20,60'],
    )]
    public function store(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $token = $this->requireWebhookAdmin($request);
            $payload = $this->payload($request);

            $url = $payload['url'] ?? null;
            $events = $payload['events'] ?? null;

            if (!is_string($url) || $url === '') {
                throw ApiException::badRequest("Field 'url' is required.");
            }

            if (!is_array($events)) {
                throw ApiException::badRequest("Field 'events' must be an array of event names.");
            }

            try {
                $result = app(WebhookService::class)->register(
                    $token->user,
                    $url,
                    $events,
                    is_string($payload['format'] ?? null) ? $payload['format'] : WebhookService::JSON,
                );
            } catch (InvalidArgumentException $e) {
                throw ApiException::badRequest($e->getMessage());
            }

            $sub = $result['subscription'];

            return ApiResponse::ok(
                [
                    'id' => $sub->id,
                    'url' => $sub->url,
                    'events' => $sub->events,
                    'format' => $sub->format,
                    'secret' => $result['secret'],
                    'message' => 'Store the secret now — it is used to verify the X-Flute-Signature header and is not shown again.',
                ],
                [],
                201,
            );
        });
    }

    #[Route(
        uri: '/api/v1/webhooks/{id}',
        methods: ['DELETE'],
        name: 'api.v1.webhooks.destroy',
        middleware: ['api.auth', 'throttle:ip,60,60'],
    )]
    public function destroy(FluteRequest $request, string $id): JsonResponse
    {
        return $this->respond(function () use ($request, $id) {
            $token = $this->requireWebhookAdmin($request);

            if (!app(WebhookService::class)->delete($token->user, (int) $id)) {
                throw ApiException::notFound('webhook', $id);
            }

            return ApiResponse::ok(['deleted' => true, 'id' => (int) $id]);
        });
    }

    private function requireWebhookAdmin(FluteRequest $request): PersonalAccessToken
    {
        $token = $this->requireAbility($request, self::ABILITY);

        if (!$token->user->hasPermission(self::PERMISSION)) {
            throw ApiException::forbidden(self::PERMISSION);
        }

        return $token;
    }
}
