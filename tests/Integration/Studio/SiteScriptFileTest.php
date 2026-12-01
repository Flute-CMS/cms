<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Site\SiteSnapshot;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Where the suites write Studio's public files, and what a visitor gets when the live script's file is gone. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SiteScriptFileTest extends IntegrationTestCase
{
    public function test_the_suites_never_write_into_the_sites_public_directory(): void
    {
        $this->bootApp('/');
        $public = rtrim(str_replace('\\', '/', public_path()), '/') . '/';

        self::assertStringStartsNotWith($public, SkinCompiler::root() . '/');
        self::assertStringStartsNotWith($public, ( new SkinCompiler() )->directory() . '/');
    }

    public function test_a_live_script_whose_file_is_gone_is_written_again_by_the_next_render(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $text = 'var siteScriptFileTest = ' . random_int(1, PHP_INT_MAX) . ';';
        $site = new class($text) implements SiteSnapshot {
            public function __construct(
                private readonly string $text,
            ) {
            }

            public function layer(string $layer): array|string
            {
                return $layer === SiteScript::LAYER ? $this->text : '';
            }

            public function revision(): string
            {
                return 'test';
            }
        };

        $tag = StudioInjector::siteScript($site);
        self::assertSame(1, preg_match('#/(site-[a-f0-9]{16}\.js)"#', $tag, $m), $tag);
        $file = SkinCompiler::root() . '/' . $m[1];

        try {
            self::assertFileExists($file);

            // A deploy, a wiped assets directory or a sweep by another install.
            unlink($file);

            self::assertSame($tag, StudioInjector::siteScript($site), 'the same address');
            self::assertFileExists($file, 'and the file is back before the response leaves');
            self::assertStringContainsString($text, (string) file_get_contents($file));
        } finally {
            @unlink($file);
        }
    }
}
