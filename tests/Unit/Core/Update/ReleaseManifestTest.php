<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Package\OwnedPaths;
use Flute\Core\Update\Package\ReleaseManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReleaseManifestTest extends TestCase
{
    public function test_a_valid_manifest_hashes_the_same_however_it_is_serialized(): void
    {
        $manifest = ReleaseManifest::fromJson(json_encode(self::valid(), JSON_THROW_ON_ERROR));

        self::assertSame('2.0.1', $manifest->version);
        self::assertSame('stable', $manifest->channel);
        self::assertSame(['app/Core/App.php' => str_repeat('a', 64)], $manifest->files);

        $reordered = array_reverse(self::valid(), true);
        $reordered['owned'] = array_reverse($reordered['owned'], true);
        $pretty = json_encode($reordered, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

        self::assertSame($manifest->sha256(), ReleaseManifest::fromJson($pretty)->sha256());
        self::assertSame(hash('sha256', $manifest->canonicalJson()), $manifest->sha256());
        self::assertStringStartsWith(
            '{"channel":"stable","extensions":["ctype"],"files":{',
            $manifest->canonicalJson(),
        );
    }

    public function test_a_changed_value_changes_the_hash(): void
    {
        $changed = self::valid();
        $changed['files']['app/Core/App.php'] = str_repeat('c', 64);

        self::assertNotSame(
            ReleaseManifest::fromArray(self::valid())->sha256(),
            ReleaseManifest::fromArray($changed)->sha256(),
        );
    }

    public function test_an_empty_object_keeps_its_shape_in_the_canonical_form(): void
    {
        $json = json_encode(self::valid(), JSON_THROW_ON_ERROR);
        $json = str_replace('"migrations":[]', '"migrations":[],"extra":{}', $json);

        self::assertStringContainsString('"extra":{}', ReleaseManifest::fromJson($json)->canonicalJson());
    }

    #[DataProvider('escapingPaths')]
    public function test_a_path_that_leaves_the_site_root_is_rejected(string $path): void
    {
        $this->expectException(InvalidReleaseManifestException::class);

        ReleaseManifest::fromArray(self::withFile($path));
    }

    public static function escapingPaths(): iterable
    {
        yield ['../config/app.php'];
        yield ['/etc/passwd'];
        yield ['app/Core/../../x.php'];
        yield ['app\\Core\\x.php'];
        yield ["app/Core/a\0.php"];
        yield ['C:/x.php'];
        yield [''];
        yield ['app//Core/x.php'];
        yield ['app/Core/./x.php'];
        yield ['app/Core/'];
    }

    #[DataProvider('userData')]
    public function test_a_file_outside_what_the_engine_owns_is_rejected(string $path): void
    {
        $this->expectException(InvalidReleaseManifestException::class);

        ReleaseManifest::fromArray(self::withFile($path));
    }

    public static function userData(): iterable
    {
        yield ['config/app.php'];
        yield ['app/Modules/YourModule/module.json'];
        yield ['app/CoreEvil/x.php'];
        yield ['public/assets/uploads/a.png'];
        yield ['storage/app/update/journal.json'];
        yield ['public/index.php/x'];
    }

    #[DataProvider('ownedThatSwallowsUserData')]
    public function test_an_owned_entry_that_would_swap_away_user_data_is_rejected(string $kind, string $path): void
    {
        $manifest = self::valid();
        $manifest['owned'][$kind][] = $path;

        $this->expectException(InvalidReleaseManifestException::class);

        ReleaseManifest::fromArray($manifest);
    }

    public static function ownedThatSwallowsUserData(): iterable
    {
        yield ['dirs', 'app'];
        yield ['dirs', 'config'];
        yield ['dirs', 'storage/app'];
        yield ['dirs', 'public'];
        yield ['data', 'storage'];
        yield ['data', 'config/x'];
        yield ['files', '.env'];
        yield ['trees', 'public/assets/uploads'];
        yield ['dirs', '../outside'];
        yield ['dirs', 'app/Themes'];
        yield ['data', 'app/Themes'];
    }

    public function test_an_owned_entry_the_next_release_adds_is_accepted(): void
    {
        $manifest = self::valid();
        $manifest['owned']['dirs'][] = 'app/Installer';
        $manifest['files']['app/Installer/Step.php'] = str_repeat('d', 64);
        $manifest['files']['public/assets/css/kit.css'] = str_repeat('e', 64);

        self::assertArrayHasKey('app/Installer/Step.php', ReleaseManifest::fromArray($manifest)->files);
    }

    #[DataProvider('badFields')]
    public function test_a_malformed_field_is_rejected(array $patch): void
    {
        $this->expectException(InvalidReleaseManifestException::class);

        ReleaseManifest::fromArray(array_replace(self::valid(), $patch));
    }

    public static function badFields(): iterable
    {
        yield 'manifest format' => [['format' => 2]];
        yield 'version' => [['version' => 'x']];
        yield 'v prefix' => [['version' => 'v2.0.1']];
        yield 'channel' => [['channel' => 'early']];
        yield 'min_from' => [['min_from' => '2.0']];
        yield 'php' => [['php' => 'not a constraint !!']];
        yield 'extension' => [['extensions' => ['../x']]];
        yield 'sha length' => [['files' => ['app/Core/App.php' => 'abc']]];
        yield 'uppercase sha' => [['files' => ['app/Core/App.php' => str_repeat('A', 64)]]];
        yield 'files list' => [['files' => ['app/Core/App.php']]];
        yield 'migration outside owned' => [['migrations' => ['storage/migrations/x.php']]];
        yield 'owned missing a kind' => [['owned' => ['dirs' => ['app/Core']]]];
    }

    public function test_broken_json_is_rejected(): void
    {
        $this->expectException(InvalidReleaseManifestException::class);

        ReleaseManifest::fromJson('{"format":1,');
    }

    public function test_the_engine_lists_are_valid_owned_entries(): void
    {
        $manifest = self::valid();
        $manifest['owned'] = [
            'dirs' => OwnedPaths::DIRS,
            'trees' => OwnedPaths::TREES,
            'files' => OwnedPaths::FILES,
            'data' => OwnedPaths::DATA,
            'seed_if_absent' => OwnedPaths::SEED_IF_ABSENT,
        ];

        self::assertSame(OwnedPaths::DIRS, ReleaseManifest::fromArray($manifest)->owned['dirs']);
        self::assertTrue(OwnedPaths::isOwned('app/Core/App.php'));
        self::assertTrue(OwnedPaths::isOwned('public/assets/css/kit.css'));
        self::assertTrue(OwnedPaths::isOwned('storage/app/icons/sprites/a.svg'));
        self::assertFalse(OwnedPaths::isOwned('config/app.php'));
        self::assertFalse(OwnedPaths::isOwned('app/Modules/YourModule/module.json'));
    }

    /** @return array<string, mixed> */
    private static function valid(): array
    {
        return [
            'format' => 1,
            'version' => '2.0.1',
            'channel' => 'stable',
            'min_from' => '2.0.0',
            'php' => '>=8.2 <8.6',
            'extensions' => ['ctype'],
            'owned' => [
                'dirs' => ['app/Core'],
                'trees' => ['public/assets'],
                'files' => ['public/index.php'],
                'data' => ['storage/app/icons/sprites'],
                'seed_if_absent' => ['public/.htaccess'],
            ],
            'files' => ['app/Core/App.php' => str_repeat('a', 64)],
            'migrations' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function withFile(string $path): array
    {
        $manifest = self::valid();
        $manifest['files'][$path] = str_repeat('b', 64);

        return $manifest;
    }
}
