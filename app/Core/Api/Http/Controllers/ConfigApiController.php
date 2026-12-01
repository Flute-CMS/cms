<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\ApiRegistry;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldType;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Validator\FluteValidator;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * REST over managed config namespaces, Bearer-authenticated; scope is checked in each handler.
 * Sensitive keys are masked on read and refused on write by ApiRegistry::writeConfig().
 */
final class ConfigApiController extends ApiController
{
    #[Route(
        uri: '/api/v1/config',
        methods: ['GET'],
        name: 'api.v1.config.index',
        middleware: ['token', 'throttle:ip,120,60'],
    )]
    public function index(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $actor = $this->actor($request);
            $scopes = app(ScopeRegistry::class);
            $registry = app(ApiRegistry::class);

            $namespaces = [];
            foreach ($registry->configResources() as $resource) {
                if (!$scopes->satisfies($actor->scopes, $resource->name(), ScopeRegistry::READ)) {
                    continue;
                }

                $namespaces[] = [
                    'namespace' => $resource->namespace(),
                    'resource' => $resource->name(),
                    'title' => $resource->title(),
                    'fields' => array_map(static fn($f) => $f->toArray(), $resource->fields()),
                ];
            }

            return ApiResponse::ok($namespaces);
        });
    }

    #[Route(
        uri: '/api/v1/config/{namespace}',
        methods: ['GET'],
        name: 'api.v1.config.show',
        middleware: ['token', 'throttle:ip,120,60'],
    )]
    public function show(FluteRequest $request, string $namespace): JsonResponse
    {
        return $this->respond(function () use ($request, $namespace) {
            $resource = $this->resource($namespace);
            $this->requireScope($request, $resource->name(), ScopeRegistry::READ);

            $values = [];
            foreach ($resource->fields() as $field) {
                if (!$field->isReadable()) {
                    continue;
                }

                $values[$field->name] = $field->isSensitive() || $field->isLocked()
                    ? '•••'
                    : config($resource->dotKey($field->name));
            }

            return ApiResponse::ok(['namespace' => $namespace, 'values' => $values]);
        });
    }

    #[Route(
        uri: '/api/v1/config/{namespace}',
        methods: ['PATCH'],
        name: 'api.v1.config.update',
        middleware: ['token', 'throttle:ip,60,60'],
    )]
    public function update(FluteRequest $request, string $namespace): JsonResponse
    {
        return $this->respond(function () use ($request, $namespace) {
            $resource = $this->resource($namespace);
            $this->requireScope($request, $resource->name(), ScopeRegistry::WRITE);

            $payload = $this->payload($request);

            if ($payload === []) {
                throw ApiException::badRequest('Empty payload: provide at least one field to change.');
            }

            $this->requireFieldAbilities($request, $resource, $payload);
            $this->validatePayload($resource, $payload);

            $registry = app(ApiRegistry::class);
            $scopes = $this->actor($request)->scopes;
            foreach (array_keys($payload) as $name) {
                $field = $registry->assertWritable($resource->dotKey((string) $name));
                if ($field->isElevated() && !in_array(ScopeRegistry::SENSITIVE_CONFIG, $scopes, true)) {
                    throw ApiException::insufficientScope(ScopeRegistry::SENSITIVE_CONFIG);
                }
                // Only text has an empty value; null would turn a number into 0 past its min/max and a switch off.
                if ($payload[$name] === null && $field->type !== FieldType::String) {
                    throw ApiException::validationFailed([(string) $name => ['Must not be null.']]);
                }
            }
            $changed = [];

            foreach ($payload as $name => $value) {
                [$old, $new] = $registry->writeConfig($resource->dotKey((string) $name), $value, save: false);
                $changed[(string) $name] = $resource->field((string) $name)?->isSensitive()
                    ? ['old' => null, 'new' => null, 'masked' => true]
                    : ['old' => $old, 'new' => $new];
            }

            config()->saveOne($resource->namespace());
            $effects = $resource->afterWrite(array_keys($changed));

            return ApiResponse::ok(['namespace' => $namespace, 'changed' => $changed]
            + ( $effects !== [] ? ['effects' => $effects] : [] ));
        });
    }

    private function resource(string $namespace): AbstractConfigResource
    {
        $resource = app(ApiRegistry::class)->configResource($namespace);

        if ($resource === null) {
            throw ApiException::unknownResource('config.' . $namespace);
        }

        return $resource;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function validatePayload(AbstractConfigResource $resource, array $payload): void
    {
        $rules = [];
        foreach (array_keys($payload) as $name) {
            $field = $resource->field((string) $name);

            if ($field !== null && $field->isWritable() && $field->ruleString() !== null) {
                $rules[(string) $name] = $field->ruleString();
            }
        }

        if ($rules === []) {
            return;
        }

        $validator = app(FluteValidator::class);

        if (!$validator->validate($payload, $rules)) {
            throw ApiException::validationFailed($validator->getErrors()->all());
        }
    }
}
