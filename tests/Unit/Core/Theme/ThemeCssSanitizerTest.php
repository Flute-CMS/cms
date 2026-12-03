<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Core\Theme\ThemeCssValueSanitizer;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

/**
 * Palette values land inside a <style> block: one that closes the declaration is stored XSS, so the whole batch is rejected.
 */
final class ThemeCssSanitizerTest extends FluteTestCase
{
    public function test_css_injection_vectors_are_rejected(): void
    {
        $vectors = [
            'declaration breakout' => ['--accent' => 'red; } body { background:url(//evil)'],
            'context breakout' => ['--accent' => '</style><script>alert(1)</script>'],
            'import' => ['--accent' => '@import url(//evil)'],
            'expression' => ['--accent' => 'expression(alert(1))'],
            'remote url' => ['--bg' => 'url(//evil)'],
        ];

        foreach ($vectors as $name => $batch) {
            try {
                ThemeCssValueSanitizer::sanitizeThemeColors($batch);
                self::fail("должно быть отбито: {$name}");
            } catch (InvalidArgumentException $e) {
                self::assertStringStartsWith('Unsafe CSS value for', $e->getMessage(), $name);
            }
        }
    }

    public function test_invalid_property_name_is_rejected_with_its_own_message(): void
    {
        try {
            ThemeCssValueSanitizer::sanitizeThemeColors(['--bad key' => '#fff']);
            self::fail('имя свойства с пробелом должно быть отбито');
        } catch (InvalidArgumentException $e) {
            self::assertSame("Invalid CSS custom property '--bad key'.", $e->getMessage());
        }
    }

    public function test_benign_values_survive_verbatim(): void
    {
        $safe = [
            '--accent' => '#d97757',
            '--accent-alpha' => 'rgba(217,119,87,0.15)',
            '--gradient-angle' => '135deg',
        ];

        self::assertSame($safe, ThemeCssValueSanitizer::sanitizeThemeColors($safe));
    }

    public function test_one_unsafe_sibling_rejects_the_whole_batch(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ThemeCssValueSanitizer::sanitizeThemeColors([
            '--accent' => '#abcabc',
            '--evil' => 'expression(alert(1))',
        ]);
    }
}
