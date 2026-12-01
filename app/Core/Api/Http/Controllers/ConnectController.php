<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\GameLink\LinkCommands;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Legacy pull aliases over the GameLink queue: pull claims without a heartbeat, confirm and fail ack a claim.
 * New plugins use `/api/v1/link/sync`. Acks are bound to the claim token and the authenticated server, so a token cannot confirm another server's commands.
 */
final class ConnectController extends LinkApiController
{
    #[Route(
        uri: '/api/v1/connect/pull',
        methods: ['GET'],
        name: 'api.v1.connect.pull',
        middleware: ['link.sign', 'throttle:bearer,120,60'],
    )]
    public function pull(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $server = $this->linkServer($request);

            $limit = max(1, min(100, (int) ( $request->query->get('limit') ?? 20 )));
            $rows = app(CommandDeliveryQueue::class)->claimBatch(
                $server->id,
                $limit,
                LinkLiveState::onlineValues(LinkLiveState::get($server->id)),
            );

            return ApiResponse::ok([
                'server_id' => $server->id,
                'commands' => array_map(static function (array $row): array {
                    $wire = LinkCommands::toWire($row);

                    return [
                        'id' => $wire['id'],
                        'command' => $wire['command'] ?? $wire['action'],
                        'kind' => $wire['kind'],
                        'args' => $wire['args'],
                        'player_id' => $row['player_id'],
                        'source_module' => $row['source_module'],
                        'claim_token' => $wire['claim_token'],
                        'attempts' => $wire['attempt'],
                    ];
                }, $rows),
            ]);
        });
    }

    #[Route(
        uri: '/api/v1/connect/confirm',
        methods: ['POST'],
        name: 'api.v1.connect.confirm',
        middleware: ['link.sign', 'throttle:bearer,240,60'],
    )]
    public function confirm(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $server = $this->linkServer($request);

            $payload = $this->payload($request);
            $id = (int) ( $payload['id'] ?? 0 );
            $token = (string) ( $payload['claim_token'] ?? '' );

            $confirmed = app(CommandDeliveryQueue::class)->confirm($id, $token, $server->id);

            return ApiResponse::ok(['confirmed' => $confirmed]);
        });
    }

    #[Route(
        uri: '/api/v1/connect/fail',
        methods: ['POST'],
        name: 'api.v1.connect.fail',
        middleware: ['link.sign', 'throttle:bearer,240,60'],
    )]
    public function fail(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $server = $this->linkServer($request);

            $payload = $this->payload($request);
            $id = (int) ( $payload['id'] ?? 0 );
            $token = (string) ( $payload['claim_token'] ?? '' );
            $error = substr((string) ( $payload['error'] ?? '' ), 0, 500);

            $status = app(CommandDeliveryQueue::class)->fail($id, $token, $error, $server->id);

            return ApiResponse::ok(['status' => $status]);
        });
    }
}
