<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Database\Exception\StatementException\ConstrainException;
use Flute\Core\Api\ApiRegistry;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Query\ResourceQuery;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Validator\FluteValidator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

/**
 * Generic REST over entity resources. The resource is a runtime path segment, so
 * scope is enforced in-handler. Reads serialize only readable, non-sensitive
 * fields; writes hydrate ONLY the writable allow-list (no mass-assignment) after
 * rule validation. Reserved names (config/resources discovery paths) 404 here.
 */
final class ResourceApiController extends ApiController
{
    private const RESERVED = ['config', 'resources', 'auth', 'docs', 'openapi.json', 'webhooks', 'actions'];

    #[Route(
        uri: '/api/v1/{resource}',
        methods: ['GET'],
        name: 'api.v1.resource.index',
        middleware: ['token', 'throttle:ip,120,60'],
    )]
    public function index(FluteRequest $request, string $resource): JsonResponse
    {
        return $this->respond(function () use ($request, $resource) {
            $res = $this->resource($resource);
            $this->requireScope($request, $res->name(), ScopeRegistry::READ);

            $result = app(ResourceQuery::class)->run($res, $request->query->all());

            return ApiResponse::ok($result['data'], $result['meta']);
        });
    }

    #[Route(
        uri: '/api/v1/{resource}/{id}',
        methods: ['GET'],
        name: 'api.v1.resource.show',
        middleware: ['token', 'throttle:ip,120,60'],
    )]
    public function show(FluteRequest $request, string $resource, string $id): JsonResponse
    {
        return $this->respond(function () use ($request, $resource, $id) {
            $res = $this->resource($resource);
            $this->requireScope($request, $res->name(), ScopeRegistry::READ);

            return ApiResponse::ok($res->serialize($res->findOrFail($id)));
        });
    }

    #[Route(
        uri: '/api/v1/{resource}',
        methods: ['POST'],
        name: 'api.v1.resource.store',
        middleware: ['token', 'throttle:ip,60,60', 'idempotency'],
    )]
    public function store(FluteRequest $request, string $resource): JsonResponse
    {
        return $this->respond(function () use ($request, $resource) {
            $res = $this->resource($resource);
            $this->requireScope($request, $res->name(), ScopeRegistry::WRITE);

            if (!$res->allowsCreate()) {
                throw ApiException::methodNotAllowed($res->name(), 'create');
            }

            $payload = $this->payload($request);
            $this->requireFieldAbilities($request, $res, $payload);
            $this->validatePayload($res, $payload);

            $entity = $res->entity()::make([]);
            $applied = $res->hydrate($entity, $payload);

            if ($applied === []) {
                throw ApiException::badRequest('No writable fields supplied.');
            }

            self::save($entity);

            return ApiResponse::ok($res->serialize($entity), [], 201);
        });
    }

    #[Route(
        uri: '/api/v1/{resource}/{id}',
        methods: ['PATCH'],
        name: 'api.v1.resource.update',
        middleware: ['token', 'throttle:ip,60,60', 'idempotency'],
    )]
    public function update(FluteRequest $request, string $resource, string $id): JsonResponse
    {
        return $this->respond(function () use ($request, $resource, $id) {
            $res = $this->resource($resource);
            $this->requireScope($request, $res->name(), ScopeRegistry::WRITE);

            if (!$res->allowsUpdate()) {
                throw ApiException::methodNotAllowed($res->name(), 'update');
            }

            $payload = $this->payload($request);
            $this->requireFieldAbilities($request, $res, $payload);
            $this->validatePayload($res, $payload);

            $entity = $res->findOrFail($id);
            $actor = $this->actor($request);
            $res->write(
                $entity,
                static fn() => $res->authorizeWrite($actor, $entity, $payload),
                static function () use ($res, $entity, $payload): void {
                    if ($res->hydrate($entity, $payload) === []) {
                        throw ApiException::badRequest('No writable fields supplied.');
                    }

                    self::save($entity);
                },
            );

            return ApiResponse::ok($res->serialize($entity));
        });
    }

    #[Route(
        uri: '/api/v1/{resource}/{id}',
        methods: ['DELETE'],
        name: 'api.v1.resource.destroy',
        middleware: ['token', 'throttle:ip,60,60', 'idempotency'],
    )]
    public function destroy(FluteRequest $request, string $resource, string $id): JsonResponse
    {
        return $this->respond(function () use ($request, $resource, $id) {
            $res = $this->resource($resource);
            $this->requireScope($request, $res->name(), ScopeRegistry::WRITE);

            if (!$res->allowsDelete()) {
                throw ApiException::methodNotAllowed($res->name(), 'delete');
            }

            $entity = $res->findOrFail($id);
            $actor = $this->actor($request);
            $res->write(
                $entity,
                static fn() => $res->authorizeWrite($actor, $entity, null),
                static fn() => $entity->delete(),
            );

            return ApiResponse::ok(['deleted' => true, 'id' => $id]);
        });
    }

    /** A taken unique value (a login, an address) is the caller's mistake, not a server error. */
    private static function save(ActiveRecord $entity): void
    {
        try {
            $entity->saveOrFail();
        } catch (Throwable $e) {
            for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof ConstrainException) {
                    throw ApiException::validationFailed(['record' => ['Conflicts with an existing record.']]);
                }
            }

            throw $e;
        }
    }

    private function resource(string $name): AbstractEntityResource
    {
        if (in_array($name, self::RESERVED, true)) {
            throw ApiException::unknownResource($name);
        }

        $resource = app(ApiRegistry::class)->entityResource($name);

        if ($resource === null) {
            throw ApiException::unknownResource($name);
        }

        return $resource;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function validatePayload(AbstractEntityResource $resource, array $payload): void
    {
        $rules = $resource->rulesFor($payload);

        if ($rules === []) {
            return;
        }

        $validator = app(FluteValidator::class);

        if (!$validator->validate($payload, $rules)) {
            throw ApiException::validationFailed($validator->getErrors()->all());
        }
    }
}
