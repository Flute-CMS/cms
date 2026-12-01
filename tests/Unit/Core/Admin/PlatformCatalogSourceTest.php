<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Tests\Support\FluteTestCase;

final class PlatformCatalogSourceTest extends FluteTestCase
{
    public function test_a_platform_entry_becomes_a_catalogue_row_keyed_by_its_slug(): void
    {
        $row = PlatformCatalogSource::row([
            'product' => [
                'slug' => 'example',
                'name' => 'Example module',
                'description' => 'Does things.',
                'tags' => ['community', 7],
                'license_required' => false,
            ],
            'latest' => [
                'version' => '1.2.0',
                'released_at' => '2026-11-01T10:00:00Z',
                'min_php_version' => '8.2',
                'min_cms_version' => '1.0.0',
            ],
            'price_cents' => 0,
            'installs_count' => 12,
        ]);

        self::assertNotNull($row);
        self::assertSame('example', $row['slug']);
        self::assertSame('example', $row['key']);
        self::assertSame('Example module', $row['name']);
        self::assertSame('1.2.0', $row['currentVersion']);
        self::assertSame(12, $row['downloadCount']);
        self::assertSame(['community'], $row['tags']);
        self::assertSame('content', $row['category']);
        self::assertFalse($row['isPaid']);
        self::assertNull($row['price']);
        self::assertSame(['php' => '>=8.2', 'flute' => '>=1.0.0'], $row['requires']);
    }

    public function test_the_card_brings_a_summary_and_a_picture_of_a_platform_host_only(): void
    {
        $row = static fn(mixed $card): ?array => PlatformCatalogSource::row(
            [
                'product' => ['slug' => 'example', 'description' => 'Long text.'],
                'card' => $card,
            ],
            'https://api.example.com',
            ['cdn.example.com'],
        );

        $good = $row(['summary' => ' Short text. ', 'cover' => 'https://cdn.example.com/a.webp']);
        self::assertSame('Short text.', $good['description']);
        self::assertSame('https://cdn.example.com/a.webp', $good['primaryImage']);

        foreach ([
            'https://elsewhere.example/a.webp',
            'javascript:alert(1)',
            'http://cdn.example.com/a.webp',
            7,
        ] as $cover) {
            self::assertNull($row(['cover' => $cover])['primaryImage']);
        }
        self::assertSame('Long text.', $row('odd')['description']);
        self::assertSame('Long text.', $row(['summary' => ['x']])['description']);
    }

    public function test_a_resource_of_an_outside_author_is_marked_only_when_the_platform_says_so(): void
    {
        $entry = ['product' => ['slug' => 'example'], 'author' => 'Someone'];

        self::assertFalse(PlatformCatalogSource::row($entry)['community']);
        self::assertFalse(PlatformCatalogSource::row($entry + ['community' => 'yes'])['community']);
        self::assertTrue(PlatformCatalogSource::row($entry + ['community' => true])['community']);
    }

    public function test_an_entry_without_a_slug_or_a_release_does_not_break_the_list(): void
    {
        self::assertNull(PlatformCatalogSource::row(['product' => ['name' => 'Nameless']]));

        $row = PlatformCatalogSource::row([
            'product' => ['slug' => 'example'],
            'latest' => null,
            'price_cents' => 49900,
        ]);

        self::assertNotNull($row);
        self::assertSame('', $row['currentVersion']);
        self::assertSame([], $row['requires']);
        self::assertTrue($row['isPaid']);
        self::assertSame(499, $row['price']);
    }
}
