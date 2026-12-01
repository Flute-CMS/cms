<?php

declare(strict_types = 1);

namespace Flute\Core\Api;

use Flute\Core\Api\Auth\TokenAbilityRegistry;
use Flute\Core\Api\Contracts\ResourceInterface;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Scope\ScopeRegistry;

/**
 * Public SDK facade for the REST API; resolve it with the api() helper from a module's boot().
 * Registering a resource is enough: the entity controller serves its CRUD, and scopes and the catalogue pick it up.
 * Non-CRUD endpoints: a module controller extending ApiController with #[Route] attributes (auto-scanned).
 */
final class ApiManager
{
    public function __construct(
        private ApiRegistry $registry,
        private ScopeRegistry $scopes,
        private TokenAbilityRegistry $abilities,
    ) {
    }

    /**
     * Register one REST resource (entity or config). Chainable.
     *
     * @param ResourceInterface|class-string<ResourceInterface> $resource
     */
    public function resource(ResourceInterface|string $resource): self
    {
        $this->registry->register($resource);

        return $this;
    }

    /**
     * @param iterable<ResourceInterface|class-string<ResourceInterface>> $resources
     */
    public function resources(iterable $resources): self
    {
        foreach ($resources as $resource) {
            $this->registry->register($resource);
        }

        return $this;
    }

    /**
     * Register a custom user personal-access-token ability. Chainable.
     * `$implicit = false`: only tokens that name it get it (e.g. tokens a module mints for one client).
     */
    public function ability(string $ability, string $title, bool $implicit = true): self
    {
        $this->abilities->register($ability, $title, $implicit);

        return $this;
    }

    public function registry(): ApiRegistry
    {
        return $this->registry;
    }

    public function scopes(): ScopeRegistry
    {
        return $this->scopes;
    }

    public function tokenAbilities(): TokenAbilityRegistry
    {
        return $this->abilities;
    }

    /**
     * Build a success envelope for a module controller.
     *
     * @param array<string, mixed> $meta
     */
    public function ok(mixed $data, array $meta = [], int $status = 200): ApiResponse
    {
        return ApiResponse::ok($data, $meta, $status);
    }

    /**
     * Build an error envelope for a module controller.
     *
     * @param array<string, mixed> $details
     */
    public function error(string $code, string $message, int $status = 400, array $details = []): ApiResponse
    {
        return ApiResponse::error($code, $message, $status, $details);
    }
}
