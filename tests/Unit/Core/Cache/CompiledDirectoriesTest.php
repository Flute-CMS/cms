<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\CacheMaintenance;
use Flute\Core\Console\Command\TemplateCacheClearCommand;
use Flute\Core\Template\TemplateCompiler;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CompiledDirectoriesTest extends FluteTestCase
{
    private string $views;

    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        $id = bin2hex(random_bytes(4));
        $this->views = "storage/app/cache-test/views-{$id}";
        foreach (['VIEWS_DIRECTORY' => $this->views] as $key => $value) {
            $this->saved[$key] = getenv($key);
            putenv("{$key}={$value}");
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $key => $value) {
            putenv($value === false ? $key : "{$key}={$value}");
        }
        $views = self::projectPath($this->views);
        foreach ([
            ...( glob($views . '/' . TemplateCompiler::PREVIEWS . '/*') ?: [] ),
            $views . '/compiled.php',
        ] as $file) {
            @unlink($file);
        }
        @rmdir($views . '/' . TemplateCompiler::PREVIEWS);
        @rmdir($views);

        parent::tearDown();
    }

    public function test_template_clear_empties_the_directory_views_are_compiled_into(): void
    {
        @mkdir(self::projectPath($this->views), 0o775, true);
        file_put_contents(self::projectPath($this->views) . '/compiled.php', '<?php');

        ( new CommandTester(new TemplateCacheClearCommand()) )->execute([]);

        self::assertFileDoesNotExist(self::projectPath($this->views) . '/compiled.php');
    }

    public function test_draft_theme_views_are_pruned_after_a_day_and_cleared(): void
    {
        $previews = self::projectPath($this->views) . '/' . TemplateCompiler::PREVIEWS;
        @mkdir($previews, 0o775, true);
        file_put_contents($previews . '/old.php', '<?php');
        file_put_contents($previews . '/fresh.php', '<?php');
        file_put_contents(self::projectPath($this->views) . '/compiled.php', '<?php');
        touch($previews . '/old.php', time() - 86400 - 60);
        touch(self::projectPath($this->views) . '/compiled.php', time() - ( 86400 * 30 ));

        $stats = ['deleted_files' => 0, 'deleted_dirs' => 0, 'freed_bytes' => 0, 'completed' => true];
        $prune = new \ReflectionMethod(CacheMaintenance::class, 'prunePreviewViews');
        $prune->invokeArgs(null, [microtime(true) + 10, &$stats]);

        self::assertFileDoesNotExist($previews . '/old.php');
        self::assertFileExists($previews . '/fresh.php');
        self::assertFileExists(self::projectPath($this->views) . '/compiled.php');
        self::assertSame(1, $stats['deleted_files']);

        ( new CommandTester(new TemplateCacheClearCommand()) )->execute([]);

        self::assertFileDoesNotExist($previews . '/fresh.php');
    }
}
