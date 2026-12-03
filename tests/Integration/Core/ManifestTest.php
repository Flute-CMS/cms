<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Controllers\ManifestController;
use Flute\Core\Seo\AppIcons;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Storage\StorageManager;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Storage\MemoryDisk;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ManifestTest extends IntegrationTestCase
{
    public function test_the_manifest_lists_the_generated_icons_else_the_svg_logo(): void
    {
        $this->bootApp();
        $dir = AppIcons::root();
        self::assertStringStartsNotWith(public_path(), $dir, 'a test never writes the real icons');
        array_map('unlink', glob($dir . '/*') ?: []);
        config()->set('app.logo', 'assets/img/logo.svg');

        $manifest = ManifestController::build();
        self::assertSame('standalone', $manifest['display']);
        self::assertSame('./', $manifest['start_url']);
        self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $manifest['theme_color']);
        self::assertSame(
            [['sizes' => 'any', 'type' => 'image/svg+xml']],
            array_map(static fn(array $i): array => ['sizes' => $i['sizes'], 'type' => $i['type']], $manifest['icons']),
        );

        $source = sys_get_temp_dir() . '/manifest-icon-' . bin2hex(random_bytes(3)) . '.png';
        imagepng(imagecreatetruecolor(600, 600), $source);
        try {
            self::assertTrue(AppIcons::render($source, $dir, AppIcons::background()));
            self::assertSame(
                [
                    ['192x192', 'any'],
                    ['512x512', 'any'],
                    ['512x512', 'maskable'],
                ],
                array_map(static fn(array $i): array => [
                    $i['sizes'],
                    $i['purpose'],
                ], ManifestController::build()['icons']),
            );
        } finally {
            @unlink($source);
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }

    public function test_the_icons_live_on_the_public_disk_when_it_is_remote(): void
    {
        $app = $this->bootApp();
        $dir = AppIcons::root();
        self::assertStringStartsNotWith(public_path(), $dir, 'a test never writes the real icons');
        array_map('unlink', glob($dir . '/*') ?: []);
        $disk = new MemoryDisk();
        $app->bind(PublicFiles::class, new PublicFiles(new StorageManager(['default' => 'memory'], BASE_PATH, null, [
            'memory' => $disk,
        ]), BASE_PATH . 'public/'));
        $source = 'assets/uploads/manifest-' . bin2hex(random_bytes(4)) . '.png';
        imagepng(imagecreatetruecolor(600, 600), public_path($source));
        config()->set('app.icon', $source);

        try {
            self::assertTrue(AppIcons::refresh());
            self::assertSame([], glob($dir . '/*') ?: []);
            self::assertTrue($disk->exists(AppIcons::DIR . '/' . AppIcons::APPLE));
            foreach (ManifestController::build()['icons'] as $icon) {
                self::assertStringStartsWith('https://bucket.test/' . AppIcons::DIR . '/', $icon['src']);
            }

            unlink(public_path($source));
            self::assertFalse(AppIcons::refresh());
            self::assertSame([], $disk->files);
        } finally {
            @unlink(public_path($source));
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }
}
