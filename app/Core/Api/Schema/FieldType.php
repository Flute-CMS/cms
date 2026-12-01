<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Schema;

/**
 * Scalar and array kinds of an API field: they drive inbound coercion and the advertised JSON-schema type.
 */
enum FieldType: string
{
    case String = 'string';
    case Bool = 'bool';
    case Int = 'int';
    case Float = 'float';
    case Array = 'array';

    /**
     * Coerce a raw inbound value into this type. Strings 'true'/'false' and
     * numeric strings are understood so text transports (AI, form posts) behave
     * like the typed transports.
     */
    public function cast(mixed $value): mixed
    {
        return match ($this) {
            self::String => is_scalar($value) ? (string) $value : '',
            self::Bool => $this->castBool($value),
            self::Int => (int) $this->numeric($value),
            self::Float => (float) $this->numeric($value),
            self::Array => is_array($value) ? $value : [],
        };
    }

    /** JSON-schema primitive advertised to REST/AI clients. */
    public function jsonSchemaType(): string
    {
        return match ($this) {
            self::String => 'string',
            self::Bool => 'boolean',
            self::Int => 'integer',
            self::Float => 'number',
            self::Array => 'array',
        };
    }

    public function isScalar(): bool
    {
        return $this !== self::Array;
    }

    private function castBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if (strcasecmp($trimmed, 'true') === 0 || $trimmed === '1') {
                return true;
            }

            if (strcasecmp($trimmed, 'false') === 0 || $trimmed === '0' || $trimmed === '') {
                return false;
            }
        }

        return (bool) $value;
    }

    private function numeric(mixed $value): int|float|string
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $trimmed = is_string($value) ? trim($value) : $value;

        // @mago-expect lint:no-redundant-math — `+ 0` turns a numeric string into an int or a float.
        return is_numeric($trimmed) ? $trimmed + 0 : 0;
    }
}
