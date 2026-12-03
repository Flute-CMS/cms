<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Every literal setting the admin can save needs a reader outside the settings plumbing.
 */
final class SettingsHaveReadersTest extends FluteTestCase
{
    /** Read indirectly — keep this list short and justified. */
    private const INDIRECT = [
        // EmailService reads the whole config('mail') array.
        'mail.username',
        'mail.password',
        'mail.secure',
        'mail.auth_mode',
        // CaptchaService reads config("auth.captcha.enabled.{$action}").
        'auth.captcha.enabled.login',
        'auth.captcha.enabled.register',
        'auth.captcha.enabled.password_reset',
        // SitemapService is built from the whole sitemap config and reads its exclude_paths entry.
        'sitemap.exclude_paths',
    ];

    /** Places that only define, save or describe settings — not readers. */
    private const PLUMBING = [
        '/Admin/Packages/MainSettings/',
        '/Resources/lang/',
        '/Api/Resources/Config/',
        '/Ai/Capabilities/Core/SettingsCapability.php',
        '/Modules/Installer/',
    ];

    public function test_every_saved_setting_has_a_reader(): void
    {
        $keys = [];
        foreach (glob(self::projectPath('app/Core/Modules/Admin/Packages/MainSettings/Services/Settings/*.php'))
            ?: [] as $file) {
            preg_match_all("/->defG?\\('([a-z0-9_]+\\.[a-z0-9_.]+)'/", (string) file_get_contents($file), $m);
            array_push($keys, ...$m[1]);
        }
        self::assertNotEmpty($keys);

        $haystack = '';
        foreach (['app/Core', 'app/Themes/standard', 'app/Helpers'] as $dir) {
            foreach (ProjectFiles::under(self::projectPath($dir), '') as $file) {
                $path = str_replace('\\', '/', $file);
                if (!preg_match('/\.(php|js)$/', $path)) {
                    continue;
                }
                foreach (self::PLUMBING as $skip) {
                    if (str_contains($path, $skip)) {
                        continue 2;
                    }
                }
                $haystack .= file_get_contents($path) . "\n";
            }
        }

        $orphans = [];
        foreach (array_unique($keys) as $key) {
            if (!in_array($key, self::INDIRECT, true) && !str_contains($haystack, $key)) {
                $orphans[] = $key;
            }
        }

        self::assertSame([], $orphans, 'Settings saved by the admin but never read: ' . implode(', ', $orphans));
    }
}
