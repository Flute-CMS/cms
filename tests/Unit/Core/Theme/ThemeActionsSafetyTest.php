<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Exception;
use Flute\Core\Database\Entities\Theme;
use Flute\Core\Theme\ThemeActions;
use Flute\Core\Theme\ThemeCssValueSanitizer;
use Flute\Core\Theme\ThemeManager;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class ThemeActionsSafetyTest extends FluteTestCase
{
    public function test_theme_activation_rejects_path_like_name_before_manager_lookup(): void
    {
        $manager = new class extends ThemeManager {
            public int $themeLookups = 0;

            public function __construct()
            {
            }

            public function getTheme(string $themeName): Theme
            {
                $this->themeLookups++;

                throw new RuntimeException('manager should not be reached');
            }
        };

        $actions = new ThemeActions($manager);

        try {
            $actions->activateTheme('../standard');
            self::fail('Invalid theme name was accepted.');
        } catch (Exception $exception) {
            self::assertSame("Invalid theme name '../standard'.", $exception->getMessage());
            self::assertSame(0, $manager->themeLookups);
        }
    }

    public function test_theme_css_sanitizer_rejects_context_breakout_values(): void
    {
        self::assertNull(ThemeCssValueSanitizer::sanitizeCustomProperty(
            '--accent',
            'red; } body { background:url(//evil)',
        ));
        self::assertNull(ThemeCssValueSanitizer::sanitizeCustomProperty(
            '--accent',
            '</style><script>alert(1)</script>',
        ));
        self::assertNull(ThemeCssValueSanitizer::sanitizeCustomProperty('--accent', 'url(//evil)'));
        self::assertNull(ThemeCssValueSanitizer::sanitizeCustomProperty('--accent', 'expression(alert(1))'));
    }

    public function test_theme_css_sanitizer_keeps_expected_theme_values(): void
    {
        self::assertSame('#d97757', ThemeCssValueSanitizer::sanitizeCustomProperty('--accent', '#d97757'));
        self::assertSame('rgba(217,119,87,0.15)', ThemeCssValueSanitizer::sanitizeCustomProperty(
            '--accent-alpha',
            'rgba(217,119,87,0.15)',
        ));
        self::assertSame('135deg', ThemeCssValueSanitizer::sanitizeCustomProperty('--gradient-angle', '135deg'));
        self::assertSame("'Geist', system-ui, sans-serif", ThemeCssValueSanitizer::sanitizeCustomProperty(
            '--font',
            "'Geist', system-ui, sans-serif",
        ));
    }
}
