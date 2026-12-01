<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Journal;

use Flute\Core\Journal\Contracts\JournalSourceProvider;
use Flute\Core\Journal\JournalFeed;
use Flute\Core\Journal\Values\JournalPage;
use Flute\Core\Journal\Values\JournalQuery;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;

final class JournalFeedTest extends FluteTestCase
{
    public function test_a_viewer_without_view_all_and_without_an_id_sees_nothing(): void
    {
        $source = new JournalFeedFakeSource();

        $page = $this->feed($source)->page(new JournalQuery(actorId: 3), false, null);

        self::assertSame([], $page->entries);
        self::assertSame(0, $page->total);
        self::assertNull($source->asked);
    }

    public function test_a_viewer_without_view_all_is_scoped_to_their_own_rows(): void
    {
        $source = new JournalFeedFakeSource();

        $this->feed($source)->page(new JournalQuery(actorId: 3), false, 7);

        self::assertSame(7, $source->asked?->scopedToActorId);
    }

    public function test_a_viewer_with_view_all_is_not_scoped(): void
    {
        $source = new JournalFeedFakeSource();

        $this->feed($source)->page(new JournalQuery(actorId: 3), true, null);

        self::assertNull($source->asked?->scopedToActorId);
        self::assertSame(3, $source->asked?->actorId);
    }

    private function feed(JournalSourceProvider $source): JournalFeed
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::ADMIN_JOURNAL, $source);

        return new JournalFeed($registry);
    }
}

final class JournalFeedFakeSource implements JournalSourceProvider
{
    public ?JournalQuery $asked = null;

    public function source(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'fake';
    }

    public function page(JournalQuery $query): JournalPage
    {
        $this->asked = $query;

        return new JournalPage([], 1);
    }
}
