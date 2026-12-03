<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form;

/**
 * Normalized form-value hash for dirty tracking: order-independent, so re-rendering never looks dirty.
 */
final class FormSnapshot
{
    /**
     * @param array<string, mixed> $values normalized values
     */
    private function __construct(
        private array $values,
    ) {
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function from(array $values): self
    {
        return new self(self::normalize($values));
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return $this->values;
    }

    public function hash(): string
    {
        return hash('sha256', json_encode($this->values, JSON_THROW_ON_ERROR));
    }

    public function equals(FormSnapshot $other): bool
    {
        return hash_equals($this->hash(), $other->hash());
    }

    /**
     * @param array<string, mixed> $values
     */
    public function matches(array $values): bool
    {
        return $this->equals(self::from($values));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function normalize(array $values): array
    {
        ksort($values);

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::normalize(self::stringKeyArray($value));
            } elseif (is_string($value)) {
                $values[$key] = trim($value);
            }
        }

        return $values;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, mixed>
     */
    private static function stringKeyArray(array $values): array
    {
        $out = [];

        foreach ($values as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
