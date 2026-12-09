<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resource;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\ORM\Select;
use DateTimeInterface;
use Flute\Core\Api\Contracts\ResourceInterface;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Http\ApiActor;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Projects a Cycle entity: serialization exposes only readable, non-sensitive fields; hydration writes only writable ones.
 */
abstract class AbstractEntityResource implements ResourceInterface
{
    /** @return class-string<ActiveRecord> */
    abstract public function entity(): string;

    public function ability(): ?string
    {
        return null;
    }

    /**
     * Create and delete are off by default: generic creation and removal skip domain logic (hashing, ledgers, cascades).
     */
    public function allowsCreate(): bool
    {
        return false;
    }

    public function allowsUpdate(): bool
    {
        return true;
    }

    public function allowsDelete(): bool
    {
        return false;
    }

    public function supportsWrite(): bool
    {
        return $this->allowsUpdate() || $this->allowsCreate() || $this->allowsDelete();
    }

    public function readAbility(): ?string
    {
        return $this->ability();
    }

    public function writeAbility(): ?string
    {
        return $this->ability();
    }

    /**
     * Column names allowed in list filters (?filter[name]=). Empty = no filtering.
     *
     * @return list<string>
     */
    public function filters(): array
    {
        return [];
    }

    /**
     * Column names allowed in ?sort=. Empty = only the default sort.
     *
     * @return list<string>
     */
    public function sorts(): array
    {
        return ['id'];
    }

    public function defaultSort(): string
    {
        return 'id';
    }

    /** @var array<string, FieldSpec>|null */
    private ?array $fieldMap = null;

    /** @return array<string, FieldSpec> */
    public function fieldMap(): array
    {
        if ($this->fieldMap === null) {
            $this->fieldMap = [];

            foreach ($this->fields() as $field) {
                $this->fieldMap[$field->name] = $field;
            }
        }

        return $this->fieldMap;
    }

    public function field(string $name): ?FieldSpec
    {
        return $this->fieldMap()[$name] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(ActiveRecord $entity): array
    {
        $out = [];

        foreach ($this->fieldMap() as $name => $field) {
            if (!$field->isReadable() || $field->isSensitive()) {
                continue;
            }

            // A field the resource computes itself (a link, a list) is not a property: the ORM proxy would warn.
            $out[$name] = property_exists($entity, $name) ? $entity->{$name} ?? null : null;
        }

        return $out;
    }

    /**
     * Refuse an update ($payload) or a delete (null) of $entity that $actor may not make; runs before hydrate().
     *
     * @param array<string, mixed>|null $payload
     *
     * @throws ApiException
     */
    public function authorizeWrite(ApiActor $actor, ActiveRecord $entity, ?array $payload): void
    {
    }

    /**
     * Runs an update or a delete of `$entity`: `$authorize` (the {@see authorizeWrite()} call), then `$write`. A resource
     * whose rule reads ranks runs both under the rank lock, with the entity's rank read again.
     *
     * @template T
     * @param callable(): void $authorize
     * @param callable(): T $write
     * @return T
     */
    public function write(ActiveRecord $entity, callable $authorize, callable $write): mixed
    {
        $authorize();

        return $write();
    }

    /**
     * Apply an inbound payload to an entity, writing ONLY writable fields after
     * type coercion. Unknown or read-only keys are ignored (not an error) so
     * partial updates are natural; the guard is that nothing outside the
     * writable allow-list is ever touched.
     *
     * @param array<string, mixed> $data
     * @return list<string> the field names actually applied
     */
    public function hydrate(ActiveRecord $entity, array $data): array
    {
        $applied = [];

        foreach ($data as $key => $value) {
            $field = $this->field((string) $key);

            if ($field === null || !$field->isWritable()) {
                continue;
            }

            $entity->{$field->name} = self::valueFor($entity, $field, $value);
            $applied[] = $field->name;
        }

        return $applied;
    }

    /** The wire type alone cannot fill a nullable or date property: null and date strings follow the property. */
    private static function valueFor(ActiveRecord $entity, FieldSpec $field, mixed $value): mixed
    {
        $type = property_exists($entity, $field->name)
            ? ( new ReflectionProperty($entity, $field->name) )->getType()
            : null;
        if (!$type instanceof ReflectionNamedType) {
            return $field->cast($value);
        }
        if ($type->allowsNull() && ( $value === null || $value === '' && !$type->isBuiltin() )) {
            return null;
        }
        if (is_a($type->getName(), DateTimeInterface::class, true)) {
            $date = is_string($value) && trim($value) !== '' ? date_create_immutable($value) : false;
            if ($date === false) {
                throw ApiException::validationFailed([$field->name => ['Must be a date.']]);
            }

            return $date;
        }

        return $field->cast($value);
    }

    /**
     * Validation rule set for the writable fields present in a payload, keyed by
     * field name — consumed by the REST controller's FluteValidator pass.
     *
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    public function rulesFor(array $data): array
    {
        $rules = [];

        foreach (array_keys($data) as $key) {
            $field = $this->field((string) $key);

            if ($field !== null && $field->isWritable() && $field->ruleString() !== null) {
                $rules[$field->name] = $field->ruleString();
            }
        }

        return $rules;
    }

    /**
     * Narrows what the API may see of the entity at all — the list, its total and a record
     * asked by id (show, update, delete): `return $select->where('listed', true);`.
     *
     * @param Select<ActiveRecord> $select
     * @return Select<ActiveRecord>
     */
    protected function constrain(Select $select): Select
    {
        return $select;
    }

    /**
     * The entity's query, already narrowed by {@see constrain()}. Every read of the resource starts here.
     *
     * @return Select<ActiveRecord>
     */
    public function select()
    {
        return $this->constrain($this->entity()::query());
    }

    public function findOrFail(int|string $id): ActiveRecord
    {
        $entity = $this->select()->wherePK($id)->fetchOne();

        if ($entity === null) {
            throw ApiException::notFound($this->name(), $id);
        }

        return $entity;
    }

    public function label(): string
    {
        return $this->title();
    }
}
