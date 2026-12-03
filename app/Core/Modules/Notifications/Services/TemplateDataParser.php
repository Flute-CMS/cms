<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services;

use InvalidArgumentException;

class TemplateDataParser
{
    public function requiredString(array $templateData, string $field): string
    {
        $value = $templateData[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Template {$field} is required");
        }

        return $value;
    }

    public function keyForLog(array $templateData): string
    {
        $key = $templateData['key'] ?? null;

        return is_string($key) && $key !== '' ? $key : 'unknown';
    }

    public function optionalString(array $templateData, string $field): ?string
    {
        $value = $templateData[$field] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function optionalArray(array $templateData, string $field): ?array
    {
        $value = $templateData[$field] ?? null;

        return is_array($value) ? $value : null;
    }

    public function priority(mixed $priority): int
    {
        if (!is_int($priority) && !is_string($priority)) {
            return 100;
        }

        if (filter_var($priority, FILTER_VALIDATE_INT) === false) {
            return 100;
        }

        return max(0, (int) $priority);
    }
}
