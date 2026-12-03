<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Tests\Support\FluteTestCase;

final class SitePublisherTest extends FluteTestCase
{
    private DatabaseInterface $db;

    private SiteLayers $layers;

    private SitePublisher $publisher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = SiteDatabase::make();
        $this->layers = new SiteLayers($this->db);
        $this->publisher = new SitePublisher($this->db, $this->layers, null, null, keep: 3);
    }

    public function test_publish_moves_only_the_selected_layers(): void
    {
        $this->layers->write('theme', ['a' => 1], 0);
        $this->layers->write('css', 'p{}', 0);

        $this->publisher->publish(['theme'], []);

        self::assertSame(['a' => 1], $this->layers->get('theme')['published']);
        self::assertNull($this->layers->get('css')['published']);
        self::assertSame(['css'], $this->layers->dirty());
    }

    public function test_publish_without_a_selection_takes_every_dirty_layer(): void
    {
        $this->layers->write('theme', ['a' => 1], 0);
        $this->layers->write('css', 'p{}', 0);

        $version = $this->publisher->publish(null, []);

        self::assertSame([], $this->layers->dirty());
        self::assertSame(['theme', 'css'], $this->publisher->history()[0]['layers']);
        self::assertSame($version, $this->publisher->history()[0]['id']);
    }

    public function test_nothing_to_publish_writes_no_version(): void
    {
        self::assertSame(0, $this->publisher->publish(null, []));
        self::assertSame([], $this->publisher->history());
    }

    public function test_history_is_newest_first_and_trimmed(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->layers->write('theme', ['a' => $i], $i - 1);
            $this->publisher->publish(null, [], 'v' . $i);
        }

        $history = $this->publisher->history();

        self::assertSame(['v5', 'v4', 'v3'], array_column($history, 'note'));
        self::assertSame(3, (int) $this->db->select()->from('site_versions')->count());
    }

    public function test_rollback_restores_published_and_keeps_the_draft(): void
    {
        $this->layers->write('theme', ['a' => 1], 0);
        $first = $this->publisher->publish(null, []);
        $this->layers->write('theme', ['a' => 2], 1);
        $this->publisher->publish(null, []);
        $this->layers->write('theme', ['a' => 3], 2);

        $this->publisher->rollback($first);

        self::assertSame(['a' => 1], $this->layers->get('theme')['published']);
        self::assertSame(['a' => 3], $this->layers->get('theme')['draft']);
        self::assertSame(['theme'], $this->layers->dirty());
        self::assertCount(3, $this->publisher->history());
    }

    public function test_rollback_with_draft_resets_the_draft_too(): void
    {
        $this->layers->write('theme', ['a' => 1], 0);
        $first = $this->publisher->publish(null, []);
        $this->layers->write('theme', ['a' => 2], 1);
        $this->publisher->publish(null, []);

        $this->publisher->rollback($first, alsoDraft: true);

        self::assertSame(['a' => 1], $this->layers->get('theme')['draft']);
        self::assertSame(['a' => 1], $this->layers->get('theme')['published']);
        self::assertSame([], $this->layers->dirty());
    }

    public function test_rollback_to_an_unknown_version_fails(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->publisher->rollback(42);
    }

    public function test_discard_returns_the_draft_to_published(): void
    {
        $this->layers->write('theme', ['a' => 1], 0);
        $this->publisher->publish(null, []);
        $this->layers->write('theme', ['a' => 2], 1);
        $this->layers->write('css', 'p{}', 0);

        $this->publisher->discard();

        self::assertSame(['a' => 1], $this->layers->get('theme')['draft']);
        self::assertSame('', $this->layers->get('css')['draft']);
        self::assertSame([], $this->layers->dirty());
    }

    public function test_pending_counts_changed_tokens_per_dirty_layer(): void
    {
        $this->layers->write('theme', ['base' => [], 'delta' => ['a' => 1, 'b' => 1]], 0);
        $this->publisher->publish(null, []);
        $this->layers->write('theme', ['base' => [], 'delta' => ['a' => 2, 'b' => 1, 'c' => 1]], 1);
        $this->layers->write('css', 'p{}', 0);

        self::assertSame(['theme' => 2, 'css' => 1], $this->publisher->pending()['layers']);
    }
}
