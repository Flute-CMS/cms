<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Key to value rows, posted as `name[i][key]` / `name[i][value]`; read back with {@see self::parse()}.
 */
final class KeyValue extends Field
{
    public function fieldType(): string
    {
        return 'field-keyvalue';
    }

    public function spare(int $rows): static
    {
        return $this->prop('spare', max(1, $rows));
    }

    /**
     * Posted rows to flat map: empty keys dropped; numeric and bool strings are coerced, the rest stays a string.
     *
     * @return array<string, scalar>
     */
    public static function parse(mixed $rows): array
    {
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $key = is_array($row) ? trim((string) ( $row['key'] ?? '' )) : '';
            if ($key === '') {
                continue;
            }

            $value = trim((string) ( $row['value'] ?? '' ));
            $out[$key] = match (true) {
                $value === 'true' => true,
                $value === 'false' => false,
                preg_match('/^-?\d{1,15}$/', $value) === 1 => (int) $value,
                is_numeric($value) => (float) $value,
                default => $value,
            };
        }

        return $out;
    }
}
