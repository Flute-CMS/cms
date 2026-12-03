<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Freeform;

use Flute\Core\Modules\Icons\Services\IconFinder;

/**
 * Authored icons come from the engine's icon sets, never emoji, hand-drawn SVG or a CDN: the markup keeps `<i data-icon>` and the SVG is put in on render.
 *
 * @mago-ignore analysis:array-to-string-conversion,invalid-iterator,mixed-argument,mixed-assignment,mixed-method-access,possibly-false-argument,possibly-false-operand
 */
final class FreeformIcons
{
    public const PATTERN = '/^[a-z]{1,8}(?:\.[a-z0-9-]{1,48}){1,3}$/';

    /** The one teaching line: the syntax, names that exist in the packs, where the brand marks are. */
    public const SYNTAX =
        'Icons come from the site\'s set: <i data-icon="sl.linear.NAME"></i> (also sl.bold.NAME, filled) — '
            . 'home, users-group-rounded, user-circle, login-2, cart-large-2, wallet, gift, chart-2, cup-star, crown, star, '
            . 'heart, shield-check, server, gamepad, target, box, calendar, clock-circle, bell, chat-round, global, '
            . 'map-point, lightning, fire, settings, copy, play, unread (a check), add-circle, list, arrow-right, magnifer. '
            . 'Not in that set: tb.outline.sword, tb.outline.skull, tb.outline.x, tb.outline.plus. '
            . 'Brand marks: si.brands.discord, telegram, steam, twitch, youtube, github, x, tiktok, instagram, vk, boosty, '
            . 'counterstrike; '
            . 'tb.outline.brand-minecraft; the site\'s own mark is flute.logo.';

    /** The refusal a model reads when it used a character as an icon: what it wrote, and how to write it. */
    public static function refusal(string $emoji): string
    {
        return (
            "emoji «{$emoji}» used as an icon — replace every emoji / pictograph with an icon element. " . self::SYNTAX
        );
    }

    /** Styles searched, in the order a match is preferred: Solar first, brand marks from Phosphor and Simple Icons. */
    private const STYLES = [
        'sl' => ['linear', 'bold'],
        'ph' => ['regular', 'bold', 'fill', 'duotone'],
        'si' => ['brands'],
        'lu' => [''],
        'tb' => ['outline', 'filled'],
    ];

    /**
     * @param list<string> $queries words ("trophy", "telegram", "ban")
     * @return array<string, list<string>> query => icon paths
     */
    public static function find(array $queries, int $limit = 8): array
    {
        $finder = app(IconFinder::class);
        $out = [];

        foreach (array_slice($queries, 0, 30) as $query) {
            $words = array_values(array_filter(preg_split('/[\s_-]+/', strtolower(trim((string) $query))) ?: []));
            $hits = [];

            foreach (self::STYLES as $prefix => $styles) {
                foreach ($finder->getIconsInPackage($prefix) as $icon) {
                    $dot = strpos($icon, '.');
                    $style = $dot === false ? '' : substr($icon, 0, $dot);
                    $name = $dot === false ? $icon : substr($icon, $dot + 1);

                    $rank = array_search($style, $styles, true);

                    if ($rank === false || $words === []) {
                        continue;
                    }

                    // Words match whole parts of the name ("ban" is not "banana"); a longer word may start one.
                    $parts = explode('-', (string) preg_replace('/-(bold|fill|duotone|light|thin)$/', '', $name));
                    $matched = count(array_filter(
                        $words,
                        static fn(string $w): bool => (
                            in_array($w, $parts, true)
                            || strlen($w) >= 4
                            && array_filter($parts, static fn(string $p): bool => str_starts_with($p, $w)) !== []
                        ),
                    ));

                    if ($matched > 0) {
                        // Most words first, then the exact name, then shorter names (the plain glyph before variants).
                        $hits["{$prefix}.{$icon}"] =
                            ( ( count($words) - $matched ) * 1000 )
                            + ( implode('-', $parts) === implode('-', $words) ? 0 : 100 )
                            + strlen($name)
                            + ( $rank * 3 );
                    }
                }
            }

            asort($hits);
            $out[(string) $query] = array_slice(array_keys($hits), 0, $limit);
        }

        return $out;
    }

    public static function exists(string $path): bool
    {
        return preg_match(self::PATTERN, $path) === 1 && app(IconFinder::class)->loadFile($path) !== null;
    }

    /**
     * What a model writes for an icon, as an engine path: `<x-icon path="…">`, `data-icon`, the Phosphor
     * web-font classes (`ph ph-trophy`, `ph-bold ph-trophy`) or Font Awesome ones (`fa fa-telegram`). Null = none.
     */
    public static function resolve(string $path, string $class = ''): ?string
    {
        if ($path !== '' && self::exists($path)) {
            return $path;
        }

        if (preg_match('/\b(ph(?:-(bold|fill|duotone|light|thin))?)\b.*?\bph-([a-z0-9-]+)/', $class, $m) === 1) {
            $style = $m[2] !== '' ? $m[2] : 'regular';
            $candidate = $style === 'regular' ? "ph.regular.{$m[3]}" : "ph.{$style}.{$m[3]}-{$style}";

            return self::exists($candidate) ? $candidate : self::first($m[3]);
        }

        if (preg_match('/\bfa-(?!solid|regular|brands|light)([a-z0-9-]+)/', $class, $m) === 1) {
            return self::first($m[1]);
        }

        $name = $path !== '' ? (string) preg_replace('/^[a-z]{1,8}\./', '', $path) : '';

        return $name !== '' ? self::first(str_replace('.', ' ', $name)) : null;
    }

    /** Rendered markup: every `<i data-icon="…">` gets its SVG (sized 1em, currentColor). */
    public static function render(string $html): string
    {
        if (!str_contains($html, 'data-icon=')) {
            return $html;
        }

        $finder = app(IconFinder::class);

        return (string) preg_replace_callback(
            '/<i\b([^>]*)\bdata-icon="([^"]+)"([^>]*)>\s*<\/i>/',
            static function (array $m) use ($finder): string {
                $svg = preg_match(self::PATTERN, $m[2]) === 1 ? $finder->loadFile($m[2]) : null;

                if ($svg === null) {
                    return '';
                }

                $svg = (string) preg_replace('/^<svg\b/', '<svg width="1em" height="1em" aria-hidden="true"', $svg);

                return "<i{$m[1]}data-icon=\"{$m[2]}\"{$m[3]}>{$svg}</i>";
            },
            $html,
        );
    }

    private static function first(string $words): ?string
    {
        return self::find([$words], 1)[$words][0] ?? null;
    }
}
