<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Authorization\Policies\RolePolicy;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Http\ApiActor;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Roles over the REST API, gated by `admin.roles`; the `permissions` relation is omitted.
 */
final class RoleResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return Role::class;
    }

    public function name(): string
    {
        return 'roles';
    }

    public function title(): string
    {
        return 'Roles';
    }

    public function ability(): ?string
    {
        return 'admin.roles';
    }

    public function filters(): array
    {
        return ['name', 'priority', 'showIcon'];
    }

    public function sorts(): array
    {
        return ['id', 'name', 'priority'];
    }

    public function defaultSort(): string
    {
        return 'id';
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Role id'),
            FieldSpec::string('name')->writable()->rules('required|string'),
            FieldSpec::string('icon')->writable()->rules('nullable|string'),
            FieldSpec::string('color')->writable()->rules('nullable|string'),
            FieldSpec::int('priority')->writable()->rules('nullable|integer'),
            FieldSpec::bool('showIcon')->writable(),
            FieldSpec::string('createdAt')->describe('Read-only timestamp'),
            FieldSpec::string('updatedAt')->describe('Read-only timestamp'),
        ];
    }

    /**
     * The admin's role rules with the owner's rank: a role below it may be edited; moving or deleting one also takes
     * holding all of its permissions, and the new rank stays below the owner's.
     */
    public function authorizeWrite(ApiActor $actor, ActiveRecord $entity, ?array $payload): void
    {
        if (!$entity instanceof Role) {
            return;
        }

        $asked = $payload['priority'] ?? null;
        $moves = $payload === null || $asked !== null && (int) $asked !== $entity->priority;

        if (
            !$actor->outranks($entity->priority, $moves ? RolePolicy::permissionNames($entity) : [])
            || $asked !== null && $moves && !$actor->outranks((int) $asked)
        ) {
            throw ApiException::outranked('role');
        }
    }

    public function write(ActiveRecord $entity, callable $authorize, callable $write): mixed
    {
        try {
            return RoleRanks::write(
                $entity instanceof Role ? [$entity] : [],
                static function () use ($authorize): bool {
                    $authorize();

                    return true;
                },
                $write,
            );
        } catch (AccessDeniedHttpException) {
            // The role was deleted or given other permissions while the write waited for the lock.
            throw ApiException::outranked('role');
        }
    }

    /**
     * A new role takes a rank of its own: the one asked for, or (none or null) just above the default role, freed for it.
     * A new rank for an existing role is freed the same way, under the rank lock.
     */
    public function hydrate(ActiveRecord $entity, array $data): array
    {
        $before = $entity instanceof Role && isset($entity->id) ? $entity->priority : null;
        $applied = parent::hydrate($entity, $data);

        if (!$entity instanceof Role || $applied === []) {
            return $applied;
        }

        $asked = in_array('priority', $applied, true) ? $data['priority'] ?? null : null;

        if ($before === null) {
            $entity->priority = RoleRanks::place($asked === null ? null : $entity->priority);
        } elseif ($asked === null) {
            $entity->priority = $before;
        } elseif ($entity->priority !== $before) {
            RoleRanks::move($entity->id, $entity->priority);
        }

        return $applied;
    }
}
