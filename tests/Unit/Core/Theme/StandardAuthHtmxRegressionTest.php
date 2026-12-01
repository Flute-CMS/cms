<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Tests\Support\FluteTestCase;

final class StandardAuthHtmxRegressionTest extends FluteTestCase
{
    public function test_standard_theme_respects_hx_reswap_none_before_error_swap(): void
    {
        $script = $this->readProjectFile('app/Themes/standard/assets/scripts/runtime/htmx-errors.js');

        self::assertStringContainsString('getResponseHeader("HX-Reswap")', $script);
        self::assertStringContainsString('responseReswap === "none"', $script);
        self::assertMatchesRegularExpression(
            '/isApi\s*\|\|\s*isSwapNone\s*\|\|\s*responseReswap\s*===\s*"none"/',
            $script,
        );
    }

    public function test_boosted_404_swaps_softly_and_keeps_shell_auth_meta(): void
    {
        $script = $this->readProjectFile('app/Themes/standard/assets/scripts/runtime/htmx-errors.js');
        $layout = $this->readProjectFile('app/Themes/standard/views/layouts/error.blade.php');

        // A nav link to a missing page must not hard-reload the site.
        self::assertStringNotContainsString('location.assign', $script);
        self::assertMatchesRegularExpression(
            '/@if \(!\$isPartialRequest\)\s*\{\{--[^}]*--\}\}\s*<meta name="auth"/',
            $layout,
        );
    }

    public function test_standard_social_login_links_are_not_htmx_boosted(): void
    {
        $partial = $this->readProjectFile('app/Themes/standard/views/partials/social-login.blade.php');

        self::assertStringContainsString('data-connect="{{ url(\'social/\' . $key) }}?popup=1"', $partial);
        self::assertStringContainsString('hx-boost="false"', $partial);
    }

    private function readProjectFile(string $path): string
    {
        $absolutePath = getcwd() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        self::assertFileExists($absolutePath);

        $contents = file_get_contents($absolutePath);
        self::assertIsString($contents);

        return $contents;
    }
}
