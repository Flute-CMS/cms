<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Core\Update\Package\PackageManifest;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class BuildModuleScriptTest extends FluteTestCase
{
    private string $root;

    private string $module;

    private string $out;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flute-build-module-' . bin2hex(random_bytes(6));
        $this->module = $this->root . '/Example';
        $this->out = $this->root . '/out';
        $files = new Filesystem();

        $files->dumpFile(
            $this->module . '/module.json',
            (string) json_encode([
                'name' => 'Example',
                'key' => 'Gamma',
                'version' => '3.0.0',
                'providers' => ['Flute\\Modules\\Gamma\\Providers\\ExampleProvider'],
                'dependencies' => [
                    'flute' => '^2.0',
                    'modules' => ['Alpha' => '>=1.0.0'],
                    'suggests' => ['Beta' => '>=2.0.0'],
                ],
            ]),
        );
        $files->dumpFile($this->module . '/Providers/ExampleProvider.php', "<?php\r\n// crlf kept\r\n");
        $files->dumpFile($this->module . '/Resources/views/a.blade.php', '<div>a</div>');
        $files->dumpFile($this->module . '/Resources/assets/vendor/lib.js', 'lib();');
        $files->dumpFile($this->module . '/database/migrations/20260101.000000_0_0_x.php', '<?php');
        $files->dumpFile($this->module . '/Surfaces/ExampleDemoData.php', '<?php');
        $files->dumpFile($this->module . '/Console/SeedCommand.php', '<?php');
        $files->dumpFile($this->module . '/Tests/Unit/XTest.php', '<?php');
        $files->dumpFile($this->module . '/tsconfig.json', '{}');
        $files->dumpFile($this->module . '/bin/collect.sh', '#!/bin/sh');
        $files->dumpFile($this->module . '/tools/lab/lab.sh', '#!/bin/sh');
        $files->dumpFile($this->module . '/Resources/assets/vendor/README.md', '# notes');
        $files->dumpFile($this->module . '/Resources/lang/en/x.php.orig', '<?php');
        $files->dumpFile($this->module . '/.gitattributes', "Console/SeedCommand.php export-ignore\n");
        $files->dumpFile($this->module . '/.gitignore', "storage/\n");
        $this->git('init', '-q');
        $this->commitAll();
        $files->dumpFile($this->module . '/notes.txt', 'untracked');
        $files->dumpFile($this->module . '/storage/cache.php', 'ignored');
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->root);
    }

    public function test_the_archive_holds_the_tracked_module_files_and_a_manifest_that_matches_them(): void
    {
        [$code, $output] = $this->build();

        self::assertSame(0, $code, $output);
        $manifest = PackageManifest::fromJson((string) file_get_contents($this->out . '/example-3.0.0.manifest.json'));
        $entries = $this->entries($this->out . '/example-3.0.0.zip');

        self::assertSame('example', $manifest->slug);
        self::assertSame('Gamma', $manifest->key);
        self::assertSame(
            ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => ['alpha' => '>=1.0.0']],
            $manifest->requires,
        );
        self::assertSame(['database/migrations/20260101.000000_0_0_x.php'], $manifest->migrations);
        self::assertSame(
            [
                'Providers/ExampleProvider.php',
                'Resources/assets/vendor/lib.js',
                'Resources/views/a.blade.php',
                'database/migrations/20260101.000000_0_0_x.php',
                'module.json',
            ],
            array_keys($manifest->files),
        );

        self::assertSame($manifest->canonicalJson(), $entries[ReleaseManifest::FILE]);
        unset($entries[ReleaseManifest::FILE]);
        self::assertSame(
            array_map(static fn(string $path): string => 'Gamma/' . $path, array_keys($manifest->files)),
            array_keys($entries),
        );
        foreach ($manifest->files as $path => $sha) {
            self::assertSame($sha, hash('sha256', $entries['Gamma/' . $path]), $path);
        }
        self::assertSame("<?php\r\n// crlf kept\r\n", $entries['Gamma/Providers/ExampleProvider.php']);
    }

    public function test_a_theme_carries_the_files_of_the_theme_it_extends(): void
    {
        $files = new Filesystem();
        $files->dumpFile(
            $this->root . '/base/theme.json',
            '{"name":"Base","extends":"standard","scheme":"dark","frame":{"a":{"default":1},"b":{"default":1}}}',
        );
        $files->dumpFile($this->root . '/base/assets/sass/app.scss', "@import 'Themes/standard/assets/sass/app';");
        $files->dumpFile($this->root . '/base/views/partials/extra.blade.php', "@at('Themes/base/assets/x.js')");
        $files->dumpFile($this->root . '/base/views/partials/head.blade.php', 'base');
        $files->dumpFile($this->root . '/base/lang/en.json', '{"a":"base","b":"base"}');
        $this->module = $this->root . '/child';
        $files->dumpFile(
            $this->module . '/theme.json',
            '{"name":"Child","version":"1.0.0","extends":"base","dependencies":{"flute":"^2.0"},"frame":{"b":{"default":2}}}',
        );
        $files->dumpFile($this->module . '/assets/sass/app.scss', "@import 'Themes/base/assets/sass/app';");
        $files->dumpFile($this->module . '/views/partials/head.blade.php', 'child');
        $files->dumpFile($this->module . '/lang/en.json', '{"a":"child"}');

        [$code, $output] = $this->build();

        self::assertSame(0, $code, $output);
        $entries = $this->entries($this->out . '/child-1.0.0.zip');
        self::assertSame("@import 'Themes/child/assets/sass/base/app';", $entries['child/assets/sass/app.scss']);
        self::assertSame("@import 'Themes/standard/assets/sass/app';", $entries['child/assets/sass/base/app.scss']);
        self::assertSame("@at('Themes/child/assets/x.js')", $entries['child/views/partials/extra.blade.php']);
        self::assertSame('child', $entries['child/views/partials/head.blade.php']);
        self::assertSame(['a' => 'child', 'b' => 'base'], json_decode($entries['child/lang/en.json'], true));
        $theme = json_decode($entries['child/theme.json'], true);
        self::assertSame(['standard', 'dark', 1, 2], [
            $theme['extends'],
            $theme['scheme'],
            $theme['frame']['a']['default'],
            $theme['frame']['b']['default'],
        ]);
    }

    #[DataProvider('badParents')]
    public function test_a_theme_takes_nothing_from_a_folder_that_is_not_a_plain_theme(
        string $parent,
        string $says,
    ): void {
        $files = new Filesystem();
        $files->dumpFile($this->root . '/linked/theme.json', '{"name":"Linked","extends":"standard"}');
        $files->dumpFile($this->root . '/secret.txt', 'secret');
        symlink($this->root . '/secret.txt', $this->root . '/linked/readme.txt');
        $this->module = $this->root . '/child';
        $files->dumpFile(
            $this->module . '/theme.json',
            (string) json_encode([
                'name' => 'Child',
                'version' => '1.0.0',
                'extends' => $parent,
                'dependencies' => ['flute' => '^2.0'],
            ]),
        );

        [$code, $output] = $this->build();

        self::assertSame(1, $code);
        self::assertStringContainsString($says, $output);
        self::assertFileDoesNotExist($this->out . '/child-1.0.0.zip');
    }

    /** @return iterable<string, array{string, string}> */
    public static function badParents(): iterable
    {
        yield 'outside the themes' => ['../linked', 'bad name'];
        yield 'missing' => ['absent', 'is not a theme'];
        yield 'with a symlink' => ['linked', 'holds a symlink'];
    }

    public function test_no_dependencies_give_an_empty_modules_object(): void
    {
        $json = json_decode((string) file_get_contents($this->module . '/module.json'), true);
        $json['dependencies'] = ['flute' => '^2.0', 'php' => '>=8.3'];
        file_put_contents($this->module . '/module.json', (string) json_encode($json));
        $this->commitAll();

        [$code, $output] = $this->build('--channel=beta');

        self::assertSame(0, $code, $output);
        $manifest = (string) file_get_contents($this->out . '/example-3.0.0.manifest.json');
        self::assertStringContainsString('"requires":{"flute":"^2.0","modules":{},"php":">=8.3"}', $manifest);
        self::assertSame('beta', PackageManifest::fromJson($manifest)->channel);
    }

    public function test_a_dirty_tree_is_refused_unless_allowed(): void
    {
        file_put_contents($this->module . '/Resources/views/a.blade.php', '<div>changed</div>');

        [$code, $output] = $this->build();
        self::assertSame(1, $code);
        self::assertStringContainsString('uncommitted', $output);
        self::assertFileDoesNotExist($this->out . '/example-3.0.0.zip');

        [$code, $output] = $this->build('--allow-dirty');
        self::assertSame(0, $code, $output);
        self::assertSame(
            '<div>changed</div>',
            $this->entries($this->out . '/example-3.0.0.zip')['Gamma/Resources/views/a.blade.php'],
        );
    }

    public function test_a_bundle_only_package_ships_built_bundles_instead_of_script_sources(): void
    {
        $this->bundleOnlyModule();

        [$code, $output] = $this->build();

        self::assertSame(0, $code, $output);
        $manifest = PackageManifest::fromJson((string) file_get_contents($this->out . '/example-3.0.0.manifest.json'));
        $entries = $this->entries($this->out . '/example-3.0.0.zip');
        self::assertSame(
            [
                'Providers/ExampleProvider.php',
                'Resources/assets/bundles.json',
                'Resources/assets/dist/app.js',
                'Resources/assets/scss/parts/_row.scss',
                'Resources/assets/scss/site.scss',
                'Resources/assets/vendor/lib.js',
                'Resources/views/a.blade.php',
                'database/migrations/20260101.000000_0_0_x.php',
                'module.json',
            ],
            array_keys($manifest->files),
        );
        foreach ($manifest->files as $path => $sha) {
            self::assertSame($sha, hash('sha256', $entries['Gamma/' . $path]), $path);
        }

        self::assertSame(
            ['app' => ['dist/app.js']],
            json_decode($entries['Gamma/Resources/assets/bundles.json'], true),
        );
        $bundle = $entries['Gamma/Resources/assets/dist/app.js'];
        self::assertStringNotContainsString('comment', $bundle);
        self::assertLessThan(strpos($bundle, 'second'), strpos($bundle, 'first'));
        self::assertSame("@import 'parts/row';\n", $entries['Gamma/Resources/assets/scss/site.scss']);
    }

    public function test_a_bundle_only_package_refuses_a_script_no_bundle_carries(): void
    {
        $this->bundleOnlyModule();
        ( new Filesystem() )->dumpFile($this->module . '/Resources/assets/js/stray.js', 'stray();');
        $this->commitAll();

        [$code, $output] = $this->build();

        self::assertSame(1, $code);
        self::assertStringContainsString('Resources/assets/js/stray.js', $output);
        self::assertFileDoesNotExist($this->out . '/example-3.0.0.zip');
    }

    private function bundleOnlyModule(): void
    {
        $files = new Filesystem();
        $files->remove($this->module . '/notes.txt');
        $json = json_decode((string) file_get_contents($this->module . '/module.json'), true);
        $json['package'] = ['bundle' => true];
        $files->dumpFile($this->module . '/module.json', (string) json_encode($json));
        $files->dumpFile($this->module . '/Resources/assets/bundles.json', '{"app": ["js/a.js", "js/b.js"]}');
        $files->dumpFile($this->module . '/Resources/assets/js/a.js', "// comment\nwindow.first = 1;\n");
        $files->dumpFile($this->module . '/Resources/assets/js/b.js', "window.second = 2;\n");
        $files->dumpFile($this->module . '/Resources/assets/scss/site.scss', "@import 'parts/row';\n");
        $files->dumpFile(
            $this->module . '/Resources/assets/scss/parts/_row.scss',
            "\$tone: red;\n.site {\n    .row { color: \$tone; }\n}\n",
        );
        $this->commitAll();
    }

    public function test_remote_files_leave_the_archive_for_a_hashed_list_and_the_folder_beside_it(): void
    {
        $this->remoteModule(['Resources/assets/intro/*.mp4', 'Resources/data/*.json']);

        [$code, $output] = $this->build();

        self::assertSame(0, $code, $output);
        $manifest = PackageManifest::fromJson((string) file_get_contents($this->out . '/example-3.0.0.manifest.json'));
        $entries = $this->entries($this->out . '/example-3.0.0.zip');
        self::assertArrayNotHasKey('Resources/assets/intro/a.mp4', $manifest->files);
        self::assertArrayNotHasKey('Resources/data/names.json', $manifest->files);
        self::assertArrayHasKey('Resources/assets/intro/a.webp', $manifest->files);
        self::assertSame(
            hash('sha256', $entries['Gamma/' . ModuleRemoteFiles::LIST]),
            $manifest->files[ModuleRemoteFiles::LIST],
        );
        self::assertSame(
            [
                'slug' => 'example',
                'version' => '3.0.0',
                'files' => [
                    'Resources/assets/intro/a.mp4' => ['sha256' => hash('sha256', 'video'), 'size' => 5],
                    'Resources/data/names.json' => ['sha256' => hash('sha256', '{"a":1}'), 'size' => 7],
                ],
            ],
            json_decode($entries['Gamma/' . ModuleRemoteFiles::LIST], true),
        );
        self::assertSame('video', file_get_contents($this->out . '/example-3.0.0.remote/' . hash('sha256', 'video')));
        self::assertCount(2, glob($this->out . '/example-3.0.0.remote/*') ?: []);
    }

    public function test_the_market_folder_always_stays_on_the_platform(): void
    {
        $files = new Filesystem();
        $files->remove($this->module . '/notes.txt');
        $files->dumpFile($this->module . '/market/market.json', '{"locales":{}}');
        $files->dumpFile($this->module . '/market/ru/store.webp', 'shot');
        $files->dumpFile($this->module . '/market/capture.json', '{"shots":[]}');
        $files->dumpFile($this->module . '/market/seed.sql', 'SELECT 1;');
        $this->commitAll();

        [$code, $output] = $this->build();

        self::assertSame(0, $code, $output);
        $entries = $this->entries($this->out . '/example-3.0.0.zip');
        self::assertArrayNotHasKey('Gamma/market/market.json', $entries);
        self::assertArrayNotHasKey('Gamma/market/capture.json', $entries);
        self::assertArrayNotHasKey('Gamma/market/seed.sql', $entries);
        self::assertSame(
            ['market/market.json', 'market/ru/store.webp'],
            array_keys(json_decode($entries['Gamma/' . ModuleRemoteFiles::LIST], true)['files']),
        );
        self::assertSame('shot', file_get_contents($this->out . '/example-3.0.0.remote/' . hash('sha256', 'shot')));
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function badRemoteGlobs(): iterable
    {
        yield 'code' => [['Providers/*'], 'Providers/ExampleProvider.php'];
        yield 'descriptor' => [['*.json'], 'module.json'];
        yield 'typo' => [['Resources/assets/outro/*'], 'Resources/assets/outro/*'];
    }

    /** @param list<string> $globs */
    #[DataProvider('badRemoteGlobs')]
    public function test_a_remote_glob_over_code_or_over_nothing_is_refused(array $globs, string $named): void
    {
        $this->remoteModule($globs);

        [$code, $output] = $this->build();

        self::assertSame(1, $code);
        self::assertStringContainsString($named, $output);
        self::assertFileDoesNotExist($this->out . '/example-3.0.0.zip');
    }

    /** @param list<string> $globs */
    private function remoteModule(array $globs): void
    {
        $files = new Filesystem();
        $files->remove($this->module . '/notes.txt');
        $json = json_decode((string) file_get_contents($this->module . '/module.json'), true);
        $json['package'] = ['remote' => $globs];
        $files->dumpFile($this->module . '/module.json', (string) json_encode($json));
        $files->dumpFile($this->module . '/Resources/assets/intro/a.mp4', 'video');
        $files->dumpFile($this->module . '/Resources/assets/intro/a.webp', 'poster');
        $files->dumpFile($this->module . '/Resources/data/names.json', '{"a":1}');
        $this->commitAll();
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenFiles(): iterable
    {
        yield 'env' => ['.env'];
        yield 'nested env' => ['config/.env.local'];
        yield 'composer vendor' => ['vendor/autoload.php'];
        yield 'node modules' => ['Resources/node_modules/x/index.js'];
    }

    #[DataProvider('forbiddenFiles')]
    public function test_a_tracked_file_a_package_must_not_carry_is_refused(string $path): void
    {
        ( new Filesystem() )->dumpFile($this->module . '/' . $path, 'x');
        $this->commitAll();

        [$code, $output] = $this->build();

        self::assertSame(1, $code);
        self::assertStringContainsString($path, $output);
    }

    public function test_a_tracked_symlink_is_refused(): void
    {
        symlink('/etc/hosts', $this->module . '/Resources/hosts');
        $this->commitAll();

        [$code, $output] = $this->build();

        self::assertSame(1, $code);
        self::assertStringContainsString('symlink', $output);
    }

    public function test_a_folder_without_git_is_refused(): void
    {
        ( new Filesystem() )->remove($this->module . '/.git');

        [$code, $output] = $this->build();

        self::assertSame(1, $code);
        self::assertStringContainsString('git', $output);
    }

    public function test_a_module_json_without_providers_is_refused(): void
    {
        $json = json_decode((string) file_get_contents($this->module . '/module.json'), true);
        unset($json['providers']);
        file_put_contents($this->module . '/module.json', (string) json_encode($json));
        $this->commitAll();

        [$code, $output] = $this->build();

        self::assertSame(1, $code);
        self::assertStringContainsString('providers', $output);
    }

    /** @return array{int, string} */
    private function build(string ...$options): array
    {
        $command = [
            PHP_BINARY,
            self::projectPath('scripts/release/build-module.php'),
            $this->module,
            '--out=' . $this->out,
            ...array_values($options),
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), (string) $output];
    }

    /** @return array<string, string> */
    private function entries(string $zip): array
    {
        $archive = new ZipArchive();
        self::assertTrue($archive->open($zip));
        $entries = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = (string) $archive->getNameIndex($i);
            $entries[$name] = (string) $archive->getFromIndex($i);
        }
        $archive->close();
        ksort($entries, SORT_STRING);

        return $entries;
    }

    private function commitAll(): void
    {
        $this->git('add', '-A');
        $this->git('-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '-m', 'x');
    }

    private function git(string ...$args): void
    {
        $process = proc_open(['git', '-C', $this->module, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), (string) $output);
    }
}
