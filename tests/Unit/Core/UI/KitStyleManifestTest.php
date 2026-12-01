<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Core\UI\Providers\UIKitServiceProvider;
use Flute\Tests\Support\FluteTestCase;

/**
 * One manifest for the kit stylesheets, so the shells cannot drift apart.
 */
final class KitStyleManifestTest extends FluteTestCase
{
    private const KIT_CSS = '/app/Core/UI/Resources/assets/kit/css';

    public function test_every_listed_sheet_exists(): void
    {
        $root = dirname(__DIR__, 4) . self::KIT_CSS;
        $sheets = UIKitServiceProvider::styleSheets();

        foreach ($sheets['components'] as $name) {
            self::assertFileExists($root . '/components/' . $name);
        }

        foreach ($sheets['adapters'] as $name) {
            self::assertFileExists($root . '/' . $name);
        }
    }

    public function test_manifest_covers_the_whole_directory(): void
    {
        $root = dirname(__DIR__, 4) . self::KIT_CSS;
        $sheets = UIKitServiceProvider::styleSheets();

        $onDisk = array_map('basename', glob($root . '/components/*.css') ?: []);
        sort($onDisk);
        $listed = $sheets['components'];
        sort($listed);
        self::assertSame($onDisk, $listed, 'components/ and the manifest must not drift');

        $onDiskAdapters = array_map('basename', glob($root . '/*.css') ?: []);
        sort($onDiskAdapters);
        $listedAdapters = $sheets['adapters'];
        sort($listedAdapters);
        self::assertSame($onDiskAdapters, $listedAdapters, 'adapters and the manifest must not drift');
    }

    public function test_adapters_stay_unlayered_and_components_stay_layered(): void
    {
        $root = dirname(__DIR__, 4) . self::KIT_CSS;
        $sheets = UIKitServiceProvider::styleSheets();

        foreach ($sheets['components'] as $name) {
            // _animate.css is keyframes only — there is nothing to layer.
            if (str_starts_with($name, '_')) {
                continue;
            }

            self::assertStringContainsString(
                '@layer',
                (string) file_get_contents($root . '/components/' . $name),
                $name . ' must ship inside a cascade layer',
            );
        }

        foreach ($sheets['adapters'] as $name) {
            self::assertStringNotContainsString(
                '@layer',
                (string) file_get_contents($root . '/' . $name),
                $name . ' is an adapter: layering it would put it back under the theme',
            );
        }
    }

    public function test_unknown_sheet_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        UIKitServiceProvider::styleBundles(['does-not-exist.css']);
    }

    public function test_shells_use_the_partial_instead_of_their_own_list(): void
    {
        $root = dirname(__DIR__, 4);

        foreach ([
            '/app/Themes/standard/views/layouts/app.blade.php',
            '/app/Themes/standard/views/layouts/error.blade.php',
            '/app/Core/Modules/Studio/Resources/views/editor/shell.blade.php',
        ] as $shell) {
            $source = (string) file_get_contents($root . $shell);
            self::assertStringContainsString('ui::partials.kit-styles', $source, $shell);
            self::assertStringNotContainsString('kit/css/components/', $source, $shell . ' must not re-list the kit');
        }
    }
}
