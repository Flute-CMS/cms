<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Servers;

use Flute\Core\Servers\RankPackManifest;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class RankPackManifestTest extends FluteTestCase
{
    private const VALID = [
        'v' => 1,
        'name' => ['ru' => 'Шевроны', 'en' => 'Chevrons'],
        'author' => 'Flute',
        'format' => 'svg',
        'preview' => 'preview.webp',
        'ranks' => [
            ['key' => 1, 'title' => ['ru' => 'Новобранец', 'en' => 'Recruit'], 'min_points' => 0],
            ['key' => '2', 'file' => 'two.svg', 'title' => 'Private', 'min_points' => 150],
        ],
        'tiers' => [['from' => 1, 'to' => 9, 'color' => '#8A93A6']],
    ];

    public function test_a_valid_manifest_is_stored_in_one_shape(): void
    {
        $manifest = RankPackManifest::parse((string) json_encode(self::VALID + ['unknown' => 'dropped']));

        self::assertSame(
            [
                'name' => ['ru' => 'Шевроны', 'en' => 'Chevrons'],
                'style' => 'images',
                'ranks' => [
                    [
                        'key' => '1',
                        'title' => ['ru' => 'Новобранец', 'en' => 'Recruit'],
                        'file' => '1.svg',
                        'min_points' => 0,
                    ],
                    ['key' => '2', 'title' => 'Private', 'file' => 'two.svg', 'min_points' => 150],
                ],
                'tiers' => [['from' => 1, 'to' => 9, 'color' => '#8a93a6']],
                'format' => 'svg',
                'preview' => 'preview.webp',
                'v' => '1',
                'author' => 'Flute',
            ],
            $manifest,
        );
    }

    public function test_a_picture_of_having_no_rank_is_marked_and_only_when_said(): void
    {
        $manifest = RankPackManifest::parse((string) json_encode([
            'ranks' => [
                ['key' => '00', 'title' => 'Unranked', 'unranked' => true],
                ['key' => '1', 'title' => 'Silver', 'unranked' => 'yes'],
            ],
        ] + self::VALID));

        self::assertTrue($manifest['ranks'][0]['unranked'] ?? false);
        self::assertArrayNotHasKey('unranked', $manifest['ranks'][1]);
    }

    public function test_a_numeric_set_needs_tiers_and_no_files(): void
    {
        $numeric = [
            'name' => 'Numbers',
            'style' => 'numeric',
            'tiers' => [['from' => 1, 'to' => 9, 'color' => '#112233']],
        ];

        self::assertSame('numeric', RankPackManifest::parse((string) json_encode($numeric))['style'] ?? null);
        self::assertNull(RankPackManifest::parse((string) json_encode(['tiers' => []] + $numeric)));
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('refused')]
    public function test_anything_off_refuses_the_whole_manifest(array $change): void
    {
        self::assertNull(RankPackManifest::parse((string) json_encode(array_replace(self::VALID, $change))));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function refused(): array
    {
        $rank = static fn(array $over): array => ['ranks' => [$over + ['key' => '1', 'title' => 'One']]];

        return [
            'no name' => [['name' => '']],
            'link in the name' => [['name' => 'see https://evil.test']],
            'link in a title' => [$rank(['title' => 'x://y'])],
            'markup-long title' => [$rank(['title' => str_repeat('a', 101)])],
            'unknown format' => [['format' => 'php']],
            'unknown style' => [['style' => 'animated']],
            'no ranks for images' => [['ranks' => []]],
            'ranks not a list' => [['ranks' => ['a' => ['key' => '1']]]],
            'path in a file name' => [$rank(['file' => '../../index.php'])],
            'nested file' => [$rank(['file' => 'a/b.svg'])],
            'executable file' => [$rank(['file' => 'shell.php'])],
            'double extension' => [$rank(['file' => 'shell.php.svg'])],
            'key with a slash' => [$rank(['key' => '../1'])],
            'duplicate key' => [['ranks' => [['key' => '1'], ['key' => 1]]]],
            'points going down' => [[
                'ranks' => [['key' => '1', 'min_points' => 10], ['key' => '2', 'min_points' => 5]],
            ]],
            'negative points' => [$rank(['min_points' => -1])],
            'points as text' => [$rank(['min_points' => '10'])],
            'colour by name' => [['tiers' => [['from' => 1, 'to' => 2, 'color' => 'red']]]],
            'colour with css' => [['tiers' => [['from' => 1, 'to' => 2, 'color' => '#fff;background:url(x)']]]],
            'tier upside down' => [['tiers' => [['from' => 5, 'to' => 2, 'color' => '#ffffff']]]],
            'preview with a path' => [['preview' => '/etc/passwd']],
            'locale map with a bad locale' => [['name' => ['<script>' => 'x']]],
        ];
    }

    public function test_broken_or_oversized_json_is_refused(): void
    {
        self::assertNull(RankPackManifest::parse('{not json'));
        self::assertNull(RankPackManifest::parse('"a string"'));
        self::assertNull(RankPackManifest::parse((string) json_encode(
            self::VALID + ['pad' => str_repeat('x', 70000)],
        )));

        $many = array_map(static fn(int $i): array => ['key' => (string) $i], range(1, 501));
        self::assertNull(RankPackManifest::parse((string) json_encode(['ranks' => $many] + self::VALID)));
    }

    public function test_the_built_in_sets_name_every_rank_in_their_file_order(): void
    {
        foreach (['default', 'faceit'] as $pack) {
            $dir = BASE_PATH . 'public/assets/img/ranks/' . $pack;
            $manifest = RankPackManifest::parse((string) file_get_contents($dir . '/pack.json'));

            self::assertNotNull($manifest, $pack);
            foreach ($manifest['ranks'] as $rank) {
                self::assertNotNull($rank['title'], $pack . ' ' . $rank['key']);
                self::assertFileExists($dir . '/' . $rank['file']);
            }
        }
    }
}
