<?php

declare(strict_types = 1);

namespace Flute\Core\Validator;

use Illuminate\Support\Arr;

/**
 * Dotted paths with a wildcard segment (`items.*.id`), as the validator's rules name fields.
 */
final class DotPattern
{
    /**
     * Whether the path leads somewhere: through a wildcard, one branch reaching the rest is enough.
     */
    public static function has(mixed $array, string $key, string $wild): bool
    {
        if (empty($array) || !Arr::accessible($array)) {
            return false;
        }

        if (Arr::exists($array, $key)) {
            return true;
        }

        $segments = explode('.', $key);

        foreach ($segments as $i => $segment) {
            if ($segment === $wild && !empty($array)) {
                if (( $i + 1 ) === count($segments)) {
                    return true;
                }

                if (Arr::accessible($array)) {
                    $rest = implode('.', array_slice($segments, $i + 1));

                    foreach ($array as $item) {
                        if (self::has($item, $rest, $wild)) {
                            return true;
                        }
                    }

                    return false;
                }
            }

            if (empty($array) || !Arr::accessible($array) || !Arr::exists($array, $segment)) {
                return false;
            }

            $array = $array[$segment];
        }

        return true;
    }

    /**
     * Every value the path reaches, keyed by its full dotted path.
     *
     * @return array<string, mixed>
     */
    public static function collate(mixed $array, string $key, string $wild): array
    {
        if (!str_contains($key, $wild)) {
            return Arr::has($array, $key) ? [$key => Arr::get($array, $key)] : [];
        }

        $prefix = '';
        $segments = explode('.', $key);

        while (( $segment = array_shift($segments) ) !== null) {
            if (!Arr::accessible($array)) {
                return [];
            }

            if ($segment === $wild) {
                $values = [];

                foreach (array_keys($array) as $name) {
                    foreach (self::collate($array, implode('.', [$name, ...$segments]), $wild) as $path => $value) {
                        $values[$prefix . $path] = $value;
                    }
                }

                return $values;
            }

            if (!Arr::exists($array, $segment)) {
                return [];
            }

            $array = $array[$segment];
            $prefix .= $segment . '.';
        }

        return [$key => $array];
    }
}
