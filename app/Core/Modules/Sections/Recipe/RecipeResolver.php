<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Recipe;

final class RecipeResolver
{
    public static function style(array $entry, ?array $allowed = null, array $presetValues = []): array
    {
        return AxisSchema::validate(
            array_replace(RecipeSchema::flatten($presetValues), RecipeSchema::flatten($entry['overrides'] ?? null)),
            $allowed,
        );
    }

    public static function values(array $entry, ?array $allowed = null, array $presetValues = []): array
    {
        return AxisSchema::resolve(
            self::style($entry, $allowed, $presetValues),
            $allowed ?? AxisSchema::keys(),
            is_array($entry['settings'] ?? null) ? $entry['settings'] : [],
            is_array($entry['context'] ?? null) ? $entry['context'] : [],
        );
    }

    public static function without(mixed $overrides, string $axis): array
    {
        $flat = RecipeSchema::flatten($overrides);
        unset($flat[$axis]);

        return RecipeSchema::overrides($flat);
    }
}
