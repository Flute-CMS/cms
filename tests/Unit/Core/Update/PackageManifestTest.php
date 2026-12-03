<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Package\PackageManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PackageManifestTest extends TestCase
{
    public function test_a_valid_manifest_hashes_the_same_however_its_keys_are_ordered(): void
    {
        $manifest = PackageManifest::fromJson(self::json(self::valid()));

        self::assertSame('module', $manifest->type);
        self::assertSame('example', $manifest->slug);
        self::assertSame('ExampleKey', $manifest->key);
        self::assertSame('3.0.0', $manifest->version);
        self::assertSame(
            ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => ['alpha' => '>=1.0.0']],
            $manifest->requires,
        );
        self::assertSame(['database/migrations/20260101.000000_0_0_x.php'], $manifest->migrations);

        $reordered = array_reverse(self::valid(), true);
        $reordered['requires'] = array_reverse($reordered['requires'], true);

        self::assertSame(
            $manifest->sha256(),
            PackageManifest::fromJson(json_encode($reordered, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR))->sha256(),
        );
        self::assertSame(hash('sha256', $manifest->canonicalJson()), $manifest->sha256());
    }

    public function test_ioncube_marker_is_read_from_and_covered_by_the_manifest(): void
    {
        $plain = PackageManifest::fromArray(self::valid());
        $encrypted = PackageManifest::fromArray([
            'encryption' => ['encoder' => 'ioncube', 'php_version' => '8.4', 'thread_safety' => 'nts'],
        ] + self::valid());

        self::assertFalse($plain->ionCube);
        self::assertTrue($encrypted->ionCube);
        self::assertNotSame($plain->sha256(), $encrypted->sha256());
    }

    public function test_no_dependencies_hash_as_an_empty_object(): void
    {
        $data = self::valid();
        $data['requires']['modules'] = new \stdClass();

        $manifest = PackageManifest::fromArray($data);

        self::assertSame([], $manifest->requires['modules']);
        self::assertStringContainsString('"modules":{}', $manifest->canonicalJson());
    }

    public function test_a_theme_manifest_is_accepted(): void
    {
        self::assertSame('theme', PackageManifest::fromArray(['type' => 'theme', 'migrations' => []]
        + self::valid())->type);
    }

    /** @return iterable<string, array{string}> */
    public static function unsafePaths(): iterable
    {
        yield 'parent' => ['../etc/passwd'];
        yield 'inner parent' => ['Resources/../../x.php'];
        yield 'absolute' => ['/etc/passwd'];
        yield 'backslash' => ['Resources\\views\\a.blade.php'];
        yield 'nul' => ["Resources/a\0.php"];
        yield 'empty' => [''];
        yield 'empty segment' => ['Resources//a.php'];
        yield 'dot segment' => ['./a.php'];
        yield 'drive' => ['C:/a.php'];
    }

    #[DataProvider('unsafePaths')]
    public function test_a_path_leaving_the_module_is_rejected(string $path): void
    {
        $data = self::valid();
        $data['files'][$path] = str_repeat('a', 64);

        $this->expectException(InvalidReleaseManifestException::class);

        PackageManifest::fromArray($data);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function badFields(): iterable
    {
        yield 'format' => [['format' => 2]];
        yield 'type' => [['type' => 'plugin']];
        yield 'core slug' => [['slug' => 'flute-core']];
        yield 'uppercase slug' => [['slug' => 'Example']];
        yield 'slug with a dash' => [['slug' => 'ex-ample']];
        yield 'key with a dot' => [['key' => 'Example.Key']];
        yield 'key starting with a digit' => [['key' => '1Example']];
        yield 'v prefix' => [['version' => 'v3.0.0']];
        yield 'channel' => [['channel' => 'early']];
        yield 'flute constraint' => [['requires' => [
            'flute' => 'nonsense',
            'php' => '>=8.2',
            'modules' => new \stdClass(),
        ]]];
        yield 'php constraint' => [['requires' => ['flute' => '^2.0', 'php' => '', 'modules' => new \stdClass()]]];
        yield 'no flute constraint' => [['requires' => ['php' => '>=8.2', 'modules' => new \stdClass()]]];
        yield 'modules as a list' => [['requires' => ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => []]]];
        yield 'module key not lowercase' => [[
            'requires' => ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => ['Alpha' => '>=1.0.0']],
        ]];
        yield 'module constraint' => [[
            'requires' => ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => ['alpha' => '?!']],
        ]];
        yield 'uppercase sha' => [['files' => ['module.json' => str_repeat('A', 64)]]];
        yield 'files as a list' => [['files' => ['module.json']]];
        yield 'no files' => [['files' => []]];
        yield 'migration not among files' => [['migrations' => ['database/migrations/20260102.000000_0_0_y.php']]];
        yield 'migration outside its folder' => [['migrations' => ['module.json']]];
        yield 'migration not php' => [[
            'files' => ['database/migrations/x.sql' => str_repeat('a', 64)],
            'migrations' => ['database/migrations/x.sql'],
        ]];
    }

    /** @param array<string, mixed> $patch */
    #[DataProvider('badFields')]
    public function test_a_malformed_field_is_rejected(array $patch): void
    {
        $this->expectException(InvalidReleaseManifestException::class);

        PackageManifest::fromArray(array_replace(self::valid(), $patch));
    }

    public function test_broken_json_is_rejected(): void
    {
        $this->expectException(InvalidReleaseManifestException::class);

        PackageManifest::fromJson('[1,');
    }

    /** @return array<string, mixed> */
    private static function valid(): array
    {
        return [
            'format' => 1,
            'type' => 'module',
            'slug' => 'example',
            'key' => 'ExampleKey',
            'version' => '3.0.0',
            'channel' => 'stable',
            'requires' => ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => ['alpha' => '>=1.0.0']],
            'files' => [
                'module.json' => str_repeat('a', 64),
                'database/migrations/20260101.000000_0_0_x.php' => str_repeat('b', 64),
            ],
            'migrations' => ['database/migrations/20260101.000000_0_0_x.php'],
        ];
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }
}
