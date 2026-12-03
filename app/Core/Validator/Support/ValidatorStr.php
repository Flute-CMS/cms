<?php

declare(strict_types = 1);

namespace Flute\Core\Validator\Support;

use Flute\Core\Validator\FluteValidator;
use InvalidArgumentException;

class ValidatorStr
{
    /**
     * @throws InvalidArgumentException
     */
    public static function wildOverlap(string $field, string $pattern): ?string
    {
        if (!str_contains($field, FluteValidator::WILD)) {
            return null;
        }

        $overlap = self::overlapLeft($field, $pattern);
        if ($overlap === false) {
            throw new InvalidArgumentException('Cannot match pattern (' . $pattern . ') to field (' . $field . ')');
        }

        return $overlap;
    }

    public static function relatedAttribute(?string $overlap, string $attribute, string $field): string
    {
        return $overlap === null ? $field : self::overlapLeftMerge($overlap, $attribute, $field);
    }

    /**
     * Does `$a` overlap with `$b` from the left-hand side.
     */
    public static function overlapLeft(string $a, string $b): string|false
    {
        if (empty($b)) {
            return false;
        }

        if ($a === $b) {
            return $b;
        }

        if (substr_count($a, '.') > substr_count($b, '.')) {
            return static::overlapLeft(substr($a, 0, (int) strrpos($a, '.')), $b);
        }

        return static::overlapLeft($a, substr($b, 0, (int) strrpos($b, '.')));
    }

    /**
     * Merge the overlap of pattern, field, and attribute.
     *
     * @param string $overlap    Str::overlapLeft of a pattern (foo.*.bar) and field (foo.*.bax)
     * @param string $attribute  Realised attribute name (foo.0.bar)
     * @param string $field      Field name (foo.*.bax)
     */
    public static function overlapLeftMerge(string $overlap, string $attribute, string $field): string
    {
        $overlap = explode('.', $overlap);
        $attribute = explode('.', $attribute);
        $field = explode('.', $field);

        for ($i = 0; $i < count($overlap); $i++) {
            $field[$i] = $attribute[$i];
        }

        return implode('.', $field);
    }
}
