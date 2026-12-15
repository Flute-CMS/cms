<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resource;

use Flute\Core\Api\Contracts\ResourceInterface;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Projects one config namespace: its field list is the authoritative set of keys readable and writable via the API.
 * Field names are the dot-path after the namespace, e.g. `registration.confirm_email` in `auth`.
 */
abstract class AbstractConfigResource implements ResourceInterface
{
    /** Top-level config file/namespace, e.g. 'app' → config/app.php. */
    abstract public function namespace(): string;

    public function name(): string
    {
        return 'config.' . $this->namespace();
    }

    public function title(): string
    {
        return ucfirst($this->namespace()) . ' configuration';
    }

    public function ability(): ?string
    {
        return null;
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
     * Side effects after a successful API write (the values are already saved).
     *
     * @param list<string> $changedFields
     * @return array<string, mixed> machine-readable effects echoed as `effects` in the response
     */
    public function afterWrite(array $changedFields): array
    {
        return [];
    }

    public function supportsWrite(): bool
    {
        foreach ($this->fields() as $field) {
            if ($field->isWritable()) {
                return true;
            }
        }

        return false;
    }

    /** @var array<string, FieldSpec>|null */
    private ?array $fieldMap = null;

    /**
     * Field indexed by name, memoised.
     *
     * @return array<string, FieldSpec>
     */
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

    /** Fully-qualified dot key for a field, e.g. 'app.maintenance_mode'. */
    public function dotKey(string $name): string
    {
        return $this->namespace() . '.' . $name;
    }

    public function label(): string
    {
        return $this->title();
    }
}
