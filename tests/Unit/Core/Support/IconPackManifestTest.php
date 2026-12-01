<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Servers\RankPack;
use Flute\Core\Support\IconPacks;
use Flute\Core\Support\IconPacks\IconPackKind;
use Flute\Core\Support\IconPacks\IconPackManifest;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class IconPackManifestTest extends FluteTestCase
{
    private const VALID = [
        'name' => ['ru' => 'Значки', 'en' => 'Badges'],
        'format' => 'svg',
        'preview' => 'preview.webp',
        'v' => 3,
        'author' => 'Flute',
        'icons' => [
            ['key' => 'first_blood', 'title' => 'First blood'],
            ['key' => 7, 'file' => 'seven.png'],
        ],
    ];

    public function test_a_valid_manifest_is_stored_in_one_shape(): void
    {
        self::assertSame(
            [
                'name' => ['ru' => 'Значки', 'en' => 'Badges'],
                'icons' => [
                    ['key' => 'first_blood', 'title' => 'First blood', 'file' => 'first_blood.svg'],
                    ['key' => '7', 'title' => null, 'file' => 'seven.png'],
                ],
                'format' => 'svg',
                'preview' => 'preview.webp',
                'v' => '3',
                'author' => 'Flute',
            ],
            IconPackManifest::parse((string) json_encode(self::VALID + ['unknown' => 'dropped'])),
        );
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('refused')]
    public function test_anything_off_refuses_the_whole_manifest(array $change): void
    {
        self::assertNull(IconPackManifest::parse((string) json_encode(array_replace(self::VALID, $change))));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function refused(): iterable
    {
        yield 'no name' => [['name' => '']];
        yield 'a link in the name' => [['name' => 'see https://evil.test']];
        yield 'a locale that is not one' => [['name' => ['../ru' => 'x']]];
        yield 'an unknown format' => [['format' => 'php']];
        yield 'no icons' => [['icons' => []]];
        yield 'icons that are not a list' => [['icons' => ['a' => ['key' => 'a']]]];
        yield 'an icon that is not an object' => [['icons' => ['first_blood']]];
        yield 'a path in the key' => [['icons' => [['key' => '../a']]]];
        yield 'a duplicate key' => [['icons' => [['key' => 'a'], ['key' => 'a']]]];
        yield 'a path in the file' => [['icons' => [['key' => 'a', 'file' => '../../index.php']]]];
        yield 'a script as the file' => [['icons' => [['key' => 'a', 'file' => 'a.php']]]];
        yield 'an empty title' => [['icons' => [['key' => 'a', 'title' => ['ru' => '']]]]];
        yield 'a path as the preview' => [['preview' => '../preview.webp']];
        yield 'too many icons' => [['icons' => array_map(
            static fn(int $i): array => ['key' => 'k' . $i],
            range(1, IconPackManifest::MAX_ITEMS + 1),
        )]];
    }

    public function test_broken_or_oversized_json_is_refused(): void
    {
        self::assertNull(IconPackManifest::parse('{not json'));
        self::assertNull(IconPackManifest::parse('"a string"'));
        self::assertNull(IconPackManifest::parse((string) json_encode(
            self::VALID + ['pad' => str_repeat('x', 70000)],
        )));
    }

    public function test_a_kind_names_its_directory_and_cache_key_and_refuses_a_path(): void
    {
        $kind = new IconPackKind('badges', 'admin.badges', builtin: ['Default']);

        self::assertSame('assets/img/badges', $kind->dir);
        self::assertSame('badges.pack.v1.gold', $kind->cacheKey('gold'));
        self::assertTrue($kind->isBuiltin('default'), 'a case-insensitive disk must not lose a built-in pack');
        self::assertFalse($kind->isBuiltin('gold'));
        self::assertSame(
            'modules/shop/icons',
            ( new IconPackKind('items', 'admin.shop', '/modules/shop/icons/') )->dir,
        );

        foreach ([
            ['Bad Key', 'admin.x', null, IconPackManifest::FORMATS],
            ['badges', 'admin.x', '../outside', IconPackManifest::FORMATS],
            ['badges', 'admin.x', 'assets/./img', IconPackManifest::FORMATS],
            ['badges', 'admin.x', null, ['svg', 'php']],
            ['badges', 'admin.x', null, []],
        ] as [$key, $permission, $dir, $formats]) {
            try {
                new IconPackKind($key, $permission, $dir, $formats);
                self::fail('The kind must be refused: ' . json_encode([$key, $dir, $formats]));
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString($key, $e->getMessage());
            }
        }
    }

    public function test_rank_sets_keep_their_directory_cache_key_and_built_in_packs(): void
    {
        $kind = RankPack::kind();

        self::assertSame('public/' . $kind->dir, RankPack::DIR);
        self::assertSame('ranks.pack.v1.faceit', $kind->cacheKey('faceit'));
        self::assertSame('admin.servers', $kind->permission);
        self::assertTrue($kind->isBuiltin('default'));
        self::assertTrue($kind->isBuiltin('faceit'));
    }

    public function test_a_pack_name_never_carries_a_path(): void
    {
        self::assertNull(IconPacks::sanitizeName('..'));
        self::assertNull(IconPacks::sanitizeName('../'));
        self::assertNull(IconPacks::sanitizeName(null));
        self::assertSame('etc_passwd', IconPacks::sanitizeName('../../etc/passwd'));
        self::assertSame('cs2-premier', IconPacks::sanitizeName('cs2-premier'));
    }
}
