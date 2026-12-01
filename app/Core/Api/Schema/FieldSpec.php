<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Schema;

/**
 * One field of an API resource: the single description of a config key or entity column for every transport.
 *
 * Flags encode policy, not presentation:
 *  - sensitive: value is masked on read and can never be written through the API
 *    (secrets, API keys). A read transport shows `•••`.
 *  - locked: never writable for any reason, even by a boss actor (e.g. flute_key).
 *  - writable: may be changed through the API when the actor holds {@see ability}.
 * A field is readable unless {@see $hidden} is set.
 */
final class FieldSpec
{
    private bool $writable = false;

    private bool $sensitive = false;

    private bool $locked = false;

    private bool $hidden = false;

    private ?string $rules = null;

    private ?string $ability = null;

    private bool $elevated = false;

    private ?string $description = null;

    private function __construct(
        public readonly string $name,
        public readonly FieldType $type,
    ) {
    }

    public static function string(string $name): self
    {
        return new self($name, FieldType::String);
    }

    public static function bool(string $name): self
    {
        return new self($name, FieldType::Bool);
    }

    public static function int(string $name): self
    {
        return new self($name, FieldType::Int);
    }

    public static function float(string $name): self
    {
        return new self($name, FieldType::Float);
    }

    public static function array(string $name): self
    {
        return new self($name, FieldType::Array);
    }

    public function writable(): self
    {
        $this->writable = true;

        return $this;
    }

    public function sensitive(): self
    {
        $this->sensitive = true;
        $this->writable = false;

        return $this;
    }

    /** Never writable, even for admin.boss — hard invariant. */
    public function locked(): self
    {
        $this->locked = true;
        $this->writable = false;

        return $this;
    }

    /** Not serialized on read (internal-only field). */
    public function hidden(): self
    {
        $this->hidden = true;

        return $this;
    }

    /** Flute validator rule string, e.g. 'required|url' — used by write transports. */
    public function rules(string $rules): self
    {
        $this->rules = $rules;

        return $this;
    }

    /** Permission name required to write this field (falls back to the resource ability). */
    public function ability(string $ability): self
    {
        $this->ability = $ability;

        return $this;
    }

    /** The admin asks a confirmed login for it; a key writes it only with {@see \Flute\Core\Api\Scope\ScopeRegistry::SENSITIVE_CONFIG}. */
    public function elevated(): self
    {
        $this->elevated = true;

        return $this;
    }

    public function isElevated(): bool
    {
        return $this->elevated;
    }

    public function describe(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /** `->sensitive()->writable()` declares a write-only secret: accepted on write, never read back. */
    public function isWritable(): bool
    {
        return $this->writable && !$this->locked;
    }

    public function isSensitive(): bool
    {
        return $this->sensitive;
    }

    public function isLocked(): bool
    {
        return $this->locked;
    }

    public function isReadable(): bool
    {
        return !$this->hidden;
    }

    public function ruleString(): ?string
    {
        return $this->rules;
    }

    public function abilityName(): ?string
    {
        return $this->ability;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function cast(mixed $value): mixed
    {
        return $this->type->cast($value);
    }

    /** Field descriptor for docs / OpenAPI / the AI tool schema. */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type->jsonSchemaType(),
            'writable' => $this->isWritable(),
            'sensitive' => $this->sensitive,
            'locked' => $this->locked,
            'readable' => $this->isReadable(),
            'rules' => $this->rules,
            'ability' => $this->ability,
            'description' => $this->description,
        ];
    }
}
