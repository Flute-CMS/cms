<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;

final class DesignGate
{
    public const TEXT = 4.5;

    public const SECONDARY = 3.0;

    public const UI = 3.0;

    public const APCA_TEXT = 60.0;

    public const APCA_SECONDARY = 45.0;

    public const MAX_ACCENTS = 2;

    public const MAX_FAMILIES = 2;

    public const RUN = 2;

    public const PLAIN = 'none';

    public const ACCENT = 'accent';

    public const INK = 'accent.foreground';

    public const PAPER = 'background';

    public const PAIRS = [
        ['foreground', self::PAPER, self::TEXT, self::APCA_TEXT],
        [self::INK, self::ACCENT, self::TEXT, self::APCA_TEXT],
        ['muted', self::PAPER, self::SECONDARY, self::APCA_SECONDARY],
        [self::ACCENT, self::PAPER, self::UI, 0.0],
    ];

    public const TIERS = [self::INK => self::TEXT, self::PAPER => self::UI];

    /**
     * @param  array<string, mixed>   $values
     * @param  array<string, ?string> $fonts
     * @param  ?list<string>          $fixable
     * @return array{accent: array<string, string>, fixes: list<string>, warnings: list<string>}
     */
    public static function skin(array $values, array $fonts = [], ?array $fixable = null): array
    {
        $canonical = SkinSchema::canonical($values);
        $fixable ??= SkinSchema::SCHEMES;
        $accent = [];
        $fixes = [];
        $warnings = [];

        foreach (SkinSchema::SCHEMES as $scheme) {
            $shade = self::shade($canonical, $scheme);
            $repair = in_array($scheme, $fixable, true) ? self::repair($shade, $scheme) : null;

            if ($repair !== null) {
                $accent[$scheme] = $repair['value'];
                $shade[self::ACCENT] = $repair['value'];
                $fixes[] = $repair['note'];
            }

            $warnings = array_merge($warnings, self::pairs($shade, $scheme));
        }

        return [
            'accent' => $accent,
            'fixes' => $fixes,
            'warnings' => array_merge($warnings, self::fonts($canonical, $fonts)),
        ];
    }

    /**
     * Every PAIRS pair below its WCAG ratio, per scheme; `fix` = the accent the repair would set when the accent is in the pair.
     *
     * @param  array<string, mixed> $values
     * @return list<array{scheme: string, ink: string, paper: string, ratio: float, target: float, fix: ?string}>
     */
    public static function contrast(array $values): array
    {
        $canonical = SkinSchema::canonical($values);
        $repair = self::skin($values)['accent'];
        $out = [];

        foreach (SkinSchema::SCHEMES as $scheme) {
            $shade = self::shade($canonical, $scheme);

            foreach (self::PAIRS as [$ink, $paper, $target]) {
                $ratio = isset($shade[$ink], $shade[$paper]) ? Contrast::ratio($shade[$ink], $shade[$paper]) : null;

                if ($ratio === null || $ratio >= $target) {
                    continue;
                }

                $out[] = [
                    'scheme' => $scheme,
                    'ink' => $ink,
                    'paper' => $paper,
                    'ratio' => $ratio,
                    'target' => (float) $target,
                    'fix' => in_array(self::ACCENT, [$ink, $paper], true) ? $repair[$scheme] ?? null : null,
                ];
            }
        }

        return $out;
    }

    /**
     * Too many accent colours or painted blocks of one look in a row ({@see PageRhythm}).
     *
     * @param  list<array{type?: string, surface?: string, rhythm?: string, colors?: list<string>}> $sections
     * @return list<string>
     */
    public static function page(array $sections, string $accent = ''): array
    {
        return PageRhythm::warnings($sections, $accent);
    }

    /** @return list<array{type: string, surface: string, rhythm: string, colors: list<string>}> */
    public static function rows(array $doc, SectionRegistry $registry, PresetRegistry $presets): array
    {
        return PageRhythm::rows($doc, $registry, $presets);
    }

