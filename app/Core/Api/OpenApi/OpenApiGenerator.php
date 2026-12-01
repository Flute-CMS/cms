<?php

declare(strict_types = 1);

namespace Flute\Core\Api\OpenApi;

use Flute\Core\Api\ApiRegistry;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Api\Scope\ScopeRegistry;

/**
 * OpenAPI 3.1 document for the whole /api/v1 surface, derived from the same ApiRegistry every transport reads.
 */
final class OpenApiGenerator
{
    /** @var list<string>|null null = show everything (public mode) */
    private ?array $grantedScopes = null;

    public function __construct(
        private ApiRegistry $registry,
        private AuthPaths $authPaths,
        private ScopeRegistry $scopes,
    ) {
    }

    /**
     * @param list<string>|null $grantedScopes when non-null, the document is
     *        limited to the entity resources those scopes may read — the same
     *        least-privilege view {@see \Flute\Core\Api\Http\Controllers\DiscoveryController}
     *        gives an API key. null renders the full surface (public mode only).
     * @return array<string, mixed>
     */
    public function generate(?array $grantedScopes = null): array
    {
        $this->grantedScopes = $grantedScopes;

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => (string) config('app.name', 'Flute') . ' API',
                'version' => 'v1',
                'description' =>
                    'Versioned REST API. Machine access uses an ApiKey (scopes); '
                        . 'user access uses a personal access token (abilities).',
            ],
            'servers' => [['url' => rtrim(url('/')->get(), '/')]],
            'security' => [['apiKey' => []]],
            'tags' => $this->tags(),
            'paths' => array_merge($this->authPaths->all(), $this->discoveryPaths(), $this->entityPaths()),
            'components' => [
                'securitySchemes' => $this->securitySchemes(),
                'schemas' => array_merge($this->envelopeSchemas(), $this->resourceSchemas()),
            ],
        ];
    }

    /**
     * The entity resources this document may expose. In keyed mode a resource is
     * dropped unless the caller holds its read scope, so an admin-only resource
     * never surfaces to a key that cannot read it.
     *
     * @return array<string, AbstractEntityResource>
     */
    private function visibleEntityResources(): array
    {
        $resources = $this->registry->entityResources();

        if ($this->grantedScopes === null) {
            return $resources;
        }

        return array_filter($resources, fn(AbstractEntityResource $r): bool => $this->scopes->satisfies(
            $this->grantedScopes,
            $r->name(),
            ScopeRegistry::READ,
        ));
    }

    /** @return list<array<string, string>> */
    private function tags(): array
    {
        $tags = [['name' => 'Auth'], ['name' => 'Discovery'], ['name' => 'Config']];

        foreach ($this->visibleEntityResources() as $resource) {
            $tags[] = ['name' => $resource->title()];
        }

        return $tags;
    }

    /** @return array<string, mixed> */
    private function securitySchemes(): array
    {
        return [
            'apiKey' => [
                'type' => 'http',
                'scheme' => 'bearer',
                'description' => 'Machine ApiKey. Access is gated by `<resource>:read|write` scopes.',
            ],
            'personalAccessToken' => [
                'type' => 'http',
                'scheme' => 'bearer',
                'description' => 'User personal access token (`flute_pat_…`). Gated by token abilities.',
            ],
            'session' => [
                'type' => 'apiKey',
                'in' => 'cookie',
                'name' => 'flute_session',
                'description' => 'Web session cookie — only for POST /auth/session/exchange.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function discoveryPaths(): array
    {
        $ok = ['200' => $this->envelopeResponse('A discovery document.')];
        $sec = [['apiKey' => []]];

        return [
            '/api/v1' => ['get' => $this->op('Discovery', 'API discovery', $ok, $sec)],
            '/api/v1/resources' => ['get' => $this->op('Discovery', 'List resources with fields', $ok, $sec)],
            '/api/v1/config' => ['get' => $this->op('Config', 'List managed config namespaces', $ok, $sec)],
            '/api/v1/config/{namespace}' => [
                'get' => $this->op('Config', 'Read a config namespace', $ok, $sec, [$this->pathParam('namespace')]),
                'patch' => $this->op('Config', 'Update config values', $ok, $sec, [$this->pathParam('namespace')]),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function entityPaths(): array
    {
        $paths = [];

        foreach ($this->visibleEntityResources() as $resource) {
            $name = $resource->name();
            $tag = $resource->title();
            $schemaRef = ['$ref' => '#/components/schemas/' . $this->schemaName($name)];
            $sec = [['apiKey' => []]];
            $idParam = $this->pathParam('id');

            $collection = [
                'get' => $this->op(
                    $tag,
                    "List {$name}",
                    [
                        '200' => $this->envelopeResponse("A page of {$name}.", $schemaRef, true),
                    ],
                    $sec,
                    $this->listParams(),
                ),
            ];

            if ($resource->allowsCreate()) {
                $collection['post'] = $this->op(
                    $tag,
                    "Create a {$name}",
                    [
                        '201' => $this->envelopeResponse("The created {$name}.", $schemaRef),
                    ],
                    $sec,
                    [],
                    $this->writeBody($name),
                );
            }

            $paths['/api/v1/' . $name] = $collection;

            $item = [
                'get' => $this->op(
                    $tag,
                    "Get a {$name}",
                    [
                        '200' => $this->envelopeResponse("The {$name}.", $schemaRef),
                        '404' => $this->envelopeResponse('Not found.'),
                    ],
                    $sec,
                    [$idParam],
                ),
            ];

            if ($resource->allowsUpdate()) {
                $item['patch'] = $this->op(
                    $tag,
                    "Update a {$name}",
                    [
                        '200' => $this->envelopeResponse("The updated {$name}.", $schemaRef),
                    ],
                    $sec,
                    [$idParam],
                    $this->writeBody($name),
                );
            }

            if ($resource->allowsDelete()) {
                $item['delete'] = $this->op(
                    $tag,
                    "Delete a {$name}",
                    [
                        '200' => $this->envelopeResponse('Deletion result.'),
                    ],
                    $sec,
                    [$idParam],
                );
            }

            $paths['/api/v1/' . $name . '/{id}'] = $item;
        }

        return $paths;
    }

    /** @return array<string, mixed> */
    private function resourceSchemas(): array
    {
        $schemas = [];

        foreach ($this->visibleEntityResources() as $resource) {
            $schemas[$this->schemaName($resource->name())] = $this->readSchema($resource);
            $schemas[$this->schemaName($resource->name()) . 'Write'] = $this->writeSchema($resource);
        }

        return $schemas;
    }

    /** @return array<string, mixed> */
    private function readSchema(AbstractEntityResource $resource): array
    {
        $properties = [];

        foreach ($resource->fields() as $field) {
            if (!$field->isReadable()) {
                continue;
            }

            $properties[$field->name] = $this->property($field);
        }

        return ['type' => 'object', 'properties' => $properties];
    }

    /** @return array<string, mixed> */
    private function writeSchema(AbstractEntityResource $resource): array
    {
        $properties = [];
        $required = [];

        foreach ($resource->fields() as $field) {
            if (!$field->isWritable()) {
                continue;
            }

            $properties[$field->name] = $this->property($field);

            if ($field->ruleString() !== null && str_contains($field->ruleString(), 'required')) {
                $required[] = $field->name;
            }
        }

        $schema = ['type' => 'object', 'properties' => $properties];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /** @return array<string, mixed> */
    private function property(FieldSpec $field): array
    {
        $schema = ['type' => $field->type->jsonSchemaType()];

        if ($field->description() !== null) {
            $schema['description'] = $field->description();
        }

        if ($field->isSensitive()) {
            $schema[$field->isWritable() ? 'writeOnly' : 'readOnly'] = true;
        }

        return $schema;
    }

    /** @return array<string, mixed> */
    private function envelopeSchemas(): array
    {
        return [
            'ApiError' => [
                'type' => 'object',
                'properties' => [
                    'code' => ['type' => 'string'],
                    'message' => ['type' => 'string'],
                    'details' => ['type' => 'object'],
                ],
            ],
            'ApiEnvelope' => [
                'type' => 'object',
                'properties' => [
                    'data' => ['description' => 'Payload on success, null on error.'],
                    'meta' => ['type' => 'object'],
                    'errors' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/ApiError']],
                ],
            ],
        ];
    }

    /**
     * @param array<int|string, mixed> $responses
     * @param list<array<string, mixed>> $security
     * @param list<array<string, mixed>> $parameters
     * @param array<string, mixed>|null $requestBody
     * @return array<string, mixed>
     */
    private function op(
        string $tag,
        string $summary,
        array $responses,
        array $security,
        array $parameters = [],
        ?array $requestBody = null,
    ): array {
        $op = ['tags' => [$tag], 'summary' => $summary, 'security' => $security, 'responses' => $responses];

        if ($parameters !== []) {
            $op['parameters'] = $parameters;
        }

        if ($requestBody !== null) {
            $op['requestBody'] = $requestBody;
        }

        return $op;
    }

    /**
     * @param array<string, mixed>|null $dataRef
     * @return array<string, mixed>
     */
    private function envelopeResponse(string $description, ?array $dataRef = null, bool $collection = false): array
    {
        $envelope = ['$ref' => '#/components/schemas/ApiEnvelope'];

        if ($dataRef !== null) {
            $data = $collection ? ['type' => 'array', 'items' => $dataRef] : $dataRef;
            $envelope = [
                'allOf' => [
                    ['$ref' => '#/components/schemas/ApiEnvelope'],
                    ['type' => 'object', 'properties' => ['data' => $data]],
                ],
            ];
        }

        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => $envelope]],
        ];
    }

    /** @return array<string, mixed> */
    private function writeBody(string $name): array
    {
        return [
            'required' => true,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/' . $this->schemaName($name) . 'Write'],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function pathParam(string $name): array
    {
        return ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
    }

    /** @return list<array<string, mixed>> */
    private function listParams(): array
    {
        return [
            ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
            [
                'name' => 'per_page',
                'in' => 'query',
                'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string']],
        ];
    }

    private function schemaName(string $resource): string
    {
        return str_replace([' ', '.', '-', '_'], '', ucwords($resource, ' .-_'));
    }
}
