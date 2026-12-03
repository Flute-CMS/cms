<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Modules\Sections\Recipe\RecipeSchema;
use Flute\Core\Modules\Sections\Renderer\BlockOverrideLocator;
use Flute\Core\Modules\Sections\Support\MotionSpec;
use Flute\Core\Modules\Sections\Support\VisibilityGate;

/** The variant and the optional keys of a known node, cleaned for `DocumentNormalizer`. */
final class NodeAttributes
{
    /** @param class-string<\Flute\Core\Modules\Sections\Sections\Section> $sectionClass */
    public static function variant(array $entry, string $sectionClass, string $path): string
    {
        $variant = DocumentNormalizer::text($entry['variant'] ?? 'default');

        if (
            in_array($variant, $sectionClass::variants(), true) || self::forkedVariant($sectionClass::key(), $variant)
        ) {
            return $variant;
        }

        // A fork removed under a stored page must not lock the page out of editing.
        if (function_exists('logs')) {
            logs('sections')->warning('sections.unknown_variant', ['path' => $path, 'variant' => $variant]);
        }

        return 'default';
    }

    /**
     * `system`, `visibility`, `motion`, `preset` and `overrides`, each only when set.
     *
     * @param class-string<\Flute\Core\Modules\Sections\Sections\Section> $sectionClass
     */
    public static function of(array $entry, string $sectionClass): array
    {
        return (
            self::systemOf($sectionClass)
            + self::visibilityOf($entry)
            + self::motionOf($entry)
            + self::recipeOf($entry, $sectionClass)
        );
    }

    /** A failing override store must neither break a write nor reset a real fork: keep the variant. */
    private static function forkedVariant(string $type, string $variant): bool
    {
        try {
            return BlockOverrideLocator::locate()?->knows($type, $variant) ?? false;
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs('sections')->warning('sections.override_variant_check_failed', [
                    'type' => $type,
                    'error' => $e->getMessage(),
                ]);
            }

            return true;
        }
    }

    private static function systemOf(string $sectionClass): array
    {
        return $sectionClass::meta()->system ? ['system' => true] : [];
    }

    private static function visibilityOf(array $entry): array
    {
        $raw = $entry['visibility'] ?? null;

        return is_array($raw) && $raw !== [] ? ['visibility' => VisibilityGate::normalize($raw)] : [];
    }

    private static function motionOf(array $entry): array
    {
        $motion = MotionSpec::normalize($entry['motion'] ?? null);

        return $motion === [] ? [] : ['motion' => $motion];
    }

    private static function recipeOf(array $entry, string $sectionClass): array
    {
        $clean = [];

        $preset = RecipeSchema::preset($entry['preset'] ?? null);
        if ($preset !== null) {
            $clean['preset'] = $preset;
        }

        $overrides = RecipeSchema::overrides(
            array_key_exists('overrides', $entry)
                ? $entry['overrides']
                : array_intersect_key($entry, array_flip([RecipeSchema::LAYOUT, RecipeSchema::STYLE])),
            $sectionClass::axes(),
        );
        if ($overrides !== []) {
            $clean['overrides'] = $overrides;
        }

        return $clean;
    }
}
