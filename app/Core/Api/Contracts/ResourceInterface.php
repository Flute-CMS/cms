<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Contracts;

use Flute\Core\Api\Schema\FieldSpec;

/**
 * A transport-agnostic, policy-guarded projection of a config namespace or an entity.
 */
interface ResourceInterface
{
    /** Stable machine name, e.g. 'config.app' or 'users'. */
    public function name(): string;

    /** English name for OpenAPI and discovery. */
    public function title(): string;

    /**
     * @return list<FieldSpec>
     */
    public function fields(): array;

    /**
     * Default permission required to touch this resource. Individual fields may
     * override it via {@see FieldSpec::ability()}. Null = inherit the transport
     * guard (e.g. the route middleware / AI panel gate).
     */
    public function ability(): ?string;

    /**
     * Permission a key creator must hold to grant this resource's read scope
     * (`<name>:read`). Defaults to {@see ability()}.
     */
    public function readAbility(): ?string;

    /**
     * Permission a key creator must hold to grant this resource's write scope
     * (`<name>:write`). Defaults to {@see ability()}.
     */
    public function writeAbility(): ?string;

    public function supportsWrite(): bool;
}
