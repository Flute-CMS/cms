<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** An address only a draft holds: Studio opens it, and the page live at an address always owns it. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SlugMapDraftOnlyTest extends IntegrationTestCase
{
    public function test_a_never_published_page_answers_at_its_draft_address_only_as_a_draft(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $slug = self::slug();
        $page = $this->draft($app, $slug);

        try {
            $map = $app->get(SlugMap::class);

            self::assertNull($map->resolve($slug));
            self::assertSame($page, $map->draftOnly($slug));
            self::assertNull($map->draftOnly($slug . '-other'));
        } finally {
            $this->drop($app, $page);
        }
    }

    public function test_a_moved_page_keeps_its_live_address_and_opens_at_the_new_one_as_a_draft(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $old = self::slug();
        $new = self::slug();
        $page = $this->draft($app, $old);

        try {
            $map = $app->get(SlugMap::class);
            $revision = $service->publish($page, $this->revision($page));
            $map->invalidate();

            self::assertSame($page, $map->resolve($old));
            self::assertNull($map->draftOnly($old), 'живой адрес не считается черновым');

            $revision = $service->saveDraft($page, self::document($new), $revision);

            self::assertSame($page, $map->resolve($old));
            self::assertNull($map->resolve($new));
            self::assertSame($page, $map->draftOnly($new));
            self::assertNull($map->draftOnly($old));

            $service->publish($page, $revision);
            $map->invalidate();

            self::assertSame($page, $map->resolve($new));
            self::assertNull($map->resolve($old));
            self::assertNull($map->draftOnly($new));
        } finally {
            $this->drop($app, $page);
        }
    }

    public function test_the_page_live_at_an_address_wins_over_another_page_draft(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $taken = self::slug();
        $owner = $this->draft($app, $taken);
        $other = $this->draft($app, self::slug());

        try {
            $map = $app->get(SlugMap::class);
            $service->publish($owner, $this->revision($owner));
            $map->invalidate();

            // The guarded save path refuses this address, so the claim is written straight to the row.
            $row = SectionPage::findByPK($other);
            self::assertInstanceOf(SectionPage::class, $row);
            $draft = $row->draft;
            $draft['meta']['slug'] = $taken;
            $row->draft = $draft;
            $row->save();

            self::assertSame($owner, $map->resolve($taken));
            self::assertNull($map->draftOnly($taken));
        } finally {
            $this->drop($app, $owner);
            $this->drop($app, $other);
        }
    }

    private static function slug(): string
    {
        return 'draft-only-' . bin2hex(random_bytes(4));
    }

    /** @return array<string, mixed> */
    private static function document(string $slug): array
    {
        return [
            'version' => 1,
            'meta' => ['title' => 'Draft only', 'slug' => $slug, 'seo' => ['description' => '']],
            'sections' => [['id' => 's_draft1', 'type' => 'rich-text', 'settings' => ['content' => '<p>Текст</p>']]],
        ];
    }

    private function draft(App $app, string $slug): int
    {
        $service = $app->get(SectionPageService::class);
        $page = $service->create('Draft only');
        $service->saveDraft($page->id, self::document($slug), 0);

        return $page->id;
    }

    private function revision(int $page): int
    {
        $row = SectionPage::query()->where('id', $page)->fetchOne();
        self::assertInstanceOf(SectionPage::class, $row);

        return $row->revision;
    }

    private function drop(App $app, int $page): void
    {
        SectionPage::query()->where('id', $page)->fetchOne()?->delete();
        $app->get(SlugMap::class)->invalidate();
    }
}
