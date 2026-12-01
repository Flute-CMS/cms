<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Services\FooterService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FooterQueryCostTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected static function ownedTables(): array
    {
        return ['footer_items'];
    }

    public function test_a_cold_footer_loads_the_tree_in_two_queries(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();

        $root = $this->link('Footer Query Root', null, 1);
        $second = $this->link('Footer Query Second', $root, 30);
        $this->link('Footer Query First', $root, 10);
        foreach (range(1, 8) as $position) {
            $leaf = $this->link('Footer Query Leaf ' . $position, $second, $position);
            $this->link('Footer Query Deep ' . $position, $leaf, 1);
        }

        cache()->deleteByTag(FooterService::CACHE_TAG);
        $items = [];
        $queries = $this->queriesOf(static function () use (&$items): void {
            $items = array_column(footer()->all(), null, 'id');
        });

        $children = $items[$root]['children'];
        self::assertSame(['Footer Query First', 'Footer Query Second'], array_column($children, 'title'));
        self::assertCount(8, $children[1]['children']);
        self::assertSame('Footer Query Deep 8', $children[1]['children'][7]['children'][0]['title']);
        self::assertCount(2, array_filter($queries, static fn(string $query): bool => str_contains(
            $query,
            'footer_items',
        )));

        cache()->deleteByTag(FooterService::CACHE_TAG);
    }

    private function link(string $title, ?int $parent, int $position): int
    {
        return (int) db()
            ->insert('footer_items')
            ->values(['title' => $title, 'parent_id' => $parent, 'position' => $position, 'url' => '/rules'])
            ->run();
    }
}
