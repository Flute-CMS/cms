<?php

declare(strict_types = 1);

namespace Flute\Core\Services {
    function url(?string $path = null, array $params = []): string
    {
        return 'https://cms.test/' . ltrim((string) $path, '/');
    }

    if (!function_exists(__NAMESPACE__ . '\\is_performance')) {
        function is_performance(): bool
        {
            return false;
        }
    }
}

namespace Flute\Tests\Unit\Core\Services {
    use Flute\Core\Database\Entities\FooterItem;
    use Flute\Core\Services\FooterService;
    use Flute\Tests\Support\FluteTestCase;

    final class FooterServiceTest extends FluteTestCase
    {
        public function test_format_preserves_absolute_urls_and_expands_relative_urls(): void
        {
            $absolute = $this->footerItem(1, 'Docs', 'https://docs.example.com', 1);
            $relative = $this->footerItem(2, 'Rules', '/rules', 2);
            $empty = $this->footerItem(3, 'Empty', null, 3);

            $service = new FooterService();

            self::assertSame('https://docs.example.com', $service->format($absolute)['url']);
            self::assertSame('https://cms.test/rules', $service->format($relative)['url']);
            self::assertNull($service->format($empty)['url']);
        }

        public function test_format_keeps_mailto_tel_and_anchors_as_typed(): void
        {
            $service = new FooterService();

            foreach (['mailto:team@example.com', 'tel:+15550100', '#faq'] as $url) {
                self::assertSame($url, $service->format($this->footerItem(1, 'X', $url, 1))['url']);
            }

            self::assertSame(
                'https://cms.test/javascript:alert(1)',
                $service->format($this->footerItem(1, 'X', 'javascript:alert(1)', 1))['url'],
            );
        }

        public function test_format_sorts_nested_children_by_position(): void
        {
            $parent = $this->footerItem(1, 'Parent', '/parent', 1);
            $parent->children = [
                $this->footerItem(3, 'Second', '/second', 20),
                $this->footerItem(2, 'First', '/first', 10),
            ];

            $formatted = ( new FooterService() )->format($parent);

            self::assertSame(['First', 'Second'], array_column($formatted['children'], 'title'));
            self::assertSame(
                ['https://cms.test/first', 'https://cms.test/second'],
                array_column($formatted['children'], 'url'),
            );
        }

        private function footerItem(int $id, string $title, ?string $url, int $position): FooterItem
        {
            $item = new FooterItem();
            $item->id = $id;
            $item->title = $title;
            $item->url = $url;
            $item->icon = null;
            $item->new_tab = false;
            $item->position = $position;
            $item->children = [];

            return $item;
        }
    }
}
