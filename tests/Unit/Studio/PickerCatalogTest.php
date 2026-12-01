<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Icons\Services\IconFinder;
use Flute\Core\Modules\Studio\Pickers\PickerCatalog;
use Flute\Tests\Support\FluteTestCase;

final class PickerCatalogTest extends FluteTestCase
{
    public function test_icon_search_matches_names_in_the_kit_style_only(): void
    {
        $items = $this->catalog(['linear.star', 'linear.star-shine', 'linear.home'])->icons('star')['items'];

        self::assertSame(['sl.linear.star', 'sl.linear.star-shine'], array_column($items, 'path'));
        self::assertSame(['Star', 'Star shine'], array_column($items, 'label'));
        self::assertSame('<svg data-icon="sl.linear.star"></svg>', $items[0]['svg']);
    }

    public function test_icon_list_is_capped_and_reports_the_total(): void
    {
        $names = array_map(static fn(int $n): string => 'linear.icon-' . $n, range(1, 200));
        $result = $this->catalog($names)->icons('');

        self::assertCount(PickerCatalog::ICON_LIMIT, $result['items']);
        self::assertSame(200, $result['total']);
    }

    public function test_links_group_pages_and_menu_drop_unsafe_urls_and_duplicates(): void
    {
        $groups = PickerCatalog::links(
            [['label' => 'Home', 'url' => '/'], ['label' => 'Rules', 'url' => '/rules']],
            [
                ['label' => 'Rules again', 'url' => '/rules'],
                ['label' => 'Discord', 'url' => 'https://discord.gg/x'],
                ['label' => 'Evil', 'url' => 'javascript:alert(1)'],
                ['label' => 'Empty', 'url' => ''],
            ],
            '',
        );

        self::assertSame(['pages', 'menu'], array_column($groups, 'key'));
        self::assertSame(['/', '/rules'], array_column($groups[0]['items'], 'url'));
        self::assertSame(['https://discord.gg/x'], array_column($groups[1]['items'], 'url'));
    }

    public function test_links_search_matches_label_or_url_and_drops_empty_groups(): void
    {
        $groups = PickerCatalog::links(
            [['label' => 'Home', 'url' => '/'], ['label' => 'Rules', 'url' => '/rules']],
            [['label' => 'Discord', 'url' => 'https://discord.gg/x']],
            'rul',
        );

        self::assertSame(['pages'], array_column($groups, 'key'));
        self::assertSame(['Rules'], array_column($groups[0]['items'], 'label'));
    }

    /** @param list<string> $names */
    private function catalog(array $names): PickerCatalog
    {
        $finder = new class($names) extends IconFinder {
            /** @param list<string> $names */
            public function __construct(
                private readonly array $names,
            ) {
            }

            public function getIconsInPackage(string $prefix, ?string $category = null): array
            {
                return $prefix === 'sl' && $category === 'linear' ? $this->names : [];
            }

            public function loadFile(string $name): ?string
            {
                return '<svg data-icon="' . $name . '"></svg>';
            }
        };

        return new PickerCatalog($finder);
    }
}
