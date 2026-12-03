<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Focus has one colour: `--ui-color-focus-ring`. No `:focus*` rule in the admin
 * paints its ring or edge with a literal colour or a palette token directly, so
 * re-pointing the token restyles every focus state at once.
 */
final class FocusTokenTest extends FluteTestCase
{
    private const DIRECT = '/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch)\(|var\(--(?:fui-accent|ui-color-accent|accent|primary)(?:-soft)?\)/i';

    private const PAINT = '/^(?:outline(?:-color)?|border(?:-color)?|box-shadow)\s*:/';

    public function testTokenIsDefinedOnce(): void
    {
        $css = (string) file_get_contents(self::projectPath(
            'app/Core/Modules/Admin/UI/Resources/css/admin-ui-tokens.css',
        ));

        self::assertSame(1, preg_match_all('/--ui-color-focus-ring\s*:\s*([^;]+);/', $css, $m));
        // Owner decision: focus is the accent (orange), not a neutral grey.
        self::assertSame('var(--accent)', trim($m[1][0]));
    }

    public function testFocusRulesGoThroughTheToken(): void
    {
        $root = self::projectPath('app/Core/Modules/Admin');
        $offenders = [];

        foreach (ProjectFiles::under($root, 'css') as $path) {
            if (!preg_match('/\.s?css$/', $path)) {
                continue;
            }
            foreach ($this->focusDeclarations((string) file_get_contents($path)) as [$selector, $declaration]) {
                // Selection (checked/pressed) and hover-when-not-focused are other states.
                if (preg_match('/checked|pressed|:not\(:focus/', $selector) || !preg_match(self::PAINT, $declaration)) {
                    continue;
                }
                if (preg_match(self::DIRECT, $declaration)) {
                    $offenders[] = substr($path, strlen($root) + 1) . ": {$selector} { {$declaration} }";
                }
            }
        }

        self::assertSame([], $offenders, 'Focus rings/edges must use var(--ui-color-focus-ring)');
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function focusDeclarations(string $source): array
    {
        $source = (string) preg_replace(['~/\*.*?\*/~s', '~^\s*//.*$~m'], '', $source);
        $stack = [];
        $buffer = '';
        $found = [];

        foreach (str_split($source) as $char) {
            if ($char === '{') {
                $parts = explode(';', $buffer);
                $stack[] = trim((string) end($parts));
                $buffer = '';
            } elseif ($char === '}') {
                array_pop($stack);
                $buffer = '';
            } elseif ($char === ';') {
                $selector = (string) preg_replace('/\s+/', ' ', implode(' ', $stack));
                if (str_contains($selector, ':focus')) {
                    $found[] = [$selector, trim($buffer)];
                }
                $buffer = '';
            } else {
                $buffer .= $char;
            }
        }

        return $found;
    }
}
