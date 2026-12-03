<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\Contracts\LinkProfileContributor;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkEvents;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\GameLink\LinkSyncService;
use Flute\Core\Api\GameLink\Menu\LinkMenuService;
use Flute\Core\Api\GameLink\Menu\MenuOverrides;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

/** GameLink: heartbeat, acks, events, player card and menu. */
final class GameLinkController extends LinkApiController
{
    #[Route(
        uri: '/api/v1/link/sync',
        methods: ['POST'],
        name: 'api.v1.link.sync',
        middleware: ['link.sign', 'throttle:bearer,120,60'],
    )]
    public function sync(FluteRequest $request): JsonResponse
    {
        return $this->respond(fn() => app(LinkSyncService::class)->sync(
            $this->linkServer($request),
            $this->payload($request),
        ));
    }

    #[Route(
        uri: '/api/v1/link/commands/ack',
        methods: ['POST'],
        name: 'api.v1.link.ack',
        middleware: ['link.sign', 'throttle:bearer,240,60'],
    )]
    public function ack(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $server = $this->linkServer($request);

            return ['results' => app(LinkSyncService::class)->acks(
                (array) ( $this->payload($request)['acks'] ?? [] ),
                $server->id,
            )];
        });
    }

    #[Route(
        uri: '/api/v1/link/events',
        methods: ['POST'],
        name: 'api.v1.link.events',
        middleware: ['link.sign', 'throttle:bearer,120,60'],
    )]
    public function events(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $server = $this->linkServer($request);

            return app(LinkEvents::class)->receive($server, (array) ( $this->payload($request)['events'] ?? [] ));
        });
    }

    #[Route(
        uri: '/api/v1/link/players/{identity}',
        methods: ['GET'],
        name: 'api.v1.link.player',
        middleware: ['link.sign', 'throttle:bearer,240,60'],
        where: ['identity' => '[a-z][a-z0-9_]*:[^/]+'],
    )]
    public function player(FluteRequest $request, string $identity): JsonResponse
    {
        return $this->respond(function () use ($request, $identity): array {
            $server = $this->linkServer($request);
            $ref = app(LinkIdentity::class)->parseFor($server, rawurldecode($identity));
            $owner = app(LinkAccounts::class)->userFor($ref);
            $user = $owner !== null && app(LinkIdentity::class)->trustsAccount($server, $ref) ? $owner : null;

            $card = ['identity' => LinkIdentity::toWire($ref), 'linked' => $owner !== null, 'user_id' => $user?->id];
            if ($user !== null) {
                $card += [
                    'name' => $user->name,
                    'avatar' => (string) url($user->getAvatarUrl()),
                    'profile_url' => $user->profileUrlForViewer(),
                    'roles' => array_map(static fn(Role $role): array => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'color' => $role->color,
                        'priority' => $role->priority,
                    ], $user->getSortedRoles()),
                    'balance' => round($user->balance, 2),
                    'currency' => (string) config('lk.currency_view', ''),
                    'banned' => $user->isBlocked(),
                ];
            }

            foreach (app(SurfaceRegistry::class)->providersAs(
                SurfaceKeys::LINK_PROFILE_CONTRIBUTOR,
                LinkProfileContributor::class,
            ) as $contributor) {
                try {
                    $card += $contributor->contribute($server, $ref, $user);
                } catch (Throwable $e) {
                    logs()->warning('gamelink.profile.contributor_failed', [
                        'contributor' => $contributor::class,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return $card;
        });
    }

    #[Route(
        uri: '/api/v1/link/menu',
        methods: ['GET'],
        name: 'api.v1.link.menu',
        middleware: ['link.sign', 'throttle:bearer,240,60'],
    )]
    public function menu(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $server = $this->linkServer($request);
            $menu = app(LinkMenuService::class);
            if (!app(MenuOverrides::class)->enabled($server)) {
                return ['enabled' => false, 'version' => $menu->version(), 'root' => null];
            }

            $context = $this->menuContext(
                $server,
                app(LinkIdentity::class)->parseFor($server, (string) $request->query->get('identity', '')),
                (string) $request->query->get('name', ''),
                (string) $request->query->get('locale', ''),
            );

            return ['enabled' => true, 'version' => $menu->version(), 'root' => $menu->render($context)];
        });
    }

    #[Route(
        uri: '/api/v1/link/menu/action',
        methods: ['POST'],
        name: 'api.v1.link.menu.action',
        middleware: ['link.sign', 'throttle:bearer,120,60'],
    )]
    public function menuAction(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $server = $this->linkServer($request);
            if (!app(MenuOverrides::class)->enabled($server)) {
                throw ApiException::featureDisabled('The in-game menu is disabled for this server.');
            }

            $payload = $this->payload($request);
            $itemId = $payload['item_id'] ?? null;
            if (!is_string($itemId) || $itemId === '') {
                throw ApiException::badRequest('item_id is required.');
            }

            $context = $this->menuContext(
                $server,
                app(LinkIdentity::class)->parseFor($server, $payload['identity'] ?? null),
                (string) ( $payload['name'] ?? '' ),
                (string) ( $payload['locale'] ?? '' ),
            );

            return app(LinkMenuService::class)->dispatch($context, $itemId, (array) ( $payload['payload'] ?? [] ));
        });
    }
}
