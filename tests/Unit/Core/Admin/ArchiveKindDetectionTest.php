<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Admin\Packages\Modules\Services\ThemeArchiveInstaller;
use PHPUnit\Framework\TestCase;

final class ArchiveKindDetectionTest extends TestCase
{
    public function test_detects_module_and_theme_at_root_or_one_folder_deep(): void
    {
        self::assertSame('module', ModuleArchiveInstaller::detectKind(['module.json', 'Providers/X.php']));
        self::assertSame('module', ModuleArchiveInstaller::detectKind(['Shop/', 'Shop/module.json']));
        self::assertSame('theme', ModuleArchiveInstaller::detectKind(['Dark/theme.json', 'Dark/views/a.blade.php']));
        self::assertSame('theme', ModuleArchiveInstaller::detectKind(['theme.json']));
        // A module wins over a theme.json it happens to ship.
        self::assertSame('module', ModuleArchiveInstaller::detectKind(['X/theme.json', 'X/module.json']));
    }

    public function test_ignores_deeper_manifests_and_macos_metadata(): void
    {
        self::assertNull(ModuleArchiveInstaller::detectKind(['a/b/module.json', 'a/b/theme.json']));
        self::assertNull(ModuleArchiveInstaller::detectKind(['__MACOSX/module.json', 'readme.txt']));
        self::assertNull(ModuleArchiveInstaller::detectKind([]));
    }

    public function test_theme_key_comes_from_json_key_then_folder_and_is_sanitized(): void
    {
        self::assertSame('neon', ThemeArchiveInstaller::themeKey(['key' => 'neon'], 'Folder'));
        self::assertSame('Folder_1-a', ThemeArchiveInstaller::themeKey(['name' => 'X'], 'Folder_1-a'));
        self::assertNull(ThemeArchiveInstaller::themeKey(['name' => 'X'], null));
        self::assertNull(ThemeArchiveInstaller::themeKey(['key' => '../evil'], 'ok'));
        self::assertNull(ThemeArchiveInstaller::themeKey(['key' => 'a b'], 'ok'));
        self::assertNull(ThemeArchiveInstaller::themeKey([], '.disabled'));
        self::assertNull(ThemeArchiveInstaller::themeKey([], str_repeat('a', 65)));
    }
}