    /** @param list<string> $fixes @param list<string> $warnings */
    public static function notice(array $fixes, array $warnings): string
    {
        $lines = [];

        if ($fixes !== []) {
            $lines[] = 'Design gate corrected: ' . implode(' ', $fixes);
        }

        if ($warnings !== []) {
            $lines[] = 'Design gate warns: ' . implode(' ', $warnings);
        }

        return implode(' ', $lines);
    }

    /** @return array{value: string, note: string}|null */
    private static function repair(array $shade, string $scheme): ?array
    {
        $accent = $shade[self::ACCENT] ?? null;

        if ($accent === null) {
            return null;
        }

        $constraints = [];
        $failed = [];

        foreach (self::TIERS as $token => $target) {
            $other = $shade[(string) $token] ?? null;
            $ratio = $other === null ? null : Contrast::ratio($other, $accent);

            if ($ratio === null) {
                continue;
            }

            $constraints[] = [$other, (float) $target];

            if ($ratio < $target) {
                $failed[] = sprintf('%s %.2f:1 under %.1f:1', (string) $token, $ratio, $target);
            }
        }

        $fixed = $failed === [] ? null : Contrast::fix($accent, $constraints);

        if ($fixed === null) {
            return null;
        }

        return [
            'value' => $fixed['value'],
            'note' => sprintf(
                'accent[%s] %s failed %s — lightness moved in OKLCH to %s, %s now reads %.2f:1 (APCA Lc %.0f).',
                $scheme,
                $accent,
                implode(' and ', $failed),
                $fixed['value'],
                self::INK,
                $fixed['ratio'],
                abs($fixed['apca']),
            ),
        ];
    }

    /** @return list<string> */
    private static function pairs(array $shade, string $scheme): array
    {
        $warnings = [];

        foreach (self::PAIRS as [$ink, $paper, $target, $limit]) {
            $text = $shade[$ink] ?? null;
            $background = $shade[$paper] ?? null;
            $ratio = $text === null || $background === null ? null : Contrast::ratio($text, $background);

            if ($ratio === null) {
                continue;
            }

            if ($ratio < $target) {
                $warnings[] = sprintf(
                    '%s on %s [%s] is %.2f:1, WCAG asks %.1f:1 — moving the accent alone cannot fix it, pick another preset.',
                    $ink,
                    $paper,
                    $scheme,
                    $ratio,
                    $target,
                );

                continue;
            }

            $apca = abs((float) Contrast::apca((string) $text, (string) $background));

            if ($apca < $limit) {
                $warnings[] = sprintf(
                    '%s on %s [%s] passes WCAG (%.2f:1) but APCA reads Lc %.0f, under %.0f — small text there will be thin.',
                    $ink,
                    $paper,
                    $scheme,
                    $ratio,
                    $apca,
                    $limit,
                );
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>   $canonical
     * @param  array<string, ?string> $selection
     * @return list<string>
     */
    private static function fonts(array $canonical, array $selection): array
    {
        if ($selection === []) {
            return [];
        }

        $warnings = [];
        $used = [];

        foreach ($selection as $control => $slug) {
            if (is_string($slug) && $slug !== '') {
                $used[$slug] = true;

                continue;
            }

            $token = (string) ( SkinEditor::CONTROLS[(string) $control][0] ?? $control );
            $value = $canonical[$token] ?? null;

            if (is_string($value) && $value !== '') {
                $warnings[] = sprintf(
                    '%s is "%s", which is not a family from the studio font registry — the browser falls back to whatever it has.',
                    $token,
                    $value,
                );
            }
        }

        if (count($used) > self::MAX_FAMILIES) {
            $warnings[] = sprintf(
                '%d font families in the skin (%s) — keep at most %d.',
                count($used),
                implode(', ', array_keys($used)),
                self::MAX_FAMILIES,
            );
        }

        return $warnings;
    }

    /** @return array<string, string> */
    private static function shade(array $canonical, string $scheme): array
    {
        $shade = [];

        foreach ($canonical as $key => $value) {
            $picked = SkinSchema::branch($value)[$scheme] ?? null;

            if (is_string($picked)) {
                $shade[(string) $key] = $picked;
            }
        }

        return $shade;
    }
}
