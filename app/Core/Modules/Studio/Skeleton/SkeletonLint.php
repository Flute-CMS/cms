<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideLint;
use Flute\Core\Modules\Studio\Overrides\LintPositions;

/**
 * Diagnostics a save of the site template would produce, positioned for the code editor (`error` = refused, plus warnings).
 *
 * @phpstan-type Diagnostic array{line: int, col: int, len: int, severity: string, code: string, message: string}
 */
final class SkeletonLint
{
    private const PREFIX = 'studio.skeleton.lint.';

    /** Markup and CSS findings read the same as for a block look. */
    private const MARKUP = 'studio.blocks.lint.';

    private const SIGIL = '/\{\{&\s*([a-z][a-z0-9_:.\-]*)\s*\}\}/';

    /** `#main`, its slot wrapper, or the bare `main` type selector (the part is `<main id="main">`). */
    private const MAIN = '/#main(?![\w-])|\[\s*data-fs-slot\b[^\]]*main|(?<![\w.#\[\]"\'=:-])main(?![\w-])/i';

    private const HIDES =
        '/^(?:display\s*:\s*none|visibility\s*:\s*hidden|content-visibility\s*:\s*hidden)\b'
            . '|^opacity\s*:\s*(?:0+(?:\.0*)?|\.0+)%?\s*(?:!\s*important)?$/i';

    private const ROOT = '/^(?:html|body|:root)(?![\w-])/i';

    public function __construct(
        private readonly FrameSchema $frame,
    ) {
    }

    /** @return list<Diagnostic> a null half is not linted */
    public function run(?string $template, ?string $css): array
    {
        $spec = $this->frame->skeleton();

        if ($spec === null) {
            return [LintPositions::at('', 0, 0, 'error', self::PREFIX . 'no_contract')];
        }

        $placed = [];
        $out = $template === null ? [] : self::template($template, $spec, $placed);

        return $css === null ? $out : [...$out, ...self::css($css, count($placed) > 1)];
    }

    /** @throws SkeletonRefused `hides_main` when a rule on #main (or its slot) hides it */
    public static function assertMainVisible(string $css): void
    {
        if (self::hidden($css) !== null) {
            throw new SkeletonRefused('css must not hide #main', 'hides_main');
        }
    }

