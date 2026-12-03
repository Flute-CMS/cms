<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides;

use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Support\CssGuard;

/**
 * What a save of a block look would do to the text, positioned for the code editor: the same
 * ComponentMarkup::clean pass, contract check and CustomCssSanitizer run as BlockOverrideStore::entry().
 * `error` = the save is refused; `warning` = the save goes through but changes or drops that piece.
 *
 * @phpstan-type Diagnostic array{line: int, col: int, len: int, severity: string, code: string, message: string}
 */
final class BlockOverrideLint
{
    private const PREFIX = 'studio.blocks.lint.';

    public function __construct(
        private readonly SectionRegistry $registry,
    ) {
    }

    /** @return list<Diagnostic> */
    public function template(string $type, string $template): array
    {
        $class = $this->registry->get($type);

        if ($class === null) {
            return [self::at($template, 0, 0, 'error', 'unknown_type', ['type' => $type])];
        }

        if (strlen($template) > ComponentMarkup::MAX_BYTES) {
            return [self::at($template, 0, 0, 'error', 'too_large', ['max' => ComponentMarkup::MAX_BYTES])];
        }

        $out = [];
        $report = LintPositions::reporter($template, $out, self::PREFIX);

        $contract = $class::contract();
        $clean = ComponentMarkup::clean($template, $contract->attributes(), $report);
        $parts = array_keys($class::parts(
            $class::defaultSettings(),
            $class::placeholderData($class::defaultSettings()),
            [],
        ));

        return [
            ...$out,
            ...self::tags($template, $parts),
            ...self::contract($template, $clean, $contract->missing($clean)),
        ];
    }

    /** @return list<Diagnostic> */
    public static function css(string $css, int $max): array
    {
        try {
            CustomCssSanitizer::sanitize($css, $max);

            return [];
        } catch (\InvalidArgumentException $e) {
            $reason = $e->getMessage();
        }

        // Comments blanked to equal length: the sanitizer ignores them, offsets stay those of the source.
        $code = (string) preg_replace_callback(
            '#/\*.*?\*/#s',
            static fn(array $m): string => str_repeat(' ', strlen($m[0])),
            $css,
        );

        return match ($reason) {
            CustomCssSanitizer::REASON_UNBALANCED => [self::at(
                $css,
                self::unbalanced($code),
                1,
                'error',
                'css_unbalanced',
            )],
            CustomCssSanitizer::REASON_FORBIDDEN => [self::forbidden($css, $code)],
            default => [self::at($css, 0, 0, 'error', 'css_too_large', ['max' => $max])],
        };
    }

    /**
     * @param list<string> $parts
     * @return list<Diagnostic>
     */
    private static function tags(string $template, array $parts): array
    {
        $out = [];
        // The same shapes ComponentMarkup::fill reads: `{{& part}}` may hold spaces, a section tag may not.
        preg_match_all(
            '/\{\{&\s*([a-z][a-z0-9_]*)\s*\}\}|\{\{[#^]([a-z][a-z0-9_]*)\}\}/',
            $template,
            $found,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL,
        );

        foreach ($found as $m) {
            [$text, $offset] = $m[0];
            $part = $m[1][0];
            $name = $m[2][0];

            if ($part !== null && !in_array($part, $parts, true)) {
                $out[] = self::at($template, $offset, strlen($text), 'warning', 'unknown_part', ['part' => $part]);
            } elseif ($name !== null && !str_contains(substr($template, $offset), '{{/' . $name . '}}')) {
                $out[] = self::at($template, $offset, strlen($text), 'warning', 'unclosed_section', ['key' => $name]);
            }
        }

        return $out;
    }

    /**
     * @param list<string> $missing
     * @return list<Diagnostic>
     */
    private static function contract(string $template, string $clean, array $missing): array
    {
        if (trim($clean) === '') {
            return [self::at($template, 0, 0, 'error', 'empty')];
        }

        return array_map(static fn(string $hook): array => self::at($template, 0, 0, 'error', 'missing_hook', [
            'hook' => $hook,
        ]), $missing);
    }

    /** @return Diagnostic */
    private static function forbidden(string $css, string $code): array
    {
        $lower = strtolower($code);

        foreach (CssGuard::BLOCKED as $needle) {
            $at = strpos($lower, $needle);

            if ($at !== false) {
                return self::at($css, $at, strlen($needle), 'error', 'css_forbidden', ['what' => rtrim($needle, '(:')]);
            }
        }

        preg_match_all('/url\(\s*([^)]*)\)/i', $code, $urls, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($urls as $m) {
            if (!CssGuard::localUrl($m[1][0])) {
                return self::at($css, $m[0][1], strlen($m[0][0]), 'error', 'css_url');
            }
        }

        return self::at($css, 0, 0, 'error', 'css_forbidden', ['what' => '?']);
    }

    /** Offset of the first `}` without an opener, else of the last `{` never closed. */
    private static function unbalanced(string $code): int
    {
        $open = [];

        for ($i = 0, $len = strlen($code); $i < $len; $i++) {
            if ($code[$i] === '{') {
                $open[] = $i;
            } elseif ($code[$i] === '}' && array_pop($open) === null) {
                return $i;
            }
        }

        return $open === [] ? 0 : (int) end($open);
    }

    /**
     * @param array<string, string|int> $params
     * @return Diagnostic
     */
    private static function at(
        string $source,
        int $offset,
        int $len,
        string $severity,
        string $code,
        array $params = [],
    ): array {
        return LintPositions::at($source, $offset, $len, $severity, self::PREFIX . $code, $params);
    }
}
