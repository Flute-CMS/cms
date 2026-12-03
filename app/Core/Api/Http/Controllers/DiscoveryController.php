<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\ApiRegistry;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Self-describing entry point for the versioned API. Lists only the resources
 * and entity endpoints the calling key actually has read scope for — the catalog
 * doubles as least-privilege documentation.
 */
final class DiscoveryController extends ApiController
{
    #[Route(uri: '/api/v1', methods: ['GET'], name: 'api.v1.index', middleware: ['token', 'throttle:ip,120,60'])]
    public function index(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $actor = $this->actor($request);
            $scopes = app(ScopeRegistry::class);
            $registry = app(ApiRegistry::class);

            $config = [];
            foreach ($registry->configResources() as $resource) {
                if ($scopes->satisfies($actor->scopes, $resource->name(), ScopeRegistry::READ)) {
                    $config[] = $resource->namespace();
                }
            }

            $entities = [];
            foreach ($registry->entityResources() as $resource) {
                if ($scopes->satisfies($actor->scopes, $resource->name(), ScopeRegistry::READ)) {
                    $entities[] = $resource->name();
                }
            }

            return ApiResponse::ok([
                'version' => 'v1',
                'granted_scopes' => $actor->scopes,
                'config_namespaces' => $config,
                'resources' => $entities,
            ]);
        });
    }

    #[Route(
        uri: '/api/v1/resources',
        methods: ['GET'],
        name: 'api.v1.resources.index',
        middleware: ['token', 'throttle:ip,120,60'],
    )]
    public function resources(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $actor = $this->actor($request);
            $scopes = app(ScopeRegistry::class);

            $out = [];
            foreach (app(ApiRegistry::class)->entityResources() as $resource) {
                if (!$scopes->satisfies($actor->scopes, $resource->name(), ScopeRegistry::READ)) {
                    continue;
                }

                $out[] = [
                    'resource' => $resource->name(),
                    'title' => $resource->title(),
                    'filters' => $resource->filters(),
                    'sorts' => $resource->sorts(),
                    'fields' => array_map(static fn($f) => $f->toArray(), $resource->fields()),
                ];
            }

            return ApiResponse::ok($out);
        });
    }
}
