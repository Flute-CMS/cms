<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Package\OwnedPaths;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class BuildManifestScriptTest extends FluteTestCase
{
    private string $tree;

    protected function setUp(): void
    {
        $this->tree = sys_get_temp_dir() . '/flute-build-manifest-' . bin2hex(random_bytes(6));
        $files = new Filesystem();

        foreach ([...OwnedPaths::DIRS, ...OwnedPaths::DATA] as $dir) {
            $files->dumpFile($this->tree . '/' . $dir . '/a.txt', $dir);
        }

        foreach (OwnedPaths::FILES as $file) {
            $files->dumpFile($this->tree . '/' . $file, $file);
        }

        $files->dumpFile(
            $this->tree . '/composer.json',
            '{"require":{"php":">=8.2 <8.6","ext-sodium":"*","ext-ctype":"*","symfony/console":"^7.4"}}',
        );
        $files->dumpFile($this->tree . '/public/.htaccess', 'rewrite');
        $files->dumpFile($this->tree . '/public/assets/css/kit.css', 'kit');
        $files->dumpFile($this->tree . '/public/assets/css/cache/x.css', 'runtime');
        $files->dumpFile($this->tree . '/public/assets/uploads/u.png', 'upload');
        $files->dumpFile($this->tree . '/public/assets/uploads/.gitignore', '*');
        $files->dumpFile($this->tree . '/public/assets/icons/sprite-solar.svg', 'sprite');
        $files->dumpFile($this->tree . '/config/app.php', '<?php return [];');
        $files->dumpFile($this->tree . '/app/Core/Database/Migrations/20260101.000000_a.php', '<?php');
        $files->dumpFile(
            $this->tree . '/tracked.txt',
            "public/assets/css/kit.css\npublic/assets/icons/sprite-solar.svg\npublic/assets/uploads/.gitignore\n",
        );
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->tree);
    }

    public function test_the_manifest_lists_what_the_release_owns_and_nothing_the_site_writes(): void
    {
        [$code, $output] = $this->build('2.0.1', 'stable', '2.0.0', $this->tree . '/tracked.txt');

        self::assertSame(0, $code, $output);
        $manifest = ReleaseManifest::fromJson((string) file_get_contents($this->tree . '/' . ReleaseManifest::FILE));

        self::assertSame('2.0.1', $manifest->version);
        self::assertSame('2.0.0', $manifest->minFrom);
        self::assertSame('>=8.2 <8.6', $manifest->php);
        self::assertSame(['ctype', 'sodium'], $manifest->extensions);
        self::assertSame(hash('sha256', 'kit'), $manifest->files['public/assets/css/kit.css']);
        self::assertArrayHasKey('app/Core/a.txt', $manifest->files);
        self::assertArrayHasKey('vendor/a.txt', $manifest->files);
        self::assertArrayHasKey('storage/app/icons/sprites/a.txt', $manifest->files);
        self::assertArrayHasKey('public/index.php', $manifest->files);
        self::assertArrayNotHasKey('public/assets/css/cache/x.css', $manifest->files);
        self::assertArrayNotHasKey('public/assets/uploads/u.png', $manifest->files);
        self::assertArrayNotHasKey('public/assets/uploads/.gitignore', $manifest->files);
        self::assertArrayNotHasKey('public/assets/icons/sprite-solar.svg', $manifest->files);
        self::assertArrayNotHasKey('config/app.php', $manifest->files);
        self::assertArrayNotHasKey('tracked.txt', $manifest->files);
        self::assertSame(['public/.htaccess'], $manifest->owned['seed_if_absent']);
        self::assertSame(['app/Core/Database/Migrations/20260101.000000_a.php'], $manifest->migrations);
    }

    public function test_a_tree_without_an_owned_file_is_refused(): void
    {
        unlink($this->tree . '/public/sw.js');

        [$code, $output] = $this->build('2.0.1', 'stable', '2.0.0', $this->tree . '/tracked.txt');

        self::assertSame(1, $code);
        self::assertStringContainsString('public/sw.js', $output);
        self::assertFileDoesNotExist($this->tree . '/' . ReleaseManifest::FILE);
    }

    public function test_a_bad_version_is_refused(): void
    {
        self::assertSame(1, $this->build('v2.0.1', 'stable', '2.0.0', $this->tree . '/tracked.txt')[0]);
    }

    /** @return array{int, string} */
    private function build(string ...$args): array
    {
        $command = [
            PHP_BINARY,
            self::projectPath('scripts/release/build-manifest.php'),
            $this->tree,
            ...array_values($args),
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), (string) $output];
    }
}
