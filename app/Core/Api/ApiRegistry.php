<?php

declare(strict_types = 1);

namespace Flute\Core\Api;

use Flute\Core\Api\Contracts\ResourceInterface;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Support\Concerns\DefersRegistration;

/**
 * The single source of truth for the API surface; every transport reads the same resource map.
 *
 * Config namespaces: the guard rules (writable, locked, sensitive, scalar) live here, in one place.
 */
final class ApiRegistry
{
    use DefersRegistration;

    /** @var array<string, ResourceInterface> name => resource */
    private array $resources = [];

    /** @var array<string, AbstractConfigResource> namespace => resource */
    private array $configByNamespace = [];

    /** @param ResourceInterface|class-string<ResourceInterface> $resource */
    public function register(ResourceInterface|string $resource): void
    {
        $this->defer($resource, $this->admit(...));
    }

    private function admit(ResourceInterface $resource): void
    {
        $this->resources[$resource->name()] = $resource;

        if ($resource instanceof AbstractConfigResource) {
            $this->configByNamespace[$resource->namespace()] = $resource;
        }
    }

    /** @return array<string, ResourceInterface> */
    private function registered(): array
    {
        $this->settle($this->admit(...));

        return $this->resources;
    }

    /** @return array<string, AbstractConfigResource> */
    private function registeredConfig(): array
    {
        $this->settle($this->admit(...));

        return $this->configByNamespace;
    }

    /** @return array<string, ResourceInterface> */
    public function all(): array
    {
        return $this->registered();
    }

    public function has(string $name): bool
    {
        return isset($this->registered()[$name]);
    }

    public function get(string $name): ?ResourceInterface
    {
        return $this->registered()[$name] ?? null;
    }

    /** @deprecated use get() */
    public function find(string $name): ?ResourceInterface
    {
        return $this->get($name);
    }

    /** @return array<string, AbstractEntityResource> */
    public function entityResources(): array
    {
        return array_filter(
            $this->registered(),
            static fn(ResourceInterface $r): bool => $r instanceof AbstractEntityResource,
        );
    }

    public function entityResource(string $name): ?AbstractEntityResource
    {
        $resource = $this->registered()[$name] ?? null;

        return $resource instanceof AbstractEntityResource ? $resource : null;
    }

    /** @return array<string, AbstractConfigResource> */
    public function configResources(): array
    {
        return $this->registeredConfig();
    }

    /** True once a config namespace is modelled — it then becomes an authoritative allow-list. */
    public function managesConfig(string $namespace): bool
    {
        return isset($this->registeredConfig()[$namespace]);
    }

    public function configResource(string $namespace): ?AbstractConfigResource
    {
        return $this->registeredConfig()[$namespace] ?? null;
    }

    /** Resolve the field behind a full dot key, e.g. 'app.maintenance_mode'. */
    public function configField(string $dotKey): ?FieldSpec
    {
        [$namespace, $name] = $this->splitDotKey($dotKey);

        if ($name === null) {
            return null;
        }

        return $this->configResource($namespace)?->field($name);
    }

    /**
     * Change a managed config value through the API contract. Only call after
     * {@see managesConfig()} returned true for the namespace.
     *
     * @return array{0: mixed, 1: mixed} [old, new]
     * @throws ApiException when the key is unknown, read-only, sensitive or non-scalar
     */
    public function writeConfig(string $dotKey, mixed $rawValue, bool $save = true): array
    {
        $field = $this->assertWritable($dotKey);
        $old = config($dotKey, null);
        $new = $field->cast($rawValue);

        config()->set($dotKey, $new);
        if ($save) {
            config()->saveOne($this->splitDotKey($dotKey)[0]);
        }

        return [$old, $new];
    }

    /** Every check of {@see writeConfig()} short of writing, so a batch can be refused before its first key lands. */
    public function assertWritable(string $dotKey): FieldSpec
    {
        $field = $this->configField($dotKey);

        if ($field === null) {
            throw ApiException::unknownField($dotKey);
        }

        // A sensitive field is refused unless explicitly declared writable (a write-only secret).
        if ($field->isLocked() || $field->isSensitive() && !$field->isWritable()) {
            throw ApiException::sensitive($dotKey);
        }

        if (!$field->isWritable()) {
            throw ApiException::notWritable($dotKey);
        }

        $old = config($dotKey, null);

        if ($old !== null && !is_scalar($old)) {
            throw ApiException::unsupportedValue($dotKey);
        }

        return $field;
    }

    /**
     * @return array{0: string, 1: string|null} [namespace, remainder]
     */
    private function splitDotKey(string $dotKey): array
    {
        $parts = explode('.', $dotKey, 2);

        return [$parts[0], $parts[1] ?? null];
    }
}
