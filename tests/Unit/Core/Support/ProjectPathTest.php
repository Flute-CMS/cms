<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Cache\CacheManager;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Core\Seo\AppIcons;
use Flute\Core\Services\FileLockService;
use Flute\Core\Support\ProjectPath;
use Flute\Core\Template\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProjectPathTest extends TestCase
{
    public function test_an_absolute_path_is_kept_and_a_relative_one_lands_under_the_root(): void
    {
        self::assertSame('/srv/cache', ProjectPath::resolve('/srv/cache/', '/site'));
        self::assertSame('C:/flute/cache', ProjectPath::resolve('C:\\flute\\cache', '/site'));
        self::assertSame('/site/storage/app/cache', ProjectPath::resolve('storage/app/cache/', '/site/'));
    }

    /** @return iterable<string, array{string, callable(): string, string}> */
    public static function readers(): iterable
    {
        yield 'cache epoch' => ['CACHE_DIRECTORY', CacheManager::epochPath(...), '.epoch'];
        yield 'locks' => ['CACHE_DIRECTORY', FileLockService::directory(...), '/locks'];
        yield 'views' => ['VIEWS_DIRECTORY', Template::compiledDirectory(...), ''];
        yield 'studio assets' => ['STUDIO_ASSETS_DIRECTORY', SkinCompiler::root(...), ''];
        yield 'app icons' => ['APP_ICONS_DIRECTORY', AppIcons::root(...), ''];
    }

    #[DataProvider('readers')]
    public function test_a_directory_named_by_an_absolute_path_is_never_grown_inside_the_project(
        string $name,
        callable $reader,
        string $suffix,
    ): void {
        $before = getenv($name);
        $own = sys_get_temp_dir() . '/flute-own-' . $name;

        try {
            putenv($name . '=' . $own);
            self::assertSame(str_replace('\\', '/', $own) . $suffix, $reader());
            putenv($name . '=storage/app/own-' . $name);
            self::assertSame(ProjectPath::resolve('storage/app/own-' . $name) . $suffix, $reader());
        } finally {
            putenv($before === false ? $name : $name . '=' . $before);
        }
    }
}
