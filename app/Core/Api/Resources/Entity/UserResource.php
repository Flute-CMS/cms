<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\User;
use Flute\Core\Http\ApiActor;

/**
 * Users over the REST API, gated by `admin.users`; PII and credentials are never serialized or writable.
 * `balance` is read-only: money moves only through the ledger.
 */
final class UserResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return User::class;
    }

    public function name(): string
    {
        return 'users';
    }

    public function title(): string
    {
        return 'Users';
    }

    public function ability(): ?string
    {
        return 'admin.users';
    }

    public function filters(): array
    {
        return ['name', 'login', 'verified', 'approved', 'hidden'];
    }

    public function sorts(): array
    {
        return ['id', 'name', 'balance'];
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('User id'),
            FieldSpec::string('name')->writable()->rules('required|string'),
            FieldSpec::string('login')->writable()->rules('nullable|string'),
            FieldSpec::string('uri')->writable()->rules('nullable|string'),
            FieldSpec::string('avatar')->writable()->rules('nullable|string'),
            FieldSpec::string('banner')->writable()->rules('nullable|string'),
            FieldSpec::bool('verified')->writable()->ability('admin.boss'),
            FieldSpec::bool('approved')->writable()->ability('admin.boss'),
            FieldSpec::bool('hidden')->writable(),
            FieldSpec::float('balance')->describe('Read-only: moves via the ledger'),
            FieldSpec::string('email')->sensitive()->describe('PII — not exposed via API'),
            FieldSpec::string('password')->hidden(),
            FieldSpec::string('pendingEmail')->hidden(),
        ];
    }

    /** As in the admin (`canEditUser`), with the owner's rank: their own account, or one they outrank and whose permissions they hold. */
    public function authorizeWrite(ApiActor $actor, ActiveRecord $entity, ?array $payload): void
    {
        if (!$entity instanceof User || $actor->ownerId !== null && $entity->id === $actor->ownerId) {
            return;
        }

        $held = array_map(static fn($permission): string => (string) $permission->name, $entity->getPermissions());

        if (!$actor->outranks(user()->getHighestPriority($entity), $held)) {
            throw ApiException::outranked('account');
        }
    }
}