    /**
     * @param list<string> $placed filled with the placeable parts the template places
     * @return list<Diagnostic>
     */
    private static function template(string $template, SkeletonSpec $spec, array &$placed): array
    {
        if (strlen($template) > SkeletonSpec::TEMPLATE_MAX) {
            return [LintPositions::at($template, 0, 0, 'error', self::PREFIX . 'too_large', [
                'max' => SkeletonSpec::TEMPLATE_MAX,
            ])];
        }

        $out = [];
        $clean = ComponentMarkup::clean(
            $template,
            $spec->attributes(),
            LintPositions::reporter($template, $out, self::MARKUP),
        );
        $placeable = $spec->placeable();
        $placed = array_values(array_intersect(SkeletonContract::placed($clean), $placeable));
        preg_match_all(self::SIGIL, $template, $sigils, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($sigils as $m) {
            if (!in_array($m[1][0], $placeable, true)) {
                $out[] = LintPositions::at(
                    $template,
                    $m[0][1],
                    strlen($m[0][0]),
                    'warning',
                    self::PREFIX . 'unknown_part',
                    ['part' => $m[1][0]],
                );
            }
        }

        $problem = SkeletonContract::problem($clean, $spec);

        if ($problem !== null) {
            [$offset, $len] = self::locate($template, $problem, $sigils);
            $out[] = LintPositions::at(
                $template,
                $offset,
                $len,
                'error',
                self::PREFIX . $problem->reason,
                $problem->params,
            );
        }

        return $out;
    }

    /** @return list<Diagnostic> */
    private static function css(string $css, bool $sideBySide): array
    {
        $refused = BlockOverrideLint::css($css, CustomCssSanitizer::MAX_SITE);

        if ($refused !== []) {
            return $refused;
        }

        // Comments blanked to equal length: the sanitizer drops them, offsets stay those of the source.
        $code = (string) preg_replace_callback(
            '#/\*.*?\*/#s',
            static fn(array $m): string => str_repeat(' ', strlen($m[0])),
            $css,
        );
        $hidden = self::hidden($code);

        if ($hidden !== null) {
            return [LintPositions::at($css, $hidden[1], strlen($hidden[0]), 'error', self::PREFIX . 'hides_main')];
        }

        $out = [];

        foreach (self::walk($code)[0] as [$prelude, $at]) {
            // The renderer scopes every rule under body[data-fs-skeleton]: `body …` there matches nothing.
            if (!str_starts_with($prelude, '@') && self::rootSelector($prelude)) {
                $out[] = LintPositions::at($css, $at, strlen($prelude), 'warning', self::PREFIX . 'bare_root');
            }
        }

        // ponytail: "side by side" = two or more parts placed at all; a real sibling check if this warns too often.
        if (
            $sideBySide
            && !preg_match('/@(?:media|container)\b/i', $code)
            && preg_match('/display\s*:\s*(?:inline-)?grid\b/i', $code, $m, PREG_OFFSET_CAPTURE) === 1
        ) {
            $out[] = LintPositions::at($css, $m[0][1], strlen($m[0][0]), 'warning', self::PREFIX . 'no_media');
        }

        return $out;
    }

    /** @return array{0: string, 1: int}|null the selector (and its offset) of a rule that hides #main */
    private static function hidden(string $css): ?array
    {
        foreach (self::walk($css)[1] as [$declaration, $chain]) {
            if (preg_match(self::HIDES, $declaration) !== 1) {
                continue;
            }

            foreach ($chain as [$prelude, $at]) {
                if (!str_starts_with($prelude, '@') && preg_match(self::MAIN, $prelude) === 1) {
                    return [$prelude, $at];
                }
            }
        }

        return null;
    }

    /**
     * Rule preludes and declarations of (nested) CSS, each declaration with the preludes it sits in,
     * so `#main { & { display: none } }` is still a rule on #main.
     *
     * @return array{0: list<array{0: string, 1: int}>, 1: list<array{0: string, 1: list<array{0: string, 1: int}>}>}
     */
    private static function walk(string $css): array
    {
        $stack = [];
        $preludes = [];
        $declarations = [];
        $start = 0;

        for ($i = 0, $n = strlen($css); $i < $n; $i++) {
            $c = $css[$i];

            if ($c === '"' || $c === "'") {
                $end = strpos($css, $c, $i + 1);
                $i = $end === false ? $n : $end;

                continue;
            }

            if ($c !== '{' && $c !== ';' && $c !== '}') {
                continue;
            }

            $raw = substr($css, $start, $i - $start);
            $text = trim($raw);
            $at = $start + strlen($raw) - strlen(ltrim($raw));

            if ($c === '{') {
                $stack[] = [$text, $at];
                $preludes[] = [$text, $at];
            } elseif ($text !== '') {
                $declarations[] = [$text, $stack];
            }

            if ($c === '}') {
                array_pop($stack);
            }

            $start = $i + 1;
        }

        return [$preludes, $declarations];
    }

    private static function rootSelector(string $prelude): bool
    {
        foreach (explode(',', $prelude) as $selector) {
            if (preg_match(self::ROOT, trim($selector)) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where in the source a contract refusal points: the repeated part or id, the clashing zone,
     * else the start (a missing requirement has no place).
     *
     * @param list<array<int, array{0: string, 1: int}>> $sigils
     * @return array{0: int, 1: int}
     */
    private static function locate(string $template, SkeletonRefused $problem, array $sigils): array
    {
        $part = (string) ( $problem->params['part'] ?? '' );

        if ($problem->reason === 'bad_id' || $problem->reason === 'twice' && str_starts_with($part, '#')) {
            $id = preg_quote((string) ( $problem->params['id'] ?? substr($part, 1) ), '/');
            $found = preg_match_all('/\sid\s*=\s*["\']?' . $id . '(?![\w-])/i', $template, $m, PREG_OFFSET_CAPTURE);
            $nth = $problem->reason === 'twice' ? 1 : 0;

            return $found > $nth ? [$m[0][$nth][1] + 1, strlen(trim($m[0][$nth][0]))] : [0, 0];
        }

        $zone = (string) ( $problem->params['zone'] ?? '' );
        $seen = 0;

        foreach ($sigils as $m) {
            $name = $m[1][0];
            $hit = match ($problem->reason) {
                'twice' => $name === $part && ++$seen === 2,
                'zone_conflict' => $name === 'zone:' . $zone || str_starts_with($name, 'zone:' . $zone . ':'),
                default => false,
            };

            if ($hit) {
                return [$m[0][1], strlen($m[0][0])];
            }
        }

        return [0, 0];
    }
}
