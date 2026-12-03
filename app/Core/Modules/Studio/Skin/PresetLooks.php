<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Modules\Studio\Presets\PresetRegistry;

/** The few colours of each preset its card in the Style tab draws a small page with. */
final class PresetLooks
{
    private const TOKENS = ['background', 'surface', 'foreground', 'muted', 'accent', 'accent.foreground'];

    /**
     * Each preset's page, card, text, muted text, accent and text-on-accent per scheme, as hex ('' when unreadable).
     *
     * @return array<string, array<string, list<string>>>
     */
    public static function of(PresetRegistry $presets, SkinResolver $resolver): array
    {
        $out = [];

        foreach ($presets->all() as $key => $preset) {
            $values = $resolver->resolve(SkinEditor::CORE, $preset->values, [], [])['values'];

            foreach (SkinSchema::SCHEMES as $scheme) {
                $out[(string) $key][$scheme] = array_map(static fn(string $token): string => self::hex(
                    SkinSchema::branch($values[$token] ?? null)[$scheme] ?? null,
                ), self::TOKENS);
            }
        }

        return $out;
    }

    private static function hex(mixed $value): string
    {
        $rgb = is_string($value) ? Contrast::rgb($value) : null;

        return $rgb === null
            ? ''
            : vsprintf('#%02x%02x%02x', array_map(static fn(float $channel): int => (int) round($channel * 255), $rgb));
    }
}
