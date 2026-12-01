<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Recipe\RecipeResolver;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;

/** The page-level half of the design gate: how many accent colours a page uses and how its painted blocks follow each other. */
final class PageRhythm
{
    private const RESET = ['key' => '', 'surface' => '', 'rhythm' => '', 'types' => []];

    /**
     * @param  list<array{type?: string, surface?: string, rhythm?: string, colors?: list<string>}> $sections
     * @return list<string>
     */
    public static function warnings(array $sections, string $accent = ''): array
    {
        return array_merge(self::accents($sections, $accent), self::runs($sections));
    }

    /** @return list<array{type: string, surface: string, rhythm: string, colors: list<string>}> */
    public static function rows(array $doc, SectionRegistry $registry, PresetRegistry $presets): array
    {
        $rows = [];

        foreach (is_array($doc['sections'] ?? null) ? $doc['sections'] : [] as $entry) {
            $type = is_array($entry) ? (string) ( $entry['type'] ?? '' ) : '';
            $class = $registry->get($type);

            if (!is_array($entry) || $class === null) {
                continue;
            }

            $style = RecipeResolver::values($entry, $class::axes(), $presets->presetValues($entry));

            $rows[] = [
                'type' => $type,
                'surface' => (string) ( $style[AxisSchema::SURFACE] ?? DesignGate::PLAIN ),
                'rhythm' => (string) ( $style[AxisSchema::RHYTHM] ?? '' ),
                'colors' => self::colors($class, is_array($entry['settings'] ?? null) ? $entry['settings'] : []),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>> $sections
     * @return list<string>
     */
    private static function accents(array $sections, string $accent): array
    {
        $colors = [];

        foreach ($sections as $section) {
            foreach (is_array($section['colors'] ?? null) ? $section['colors'] : [] as $color) {
                self::keep($colors, is_string($color) ? $color : '');
            }
        }

        self::keep($colors, $accent);

        if (count($colors) <= DesignGate::MAX_ACCENTS) {
            return [];
        }

        return [sprintf(
            '%d different accent colours on this page (%s) — at most %d, everything else should lean on the theme accent.',
            count($colors),
            implode(', ', array_keys($colors)),
            DesignGate::MAX_ACCENTS,
        )];
    }

    /**
     * @param  list<array<string, mixed>> $sections
     * @return list<string>
     */
    private static function runs(array $sections): array
    {
        $warnings = [];
        $run = self::RESET;

        foreach (array_merge(array_values($sections), [[]]) as $section) {
            $type = (string) ( $section['type'] ?? '' );
            $surface = (string) ( $section['surface'] ?? '' );
            $rhythm = (string) ( $section['rhythm'] ?? '' );
            $painted = $surface !== '' && $surface !== DesignGate::PLAIN;

            if ($painted && $run['types'] !== [] && $run['key'] === $surface . '/' . $rhythm) {
                $run['types'][] = $type;

                continue;
            }

            if (count($run['types']) >= DesignGate::RUN) {
                $warnings[] = sprintf(
                    '%s follow each other with the same surface=%s and rhythm=%s — change one of the two so the blocks read apart.',
                    implode(', ', $run['types']),
                    $run['surface'],
                    $run['rhythm'],
                );
            }

            $run = $painted
                ? ['key' => $surface . '/' . $rhythm, 'surface' => $surface, 'rhythm' => $rhythm, 'types' => [$type]]
                : self::RESET;
        }

        return $warnings;
    }

    /**
     * @param  class-string<\Flute\Core\Modules\Sections\Sections\Section> $class
     * @param  array<string, mixed>                                       $settings
     * @return list<string>
     */
    private static function colors(string $class, array $settings): array
    {
        $colors = [];

        foreach ($class::fields() as $field) {
            $value = $settings[$field->key()] ?? null;

            if ($field->type() === Field::COLOR && is_string($value) && trim($value) !== '') {
                $colors[] = $value;
            }
        }

        return $colors;
    }

    /** @param array<string, bool> $colors */
    private static function keep(array &$colors, string $value): void
    {
        $rgb = trim($value) === '' ? null : Contrast::rgb($value);

        if ($rgb !== null) {
            $colors[Contrast::hexOf($rgb)] = true;
        }
    }
}
