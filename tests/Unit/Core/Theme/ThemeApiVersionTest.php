<?php

declare(strict_types = 1);

namespace Flute\Core\Theme {
    // Container-free logs() shim that records warnings; guarded in case the real helper loaded first.
    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(mixed $channel = null): object
        {
            return new class {
                public function debug(mixed $message): void
                {
                }

                public function error(mixed $message): void
                {
                }

                public function warning(mixed $message): void
                {
                    \Flute\Tests\Unit\Core\Theme\ThemeApiVersionLogSpy::$warnings[] = (string) $message;
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Theme {
    use Flute\Core\Theme\ThemeManager;
    use Flute\Tests\Support\FluteTestCase;

    final class ThemeApiVersionTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            ThemeApiVersionLogSpy::$warnings = [];
        }

        private function manager(array $themesData): ThemeManager
        {
            $manager = new class extends ThemeManager {
                public function __construct()
                {
                    // Skip container/path/cache bootstrap — we seed themesData directly.
                }

                public function seedThemesData(array $data): void
                {
                    $this->themesData = $data;
                }

                public function runApiCheck(): void
                {
                    $this->checkThemeApiCompatibility();
                }
            };

            $manager->seedThemesData($themesData);

            return $manager;
        }

        public function test_theme_without_api_version_defaults_to_v1_and_is_compatible(): void
        {
            $manager = $this->manager([
                'standard' => ['name' => 'Standard'],
            ]);

            self::assertSame(1, $manager->getThemeApiVersion('standard'));
            self::assertTrue($manager->isThemeApiCompatible('standard'));

            $manager->runApiCheck();
            self::assertSame([], ThemeApiVersionLogSpy::$warnings, 'a fieldless theme must not warn');
        }

        public function test_theme_targeting_current_api_is_compatible_and_silent(): void
        {
            $manager = $this->manager([
                'standard' => ['name' => 'Standard', 'api_version' => ThemeManager::THEME_API_VERSION],
            ]);

            self::assertTrue($manager->isThemeApiCompatible('standard'));

            $manager->runApiCheck();
            self::assertSame([], ThemeApiVersionLogSpy::$warnings);
        }

        public function test_theme_targeting_newer_api_warns_but_still_loads(): void
        {
            $newer = ThemeManager::THEME_API_VERSION + 1;

            $manager = $this->manager([
                'future' => ['name' => 'Future', 'api_version' => $newer],
            ]);

            self::assertSame($newer, $manager->getThemeApiVersion('future'));
            self::assertFalse($manager->isThemeApiCompatible('future'));

            $manager->runApiCheck();

            self::assertCount(1, ThemeApiVersionLogSpy::$warnings);
            self::assertStringContainsString('future', ThemeApiVersionLogSpy::$warnings[0]);
            self::assertStringContainsString('v' . $newer, ThemeApiVersionLogSpy::$warnings[0]);
        }

        public function test_api_version_accepts_numeric_string(): void
        {
            $manager = $this->manager([
                'standard' => ['api_version' => '2'],
            ]);

            self::assertSame(2, $manager->getThemeApiVersion('standard'));
        }

        public function test_a_theme_json_holding_no_object_is_no_theme(): void
        {
            $dir = sys_get_temp_dir() . '/flute-theme-json-' . bin2hex(random_bytes(6));
            mkdir($dir . '/scalar', 0o775, true);
            file_put_contents($dir . '/scalar/theme.json', '42');

            $manager = $this->manager([]);
            ( new \ReflectionProperty(ThemeManager::class, 'themesPath') )->setValue($manager, $dir);

            try {
                self::assertNull($manager->loadThemeJson('scalar'));
            } finally {
                unlink($dir . '/scalar/theme.json');
                rmdir($dir . '/scalar');
                rmdir($dir);
            }
        }
    }
}
