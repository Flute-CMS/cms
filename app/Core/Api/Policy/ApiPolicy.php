<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Policy;

use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Http\ApiActor;

/**
 * Ability resolution for an API operation, uniform across who is acting: a
 * Bearer {@see ApiActor} (REST) or the logged-in user() (AI panel / admin).
 * Field ability overrides the resource ability; a null ability means the field
 * inherits the transport-level guard and is allowed here.
 */
final class ApiPolicy
{
    public function allows(?ApiActor $actor, ?string $resourceAbility, FieldSpec $field): bool
    {
        $ability = $field->abilityName() ?? $resourceAbility;

        if ($ability === null) {
            return true;
        }

        if ($actor !== null) {
            return $actor->hasPermission($ability);
        }

        return user()->can($ability);
    }
}
